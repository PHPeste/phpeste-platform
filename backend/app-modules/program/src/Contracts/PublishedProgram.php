<?php

declare(strict_types=1);

namespace PHPeste\Program\Contracts;

/**
 * A grade que o público vê: a última versão publicada, nunca o rascunho.
 */
interface PublishedProgram
{
    /**
     * @return array{version: int, published_at: string, timezone: string, rooms: list<array<string, mixed>>, tracks: list<array<string, mixed>>, sessions: list<array<string, mixed>>}|null `null` enquanto nada foi publicado
     */
    public function current(string $editionId): ?array;
}
