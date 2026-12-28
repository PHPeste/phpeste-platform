<?php

declare(strict_types=1);

namespace PHPeste\Program\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use PHPeste\Program\Schedule\EditionClock;

/**
 * Mover uma sessão na grade (arrastar): sala e horário, e só isso. O horário
 * sempre vem (`starts_at: null` devolve a sessão para a fila de pendentes);
 * a sala só muda se vier.
 */
class ScheduleSessionRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'room_id' => ['sometimes', 'nullable', 'uuid'],
            'starts_at' => ['present', 'nullable', 'date_format:'.EditionClock::INPUT_FORMAT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['starts_at.date_format' => 'Use o horário no formato AAAA-MM-DDTHH:MM (horário da edição).'];
    }

    /**
     * @return array{room_id?: string|null, starts_at?: string|null}
     */
    public function placement(): array
    {
        $data = [];

        foreach (['room_id', 'starts_at'] as $key) {
            if ($this->has($key)) {
                $data[$key] = $this->filled($key) ? $this->string($key)->toString() : null;
            }
        }

        return $data;
    }
}
