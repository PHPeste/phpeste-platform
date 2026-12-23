<?php

declare(strict_types=1);

namespace PHPeste\Program\Actions;

use Illuminate\Validation\ValidationException;
use PHPeste\Cfp\Contracts\ProgramProposals;
use PHPeste\Community\Contracts\EditionMemberships;
use PHPeste\Community\Enums\EditionRole;
use PHPeste\Identity\Contracts\UserAccounts;
use PHPeste\Program\Events\ProgramPublished;
use PHPeste\Program\Models\ProgramSettings;
use PHPeste\Program\Models\ProgramVersion;
use PHPeste\Program\Models\Session;
use PHPeste\Program\Models\SessionSpeaker;
use PHPeste\Program\Publication\SnapshotBuilder;
use PHPeste\Program\Schedule\ProgramLock;
use PHPeste\Program\Schedule\SpeakerIds;

/**
 * Publica o rascunho: guarda uma versão nova com a grade como está agora,
 * que é o que a API pública passa a mostrar. Só publica o que está pronto:
 * sessão com horário precisa de sala e, com a opção ligada, todo palestrante
 * precisa ter confirmado participação (ou ser da equipe, como mediação).
 */
class PublishProgram
{
    public function __construct(
        private readonly ProgramLock $lock,
        private readonly SnapshotBuilder $snapshots,
        private readonly ProgramProposals $proposals,
        private readonly EditionMemberships $memberships,
        private readonly UserAccounts $users,
    ) {}

    public function handle(string $editionId, ?string $actorId): ProgramVersion
    {
        return $this->lock->within($editionId, function (ProgramSettings $settings) use ($editionId, $actorId): ProgramVersion {
            $sessions = Session::query()->forEdition($editionId)->whereNotNull('starts_at')->with(['room', 'speakers'])->oldest('starts_at')->orderBy('id')->get();

            $problems = $this->problems($editionId, $settings, array_values($sessions->all()));

            if ($problems !== []) {
                throw ValidationException::withMessages(['publish' => $problems]);
            }

            $version = $settings->published_version + 1;

            $published = ProgramVersion::create([
                'edition_id' => $editionId,
                'version' => $version,
                'snapshot' => $this->snapshots->build($editionId, $sessions),
                'published_by' => $actorId,
                'published_at' => now(),
            ]);

            $settings->forceFill(['published_version' => $version, 'published_at' => $published->published_at])->save();

            event(new ProgramPublished($editionId, $version, $sessions->count(), $actorId));

            return $published;
        }, marksChange: false);
    }

    /**
     * @param  list<Session>  $sessions
     * @return list<string>
     */
    private function problems(string $editionId, ProgramSettings $settings, array $sessions): array
    {
        if ($sessions === []) {
            return ['Ainda não há sessões com horário para publicar.'];
        }

        $problems = [];

        foreach ($sessions as $session) {
            if ($session->type->needsRoom() && $session->room_id === null) {
                $problems[] = sprintf('«%s» tem horário mas ainda não tem sala.', $session->title);
            }
        }

        if (!$settings->require_confirmed_speakers) {
            return $problems;
        }

        $confirmed = $this->proposals->confirmedSpeakerIds($editionId);
        $names = $this->users->profiles(SpeakerIds::of($sessions));

        foreach ($sessions as $session) {
            foreach ($session->speakers as $speaker) {
                if (!$this->isConfirmed($editionId, $speaker, $confirmed)) {
                    $problems[] = sprintf('«%s»: %s ainda não confirmou participação.', $session->title, $names[$speaker->user_id]['name'] ?? 'uma pessoa');
                }
            }
        }

        return $problems;
    }

    /**
     * @param  list<string>  $confirmed
     */
    private function isConfirmed(string $editionId, SessionSpeaker $speaker, array $confirmed): bool
    {
        return in_array($speaker->user_id, $confirmed, true) || $this->memberships->roleIn($editionId, $speaker->user_id) instanceof EditionRole;
    }
}
