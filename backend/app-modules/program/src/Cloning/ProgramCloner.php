<?php

declare(strict_types=1);

namespace PHPeste\Program\Cloning;

use PHPeste\Community\Contracts\EditionCloner;
use PHPeste\Program\Models\Room;

/**
 * Leva as salas para a próxima edição. Sessões não vão: a grade nasce da
 * programação nova, com os palestrantes e horários do ano.
 */
class ProgramCloner implements EditionCloner
{
    public function key(): string
    {
        return 'program';
    }

    public function label(): string
    {
        return 'Salas da programação (sem sessões)';
    }

    public function clone(string $sourceEditionId, string $targetEditionId): void
    {
        $rooms = Room::query()->forEdition($sourceEditionId)->orderBy('position')->orderBy('id')->get();

        foreach ($rooms->values() as $position => $room) {
            Room::create(['edition_id' => $targetEditionId, 'name' => $room->name, 'capacity' => $room->capacity, 'position' => $position]);
        }
    }
}
