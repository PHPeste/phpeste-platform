<?php

declare(strict_types=1);

namespace PHPeste\Program\Actions;

use PHPeste\Program\Models\Room;
use PHPeste\Program\Schedule\ProgramLock;

class SaveRoom
{
    public function __construct(private readonly ProgramLock $lock) {}

    /**
     * @param  array{name?: string, capacity?: int|null}  $attributes
     */
    public function handle(string $editionId, ?Room $room, array $attributes): Room
    {
        return $this->lock->within($editionId, function () use ($editionId, $room, $attributes): Room {
            if ($room instanceof Room) {
                $room->fill($attributes)->save();

                return $room;
            }

            return Room::create([
                ...$attributes,
                'edition_id' => $editionId,
                'position' => Room::query()->forEdition($editionId)->count(),
            ]);
        });
    }
}
