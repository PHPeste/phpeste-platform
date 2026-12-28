<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use PHPeste\Community\Tenancy\CurrentEdition;
use PHPeste\Program\Actions\SaveSession;
use PHPeste\Program\Enums\SessionType;

require __DIR__.'/../../../../vendor/autoload.php';

$app = require __DIR__.'/../../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// SQLite: IMMEDIATE faz a transação pegar o lock de escrita no começo,
// como o lockForUpdate faz no MySQL.
config(['database.connections.sqlite.busy_timeout' => 15_000, 'database.connections.sqlite.transaction_mode' => 'IMMEDIATE']);

[, $editionId, $roomId, $title, $startsAt, $speakerId] = $argv;

try {
    resolve(CurrentEdition::class)->run($editionId, function () use ($editionId, $roomId, $title, $startsAt, $speakerId): void {
        resolve(SaveSession::class)->handle($editionId, null, [
            'title' => $title,
            'type' => SessionType::Talk,
            'room_id' => $roomId === '-' ? null : $roomId,
            'starts_at' => $startsAt,
            'duration_minutes' => 60,
            'speaker_ids' => $speakerId === '-' ? [] : [$speakerId],
        ]);
    });

    fwrite(STDOUT, 'ok');
} catch (ValidationException) {
    fwrite(STDOUT, 'conflict');
}
