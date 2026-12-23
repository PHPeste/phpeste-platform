<?php

declare(strict_types=1);

namespace PHPeste\Program\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPeste\Cfp\Contracts\ProgramProposals;
use PHPeste\Identity\Contracts\UserAccounts;
use PHPeste\Program\Enums\SessionType;
use PHPeste\Program\Models\Room;
use PHPeste\Program\Models\Session;
use PHPeste\Program\Models\SessionSpeaker;
use PHPeste\Program\Schedule\ConflictDetector;
use PHPeste\Program\Schedule\EditionClock;
use PHPeste\Program\Schedule\ProgramLock;
use PHPeste\Program\Schedule\ScheduleConflict;

/**
 * Cria ou edita uma sessão e é o único caminho que dá (ou muda) o horário
 * dela. Tudo roda com a grade da edição travada: o conflito de sala ou de
 * palestrante é checado e a sessão gravada sem ninguém passar no meio.
 */
class SaveSession
{
    /** Duração padrão, em minutos, quando ninguém informa. */
    private const array DEFAULT_MINUTES = ['talk' => 30, 'workshop' => 120, 'panel' => 45, 'keynote' => 45, 'break' => 15];

    public function __construct(
        private readonly ProgramLock $lock,
        private readonly ConflictDetector $conflicts,
        private readonly EditionClock $clock,
        private readonly ProgramProposals $proposals,
        private readonly UserAccounts $users,
    ) {}

