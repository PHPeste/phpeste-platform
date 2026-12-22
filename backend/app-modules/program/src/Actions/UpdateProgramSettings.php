<?php

declare(strict_types=1);

namespace PHPeste\Program\Actions;

use PHPeste\Program\Models\ProgramSettings;
use PHPeste\Program\Schedule\ProgramLock;

class UpdateProgramSettings
{
    public function __construct(private readonly ProgramLock $lock) {}

    public function handle(string $editionId, bool $requireConfirmedSpeakers): ProgramSettings
    {
        return $this->lock->within($editionId, function (ProgramSettings $settings) use ($requireConfirmedSpeakers): ProgramSettings {
            $settings->forceFill(['require_confirmed_speakers' => $requireConfirmedSpeakers])->save();

            return $settings;
        });
    }
}
