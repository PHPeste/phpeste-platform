<?php

declare(strict_types=1);

namespace PHPeste\Program\Schedule;

use Illuminate\Support\Collection;
use PHPeste\Cfp\Contracts\ProgramProposals;
use PHPeste\Community\Contracts\EditionMemberships;
use PHPeste\Community\Enums\EditionRole;
use PHPeste\Identity\Contracts\UserAccounts;
use PHPeste\Program\Enums\SessionType;
use PHPeste\Program\Models\ProgramSettings;
use PHPeste\Program\Models\Room;
use PHPeste\Program\Models\Session;
use PHPeste\Program\Models\SessionSpeaker;

/**
 * O quadro da grade para o painel: salas, sessões com horário, fila de
 * pendentes (sem horário), estado da publicação e o que ainda pode virar
 * sessão (propostas confirmadas fora da grade).
 */
class ProgramPresenter
{
    public function __construct(
        private readonly EditionClock $clock,
        private readonly ProgramProposals $proposals,
        private readonly EditionMemberships $memberships,
        private readonly UserAccounts $users,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function board(string $editionId, ProgramSettings $settings): array
    {
        $rooms = Room::query()->forEdition($editionId)->orderBy('position')->orderBy('id')->get();
        $sessions = Session::query()->forEdition($editionId)->with('speakers')->oldest('starts_at')->orderBy('id')->get();
        $tracks = $this->proposals->tracks($editionId);
        $confirmed = $this->proposals->confirmedSpeakerIds($editionId);
        $names = $this->users->profiles(SpeakerIds::of($sessions));
        $onGrid = $sessions->pluck('proposal_id')->filter()->all();

        $presented = $sessions->map(fn (Session $session): array => $this->session($session, $settings, $confirmed, $names, array_column($tracks, 'name', 'id')));

        return [
            'timezone' => $this->clock->timezone($editionId),
            'settings' => ['require_confirmed_speakers' => $settings->require_confirmed_speakers],
            'publication' => $this->publication($settings),
            'rooms' => $rooms->map(fn (Room $room): array => $this->room($room))->values()->all(),
            'tracks' => $tracks,
            'sessions' => $presented->filter(fn (array $session): bool => $session['scheduled'])->values()->all(),
            'pending' => $presented->reject(fn (array $session): bool => $session['scheduled'])->values()->all(),
            'candidates' => collect($this->proposals->confirmed($editionId))
                ->reject(fn (array $proposal): bool => in_array($proposal['id'], $onGrid, true))
                ->map(fn (array $proposal): array => [...$proposal, 'type' => SessionType::fromProposalFormat($proposal['format'])->value])
                ->values()->all(),
            'totals' => [
                'sessions' => $sessions->count(),
                'scheduled' => $presented->where('scheduled', true)->count(),
                'pending' => $presented->where('scheduled', false)->count(),
                'rooms' => $rooms->count(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function publication(ProgramSettings $settings): array
    {
        return [
            'version' => $settings->published_version,
            'published_at' => $settings->published_at?->toIso8601String(),
            'has_unpublished_changes' => $settings->published_version === 0 ? $settings->changed_at !== null : $settings->hasUnpublishedChanges(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function room(Room $room): array
    {
        return ['id' => $room->id, 'name' => $room->name, 'capacity' => $room->capacity, 'position' => $room->position];
    }

    /**
     * @param  list<string>  $confirmed
     * @param  array<string, array{id: string, name: string, email: string, last_seen_at: string|null}>  $names
     * @param  array<string, string>  $trackNames
     * @return array<string, mixed>
     */
    public function session(Session $session, ProgramSettings $settings, array $confirmed, array $names, array $trackNames): array
    {
        $editionId = $session->edition_id;
        $warnings = [];

        $speakers = $session->speakers->map(function (SessionSpeaker $speaker) use ($editionId, $confirmed, $names, &$warnings, $settings): array {
            $isConfirmed = in_array($speaker->user_id, $confirmed, true) || $this->memberships->roleIn($editionId, $speaker->user_id) instanceof EditionRole;

            if (!$isConfirmed && $settings->require_confirmed_speakers) {
                $warnings[] = 'speaker_unconfirmed';
            }

            return ['id' => $speaker->user_id, 'name' => $names[$speaker->user_id]['name'] ?? 'Palestrante', 'confirmed' => $isConfirmed];
        })->values()->all();

        if ($session->scheduled() && $session->type->needsRoom() && $session->room_id === null) {
            $warnings[] = 'no_room';
        }

        return [
            'id' => $session->id,
            'title' => $session->title,
            'description' => $session->description,
            'type' => $session->type->value,
            'type_label' => $session->type->label(),
            'track_id' => $session->track_id,
            'track' => $trackNames[$session->track_id] ?? null,
            'proposal_id' => $session->proposal_id,
            'room_id' => $session->room_id,
            'scheduled' => $session->scheduled(),
            'day' => $this->clock->day($editionId, $session->starts_at),
            'starts_at' => $this->clock->iso($editionId, $session->starts_at),
            'ends_at' => $this->clock->iso($editionId, $session->ends_at),
            'duration_minutes' => $session->duration_minutes,
            'speakers' => $speakers,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * @param  Collection<int, Session>|list<Session>  $sessions
     * @return list<array<string, mixed>>
     */
    public function sessions(string $editionId, ProgramSettings $settings, Collection|array $sessions): array
    {
        $sessions = $sessions instanceof Collection ? $sessions->values() : Collection::make($sessions);

        foreach ($sessions as $session) {
            $session->loadMissing('speakers');
        }

        $names = $this->users->profiles(SpeakerIds::of($sessions));
        $trackNames = array_column($this->proposals->tracks($editionId), 'name', 'id');
        $confirmed = $this->proposals->confirmedSpeakerIds($editionId);

        return array_values($sessions->map(fn (Session $session): array => $this->session($session, $settings, $confirmed, $names, $trackNames))->all());
    }
}
