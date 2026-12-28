<?php

declare(strict_types=1);

namespace PHPeste\Program\Listeners;

use PHPeste\Community\Contracts\EditionDirectory;
use PHPeste\Program\Events\ProgramPublished;
use PHPeste\Program\PublicApi\PublicProgramCache;

/**
 * Publicar uma grade muda o que o público vê dela e também o "palestrou em" das
 * edições seguintes da mesma comunidade: as duas ficam com cache novo.
 */
class RefreshPublicProgramCache
{
    public function __construct(
        private readonly PublicProgramCache $cache,
        private readonly EditionDirectory $editions,
    ) {}

    public function handle(ProgramPublished $event): void
    {
        $this->cache->bump($event->editionId);

        foreach ($this->editions->laterEditions($event->editionId) as $later) {
            $this->cache->bump($later);
        }
    }
}
