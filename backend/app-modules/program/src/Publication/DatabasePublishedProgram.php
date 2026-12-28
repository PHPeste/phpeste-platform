<?php

declare(strict_types=1);

namespace PHPeste\Program\Publication;

use PHPeste\Program\Contracts\PublishedProgram;
use PHPeste\Program\Models\ProgramVersion;

class DatabasePublishedProgram implements PublishedProgram
{
    public function current(string $editionId): ?array
    {
        $version = ProgramVersion::query()->forEdition($editionId)->orderByDesc('version')->first();

        if (!$version instanceof ProgramVersion) {
            return null;
        }

        /** @var array{timezone: string, rooms: list<array<string, mixed>>, tracks: list<array<string, mixed>>, sessions: list<array<string, mixed>>} $snapshot */
        $snapshot = $version->snapshot;

        return [
            'version' => $version->version,
            'published_at' => $version->published_at->toIso8601String(),
            ...$snapshot,
        ];
    }
}
