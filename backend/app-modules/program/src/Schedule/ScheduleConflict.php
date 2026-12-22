<?php

declare(strict_types=1);

namespace PHPeste\Program\Schedule;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * 422 com a lista de sessões em conflito, para o painel mostrar qual é.
 */
final class ScheduleConflict extends ValidationException
{
    /**
     * @var list<array{kind: string, session_id: string, title: string, room: string|null, speaker_id: string|null, starts_at: string|null, ends_at: string|null, message: string}>
     */
    private array $conflicts = [];

    /**
     * @var list<string>
     */
    private array $messages = [];

    /**
     * @param  list<array{kind: string, session_id: string, title: string, room: string|null, speaker_id: string|null, starts_at: string|null, ends_at: string|null, message: string}>  $conflicts
     */
    public static function exception(array $conflicts): self
    {
        $messages = array_values(array_unique(array_column($conflicts, 'message')));
        $validator = validator([], []);
        $validator->errors()->add('starts_at', $messages[0]);
        foreach (array_slice($messages, 1) as $message) {
            $validator->errors()->add('starts_at', $message);
        }

        $exception = new self($validator);
        $exception->conflicts = $conflicts;
        $exception->messages = $messages;

        return $exception;
    }

    public function render(Request $request): JsonResponse
    {
        $messages = $this->messages;

        return response()->json([
            'code' => 'schedule_conflict',
            'message' => $messages[0].(count($messages) > 1 ? sprintf(' (e mais %d)', count($messages) - 1) : ''),
            'errors' => ['starts_at' => $messages],
            'conflicts' => $this->conflicts,
            'request_id' => $request->attributes->get('request_id'),
        ], 422);
    }
}
