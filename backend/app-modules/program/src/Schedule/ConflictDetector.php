<?php

declare(strict_types=1);

namespace PHPeste\Program\Schedule;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Carbon;
use PHPeste\Identity\Contracts\UserAccounts;
use PHPeste\Program\Models\Session;

/**
 * Acha as sessões que se sobrepõem a um horário: mesma sala, ou algum
 * palestrante que já está em outra sessão no mesmo intervalo. Encostar (uma
 * termina às 09:30 e a outra começa às 09:30) não é conflito.
 */
class ConflictDetector
{
    public function __construct(
        private readonly EditionClock $clock,
        private readonly UserAccounts $users,
    ) {}

    /**
     * @param  list<string>  $speakerIds
     * @return list<array{kind: string, session_id: string, title: string, room: string|null, speaker_id: string|null, starts_at: string|null, ends_at: string|null, message: string}>
     */
    public function find(string $editionId, ?string $ignoreSessionId, ?string $roomId, array $speakerIds, Carbon $startsAt, Carbon $endsAt): array
    {
        if ($roomId === null && $speakerIds === []) {
            return [];
        }

        $others = Session::query()->forEdition($editionId)
            ->whereNotNull('starts_at')
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->when($ignoreSessionId !== null, fn ($query) => $query->whereKeyNot($ignoreSessionId))
            ->where(function (Builder $query) use ($roomId, $speakerIds): void {
                if ($roomId !== null) {
                    $query->orWhere('room_id', $roomId);
                }

                if ($speakerIds !== []) {
                    $query->orWhereHas('speakers', fn (Builder $speakers) => $speakers->whereIn('user_id', $speakerIds));
                }
            })
            ->with(['room', 'speakers'])
            ->oldest('starts_at')->orderBy('id')
            ->get();

        $names = $this->users->profiles($speakerIds);
        $conflicts = [];

        foreach ($others as $other) {
            $window = sprintf('das %s às %s', $this->clock->time($editionId, $other->starts_at), $this->clock->time($editionId, $other->ends_at));
            $place = $other->room?->name;

            if ($roomId !== null && $other->room_id === $roomId) {
                $conflicts[] = $this->conflict('room', $other, $editionId, null, sprintf('Conflito de sala: «%s» já ocupa %s %s.', $other->title, $place ?? 'a sala', $window));
            }

            foreach ($other->speakers as $speaker) {
                if (in_array($speaker->user_id, $speakerIds, true)) {
                    $name = $names[$speaker->user_id]['name'] ?? 'Esta pessoa';
                    $conflicts[] = $this->conflict('speaker', $other, $editionId, $speaker->user_id, sprintf('Conflito de palestrante: %s já está em «%s»%s %s.', $name, $other->title, $place === null ? '' : " ({$place})", $window));
                }
            }
        }

        return $conflicts;
    }

    /**
     * @return array{kind: string, session_id: string, title: string, room: string|null, speaker_id: string|null, starts_at: string|null, ends_at: string|null, message: string}
     */
    private function conflict(string $kind, Session $other, string $editionId, ?string $speakerId, string $message): array
    {
        return [
            'kind' => $kind,
            'session_id' => $other->id,
            'title' => $other->title,
            'room' => $other->room?->name,
            'speaker_id' => $speakerId,
            'starts_at' => $this->clock->iso($editionId, $other->starts_at),
            'ends_at' => $this->clock->iso($editionId, $other->ends_at),
            'message' => $message,
        ];
    }
}
