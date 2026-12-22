<?php

declare(strict_types=1);

namespace PHPeste\Program\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveRoomRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'min:1', 'max:80'],
            'capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /**
     * @return array{name?: string, capacity?: int|null}
     */
    public function room(): array
    {
        $data = [];

        if ($this->has('name')) {
            $data['name'] = $this->string('name')->trim()->toString();
        }

        if ($this->has('capacity')) {
            $data['capacity'] = $this->filled('capacity') ? $this->integer('capacity') : null;
        }

        return $data;
    }
}
