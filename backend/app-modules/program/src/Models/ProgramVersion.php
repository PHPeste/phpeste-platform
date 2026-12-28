<?php

declare(strict_types=1);

namespace PHPeste\Program\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use PHPeste\Community\Tenancy\BelongsToEdition;

/**
 * A grade como estava no momento da publicação.
 *
 * @property string $id
 * @property string $edition_id
 * @property int $version
 * @property array<string, mixed> $snapshot
 * @property string|null $published_by
 * @property Carbon $published_at
 */
#[Fillable(['edition_id', 'version', 'snapshot', 'published_by', 'published_at'])]
#[Table(name: 'program_versions')]
class ProgramVersion extends Model
{
    use BelongsToEdition;
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['version' => 'integer', 'snapshot' => 'array', 'published_at' => 'datetime'];
    }
}
