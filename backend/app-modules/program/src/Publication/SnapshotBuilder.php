<?php

declare(strict_types=1);

namespace PHPeste\Program\Publication;

use Illuminate\Support\Collection;
use PHPeste\Cfp\Contracts\ProgramProposals;
use PHPeste\Identity\Contracts\SpeakerProfiles;
use PHPeste\Identity\Contracts\UserAccounts;
use PHPeste\Program\Models\Room;
use PHPeste\Program\Models\Session;
use PHPeste\Program\Models\SessionSpeaker;
use PHPeste\Program\Schedule\EditionClock;
use PHPeste\Program\Schedule\SpeakerIds;

/**
 * Monta a grade como o público vai ver: só as sessões com horário, com o
 * perfil público de quem palestra (nada de e-mail nem dado privado).
 */
class SnapshotBuilder
{
    public function __construct(
        private readonly EditionClock $clock,
        private readonly ProgramProposals $proposals,
        private readonly SpeakerProfiles $profiles,
        private readonly UserAccounts $users,
    ) {}

    /**
     * @param  Collection<int, Session>  $sessions  as sessões com horário, já com sala e palestrantes
     * @return array{timezone: string, rooms: list<array<string, mixed>>, tracks: list<array<string, mixed>>, sessions: list<array<string, mixed>>}
     */
    public function build(string $editionId, Collection $sessions): array
    {
        $rooms = Room::query()->forEdition($editionId)->orderBy('position')->orderBy('id')->get();
        $tracks = $this->proposals->tracks($editionId);
        $trackNames = array_column($tracks, 'name', 'id');
        $speakerIds = SpeakerIds::of($sessions);
        $people = $this->people($speakerIds);

        return [
            'timezone' => $this->clock->timezone($editionId),
            'rooms' => array_values($rooms->map(fn (Room $room): array => ['id' => $room->id, 'name' => $room->name, 'capacity' => $room->capacity, 'position' => $room->position])->all()),
            'tracks' => $tracks,
            'sessions' => array_values($sessions->sortBy([['starts_at', 'asc'], ['id', 'asc']])->values()->map(fn (Session $session): array => [
                'id' => $session->id,
                'title' => $session->title,
                'description' => $session->description,
                'type' => $session->type->value,
                'type_label' => $session->type->label(),
                'track_id' => $session->track_id,
                'track' => $trackNames[$session->track_id] ?? null,
                'room_id' => $session->room_id,
                'starts_at' => $this->clock->iso($editionId, $session->starts_at),
                'ends_at' => $this->clock->iso($editionId, $session->ends_at),
                'duration_minutes' => $session->duration_minutes,
                'speakers' => $session->speakers->map(fn (SessionSpeaker $speaker): array => $people[$speaker->user_id] ?? ['id' => $speaker->user_id, 'name' => 'Palestrante', 'job_title' => null, 'company' => null, 'photo_url' => null])->values()->all(),
            ])->all()),
        ];
    }

    /**
     * @param  list<string>  $userIds
     * @return array<string, array{id: string, name: string, job_title: string|null, company: string|null, photo_url: string|null}>
     */
    private function people(array $userIds): array
    {
        $accounts = $this->users->profiles($userIds);
        $people = [];

        foreach ($userIds as $userId) {
            $public = $this->profiles->publicProfile($userId);
            $people[$userId] = [
                'id' => $userId,
                'name' => $public['display_name'] ?? $accounts[$userId]['name'] ?? 'Palestrante',
                'job_title' => $public['job_title'] ?? null,
                'company' => $public['company'] ?? null,
                'photo_url' => $public['photo_url'] ?? null,
            ];
        }

        return $people;
    }
}
