<?php

declare(strict_types=1);

namespace PHPeste\Program\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveProgramSettingsRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['require_confirmed_speakers' => ['required', 'boolean']];
    }
}
