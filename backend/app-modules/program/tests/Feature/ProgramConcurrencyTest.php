<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PHPeste\Community\Models\Edition;
use PHPeste\Identity\Models\User;
use PHPeste\Program\Models\Room;
use PHPeste\Program\Models\Session;

it('pedidos simultâneos para a mesma sala e o mesmo horário gravam só um', function (string $mode): void {
    $file = tempnam(sys_get_temp_dir(), 'program').'.sqlite';
    touch($file);
    config(['database.connections.sqlite.database' => $file]);
    DB::purge('sqlite');
    Artisan::call('migrate', ['--force' => true]);

    $edition = Edition::factory()->create(['starts_on' => '2027-10-08', 'ends_on' => '2027-10-09', 'timezone' => 'America/Fortaleza']);
    $rooms = collect(['Sala A', 'Sala B', 'Sala C'])->map(fn (string $name, int $i): Room => Room::create(['edition_id' => $edition->id, 'name' => $name, 'position' => $i]));
    $speaker = User::factory()->create();
    $script = __DIR__.'/../Fixtures/place.php';

    // `room`: todos na Sala A. `speaker`: cada um numa sala diferente, com a mesma pessoa.
    $attempts = collect(range(0, 5))->map(fn (int $i): array => [
        $edition->id,
        $mode === 'room' ? $rooms[0]->id : $rooms[$i % 3]->id,
        "Sessão {$i}",
        '2027-10-08T09:'.($i % 2 === 0 ? '00' : '30'),
        $mode === 'speaker' ? $speaker->id : '-',
    ]);

    $results = Process::pool(function ($pool) use ($script, $file, $attempts): void {
        foreach ($attempts as $index => $arguments) {
            $pool->as((string) $index)->env(['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $file, 'APP_ENV' => 'testing'])->command([PHP_BINARY, $script, ...$arguments]);
        }
    })->start()->wait();

    $outputs = collect($results)->map(fn ($result): string => mb_trim($result->output()));

    expect($outputs->every(fn (string $output): bool => in_array($output, ['ok', 'conflict'], true)))->toBeTrue($outputs->implode(','))
        ->and($outputs->filter(fn (string $output): bool => $output === 'ok')->count())->toBe(1)
        ->and(Session::query()->forEdition($edition->id)->count())->toBe(1);

    File::delete($file);
})->with(['room', 'speaker']);
