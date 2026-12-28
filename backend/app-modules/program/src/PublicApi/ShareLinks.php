<?php

declare(strict_types=1);

namespace PHPeste\Program\PublicApi;

use PHPeste\Branding\Contracts\EditionSites;

/**
 * Link que a pessoa compartilha de uma sessão ou de um palestrante. Hoje aponta
 * para o site da edição; o domínio de links do app (B56) entra aqui, num lugar só.
 */
class ShareLinks
{
    public function __construct(private readonly EditionSites $sites) {}

    public function session(string $editionId, string $sessionId): string
    {
        return $this->base($editionId)."/programacao/{$sessionId}";
    }

    public function speaker(string $editionId, string $userId): string
    {
        return $this->base($editionId)."/palestrantes/{$userId}";
    }

    private function base(string $editionId): string
    {
        return mb_rtrim($this->sites->url($editionId), '/');
    }
}
