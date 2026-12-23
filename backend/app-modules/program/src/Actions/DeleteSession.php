<?php

declare(strict_types=1);

namespace PHPeste\Program\Actions;

use PHPeste\Program\Models\Session;
use PHPeste\Program\Schedule\ProgramLock;

class DeleteSession
{
    public function __construct(private readonly ProgramLock $lock) {}

    public function handle(Session $session): void
    {
        $this->lock->within($session->edition_id, fn () => $session->delete());
    }
}
