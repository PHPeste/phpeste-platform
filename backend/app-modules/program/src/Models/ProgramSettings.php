<?php

declare(strict_types=1);

namespace PHPeste\Program\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Opções e estado de publicação da grade de uma edição. Uma linha por
 * edição, criada na primeira vez que alguém mexe na grade.
 *
 * @property string $edition_id
 * @property bool $require_confirmed_speakers
 * @property int $published_version
 * @property Carbon|null $published_at
 * @property Carbon|null $changed_at
 */
#[Fillable(['edition_id', 'require_confirmed_speakers', 'published_version', 'published_at', 'changed_at'])]
#[Table(name: 'program_settings', key: 'edition_id', keyType: 'string')]
#[WithoutIncrementing]
class ProgramSettings extends Model
{
    /**
     * Há mudança no rascunho que o público ainda não vê.
     */
    public function hasUnpublishedChanges(): bool
    {
        if ($this->changed_at === null) {
            return false;
        }

        return $this->published_at === null || $this->changed_at->gt($this->published_at);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'require_confirmed_speakers' => 'boolean',
            'published_version' => 'integer',
            'published_at' => 'datetime',
            'changed_at' => 'datetime',
        ];
    }
}
