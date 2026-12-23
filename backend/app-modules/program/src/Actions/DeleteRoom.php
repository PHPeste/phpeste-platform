<?php

declare(strict_types=1);

namespace PHPeste\Program\Actions;

use Illuminate\Validation\ValidationException;
use PHPeste\Program\Models\Room;
use PHPeste\Program\Models\Session;
use PHPeste\Program\Schedule\ProgramLock;

class DeleteRoom
{
    public function __construct(private readonly ProgramLock $lock) {}

    public function handle(Room $room): void
    {
        $this->lock->within($room->edition_id, function () use ($room): void {
            if (Session::query()->forEdition($room->edition_id)->where('room_id', $room->id)->exists()) {
                throw ValidationException::withMessages(['room' => 'Esta sala tem sessões. Mude as sessões de sala ou remova-as antes.']);
            }

            $room->delete();

            // Mantém as posições de 0 a n−1.
            Room::query()->forEdition($room->edition_id)->orderBy('position')->orderBy('id')->get()
                ->each(fn (Room $remaining, int $position) => $remaining->position === $position ? null : $remaining->forceFill(['position' => $position])->save());
        });
    }
}
