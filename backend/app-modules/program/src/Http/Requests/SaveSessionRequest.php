<?php

declare(strict_types=1);

namespace PHPeste\Program\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use PHPeste\Program\Enums\SessionType;
use PHPeste\Program\Schedule\EditionClock;

class SaveSessionRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'title' => [$creating ? 'required_without:proposal_id' : 'sometimes', 'string', 'min:1', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'type' => [$creating ? 'required_without:proposal_id' : 'sometimes', Rule::enum(SessionType::class)],
            'track_id' => ['sometimes', 'nullable', 'uuid'],
            'proposal_id' => [$creating ? 'sometimes' : 'prohibited', 'nullable', 'uuid'],
            'room_id' => ['sometimes', 'nullable', 'uuid'],
            'starts_at' => ['sometimes', 'nullable', 'date_format:'.EditionClock::INPUT_FORMAT],
            'duration_minutes' => ['sometimes', 'integer', 'min:5', 'max:720'],
            'speaker_ids' => ['sometimes', 'array', 'max:8'],
            'speaker_ids.*' => ['uuid', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'proposal_id.prohibited' => 'A proposta de uma sessão não muda; crie outra sessão.',
            'starts_at.date_format' => 'Use o horário no formato AAAA-MM-DDTHH:MM (horário da edição).',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesForSession(): array
    {
        $data = [];

        foreach (['title', 'description'] as $key) {
            if ($this->has($key)) {
                $data[$key] = $this->filled($key) ? $this->string($key)->trim()->toString() : null;
            }
        }

        if ($this->filled('type')) {
            $data['type'] = SessionType::from($this->string('type')->toString());
        }

        foreach (['track_id', 'proposal_id', 'room_id', 'starts_at'] as $key) {
            if ($this->has($key)) {
                $data[$key] = $this->filled($key) ? $this->string($key)->toString() : null;
            }
        }

        if ($this->filled('duration_minutes')) {
            $data['duration_minutes'] = $this->integer('duration_minutes');
        }

        if ($this->has('speaker_ids')) {
            $data['speaker_ids'] = array_values(array_map(strval(...), (array) $this->validated('speaker_ids', [])));
        }

        return $data;
    }
}
