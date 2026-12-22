<?php

declare(strict_types=1);

namespace PHPeste\Program\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use PHPeste\Audit\Contracts\Auditable;
use PHPeste\Audit\Data\AuditRecord;

class ProgramPublished implements Auditable, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $editionId,
        public readonly int $version,
        public readonly int $sessions,
        public readonly ?string $actorId,
    ) {}

    public function auditRecord(): AuditRecord
    {
        return new AuditRecord($this->editionId, 'program.published', 'program', $this->editionId, $this->actorId, ['version' => $this->version - 1], ['version' => $this->version, 'sessions' => $this->sessions]);
    }
}
