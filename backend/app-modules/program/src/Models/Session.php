<?php

declare(strict_types=1);

namespace PHPeste\Program\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use PHPeste\Community\Tenancy\BelongsToEdition;
use PHPeste\Program\Enums\SessionType;

/**
 * Horários ficam em UTC no banco; quem apresenta converte para o fuso da edição.
 *
 * @property string $id
 * @property string $edition_id
 * @property string|null $room_id
 * @property string $title
 * @property string|null $description
 * @property SessionType $type
 * @property string|null $track_id
 * @property string|null $proposal_id
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property int $duration_minutes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Room|null $room
 * @property-read Collection<int, SessionSpeaker> $speakers
 */
#[Fillable(['edition_id', 'room_id', 'title', 'description', 'type', 'track_id', 'proposal_id', 'starts_at', 'ends_at', 'duration_minutes'])]
#[Table(name: 'program_sessions')]
class Session extends Model
{
    use BelongsToEdition;
    use HasUuids;

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    /**
     * @return HasMany<SessionSpeaker, $this>
     */
    public function speakers(): HasMany
    {
        return $this->hasMany(SessionSpeaker::class, 'session_id')->orderBy('position');
    }

    public function scheduled(): bool
    {
        return $this->starts_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => SessionType::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'duration_minutes' => 'integer',
        ];
    }
}
