<?php

declare(strict_types=1);

namespace PHPeste\Program\Schedule;

use Closure;
use Illuminate\Support\Facades\DB;
use PHPeste\Program\Models\ProgramSettings;

/**
 * Serializa quem mexe na grade de uma edição: a linha de `program_settings`
 * é travada (`lockForUpdate`) durante a transação, então a checagem de
 * conflito e a gravação nunca correm em paralelo para a mesma edição.
 */
class ProgramLock
{
    /**
     * @template TResult
     *
     * @param  Closure(ProgramSettings): TResult  $callback
     * @return TResult
     */
    public function within(string $editionId, Closure $callback, bool $marksChange = true): mixed
    {
        // Fora da transação: se duas requisições criam a linha juntas, uma ignora.
        DB::table('program_settings')->insertOrIgnore([
            'edition_id' => $editionId,
            'require_confirmed_speakers' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::transaction(function () use ($editionId, $callback, $marksChange): mixed {
            $settings = ProgramSettings::query()->whereKey($editionId)->lockForUpdate()->firstOrFail();
            $result = $callback($settings);

            if ($marksChange) {
                $settings->forceFill(['changed_at' => now()])->save();
            }

            return $result;
        });
    }
}