    /**
     * `starts_at` é o horário local da edição (`Y-m-d\TH:i`) ou null para
     * tirar a sessão do horário. Só as chaves presentes mudam.
     *
     * @param  array{title?: string, description?: string|null, type?: SessionType, track_id?: string|null, proposal_id?: string|null, room_id?: string|null, starts_at?: string|null, duration_minutes?: int, speaker_ids?: list<string>}  $attributes
     */
    public function handle(string $editionId, ?Session $session, array $attributes): Session
    {
        return $this->lock->within($editionId, function () use ($editionId, $session, $attributes): Session {
            $session = $session instanceof Session ? $session->fresh(['speakers']) ?? $session : null;
            $data = $session instanceof Session ? $this->merge($session, $attributes) : $this->fromScratch($editionId, $attributes);

            $this->ensureRoom($editionId, $data['room_id']);
            $this->ensureTrack($editionId, $data['track_id']);
            $this->ensureSpeakers($data['type'], $data['speaker_ids']);

            $startsAt = $data['starts_at'] === null ? null : $this->clock->parse($editionId, $data['starts_at']);
            $endsAt = $startsAt?->copy()->addMinutes($data['duration_minutes']);

            if ($startsAt instanceof Carbon && $endsAt instanceof Carbon) {
                $outside = $this->clock->outsideEditionDays($editionId, $startsAt, $endsAt);

                if ($outside !== null) {
                    throw ValidationException::withMessages(['starts_at' => $outside]);
                }

                $found = $this->conflicts->find($editionId, $session?->id, $data['room_id'], $data['speaker_ids'], $startsAt, $endsAt);

                if ($found !== []) {
                    throw ScheduleConflict::exception($found);
                }
            }

            $row = [
                'room_id' => $data['room_id'],
                'title' => $data['title'],
                'description' => $data['description'],
                'type' => $data['type'],
                'track_id' => $data['track_id'],
                'proposal_id' => $data['proposal_id'],
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'duration_minutes' => $data['duration_minutes'],
            ];

            if ($session instanceof Session) {
                $session->fill($row)->save();
            } else {
                $session = Session::create([...$row, 'edition_id' => $editionId]);
            }

            $this->syncSpeakers($session, $data['speaker_ids']);

            return $session->load(['room', 'speakers']);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{title: string, description: string|null, type: SessionType, track_id: string|null, proposal_id: string|null, room_id: string|null, starts_at: string|null, duration_minutes: int, speaker_ids: list<string>}
     */
    private function fromScratch(string $editionId, array $attributes): array
    {
        $proposal = null;

        if (($attributes['proposal_id'] ?? null) !== null) {
            $proposal = $this->confirmedProposal($editionId, (string) $attributes['proposal_id']);
        }

        $given = $attributes['type'] ?? null;
        $type = $given instanceof SessionType ? $given : SessionType::fromProposalFormat($proposal['format'] ?? null);

        return [
            'title' => $attributes['title'] ?? $proposal['title'] ?? throw ValidationException::withMessages(['title' => 'Informe o título da sessão.']),
            'description' => array_key_exists('description', $attributes) ? $attributes['description'] : ($proposal['summary'] ?? null),
            'type' => $type,
            'track_id' => array_key_exists('track_id', $attributes) ? $attributes['track_id'] : ($proposal['track_id'] ?? null),
            'proposal_id' => $proposal['id'] ?? null,
            'room_id' => $attributes['room_id'] ?? null,
            'starts_at' => $attributes['starts_at'] ?? null,
            'duration_minutes' => $attributes['duration_minutes'] ?? $proposal['minutes'] ?? self::DEFAULT_MINUTES[$type->value],
            'speaker_ids' => array_key_exists('speaker_ids', $attributes) ? $attributes['speaker_ids'] : ($proposal['speaker_ids'] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{title: string, description: string|null, type: SessionType, track_id: string|null, proposal_id: string|null, room_id: string|null, starts_at: string|null, duration_minutes: int, speaker_ids: list<string>}
     */
    private function merge(Session $session, array $attributes): array
    {
        $current = [
            'title' => $session->title,
            'description' => $session->description,
            'type' => $session->type,
            'track_id' => $session->track_id,
            'proposal_id' => $session->proposal_id,
            'room_id' => $session->room_id,
            // Horário local da edição, o mesmo formato que chega no cadastro.
            'starts_at' => $session->starts_at === null ? null : $this->clock->day($session->edition_id, $session->starts_at).'T'.$this->clock->time($session->edition_id, $session->starts_at),
            'duration_minutes' => $session->duration_minutes,
            'speaker_ids' => $session->speakers->pluck('user_id')->all(),
        ];

        unset($attributes['proposal_id']);

        /** @var array{title: string, description: string|null, type: SessionType, track_id: string|null, proposal_id: string|null, room_id: string|null, starts_at: string|null, duration_minutes: int, speaker_ids: list<string>} $merged */
        $merged = [...$current, ...$attributes];

        return $merged;
    }

    /**
     * @return array{id: string, title: string, summary: string|null, format: string|null, minutes: int|null, track_id: string|null, speaker_ids: list<string>}
     */
    private function confirmedProposal(string $editionId, string $proposalId): array
    {
        $proposal = collect($this->proposals->confirmed($editionId))->firstWhere('id', $proposalId);

        if ($proposal === null) {
            throw ValidationException::withMessages(['proposal_id' => 'Esta proposta não está confirmada pelo palestrante.']);
        }

        if (Session::query()->forEdition($editionId)->where('proposal_id', $proposalId)->exists()) {
            throw ValidationException::withMessages(['proposal_id' => 'Esta proposta já está na grade.']);
        }

        return $proposal;
    }

    private function ensureRoom(string $editionId, ?string $roomId): void
    {
        if ($roomId !== null && !Room::query()->forEdition($editionId)->whereKey($roomId)->exists()) {
            throw ValidationException::withMessages(['room_id' => 'Esta sala não é desta edição.']);
        }
    }

    private function ensureTrack(string $editionId, ?string $trackId): void
    {
        if ($trackId !== null && !in_array($trackId, array_column($this->proposals->tracks($editionId), 'id'), true)) {
            throw ValidationException::withMessages(['track_id' => 'Esta trilha não é desta edição.']);
        }
    }

    /**
     * @param  list<string>  $speakerIds
     */
    private function ensureSpeakers(SessionType $type, array $speakerIds): void
    {
        if ($speakerIds === []) {
            return;
        }

        if (!$type->hasSpeakers()) {
            throw ValidationException::withMessages(['speaker_ids' => 'Pausa não tem palestrante.']);
        }

        if (count($this->users->profiles($speakerIds)) !== count(array_unique($speakerIds))) {
            throw ValidationException::withMessages(['speaker_ids' => 'Há palestrante que não existe.']);
        }
    }

    /**
     * @param  list<string>  $speakerIds
     */
    private function syncSpeakers(Session $session, array $speakerIds): void
    {
        $speakerIds = array_values(array_unique($speakerIds));

        SessionSpeaker::query()->forEdition($session->edition_id)->where('session_id', $session->id)->whereNotIn('user_id', $speakerIds)->delete();

        foreach ($speakerIds as $position => $userId) {
            SessionSpeaker::query()->forEdition($session->edition_id)->updateOrCreate(
                ['session_id' => $session->id, 'user_id' => $userId],
                ['edition_id' => $session->edition_id, 'position' => $position],
            );
        }
    }
}
