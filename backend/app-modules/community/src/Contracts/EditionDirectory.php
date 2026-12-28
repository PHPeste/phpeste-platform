<?php

declare(strict_types=1);

namespace PHPeste\Community\Contracts;

interface EditionDirectory
{
    public function isPublished(string $editionId): bool;

    /**
     * @return array{id: string, name: string, starts_on: string|null, ends_on: string|null, city: string|null, state: string|null, timezone: string, status: string}|null
     */
    public function summary(string $editionId): ?array;

    /**
     * @return array{mode: string, external_url: string|null}
     */
    public function site(string $editionId): array;

    /**
     * Comunidade dona da edição: o que é "global" para outro módulo (ex.:
     * fornecedores) é global dentro da comunidade, nunca entre comunidades.
     */
    public function communityId(string $editionId): ?string;

    /**
     * @param  list<string>  $editionIds
     * @return array<string, array{id: string, name: string, starts_on: string|null}>
     */
    public function names(array $editionIds): array;

    /**
     * As outras edições já publicadas da mesma comunidade que começaram antes desta, da mais antiga para a mais recente.
     *
     * @return list<array{id: string, name: string, year: int}>
     */
    public function previousEditions(string $editionId): array;

    /**
     * Os ids das outras edições da mesma comunidade que começam depois desta.
     *
     * @return list<string>
     */
    public function laterEditions(string $editionId): array;
}
