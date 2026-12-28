<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use PHPeste\Program\Http\Controllers\ProgramController;
use PHPeste\Program\Http\Controllers\PublicProgramController;

Route::apiV1Edition('program')->group(function (): void {
    Route::get('/', [ProgramController::class, 'board'])->name('program.board');
    Route::patch('/settings', [ProgramController::class, 'updateSettings'])->name('program.settings');
    Route::post('/publish', [ProgramController::class, 'publish'])->name('program.publish');
    Route::get('/versions', [ProgramController::class, 'versions'])->name('program.versions');

    Route::post('/rooms', [ProgramController::class, 'storeRoom'])->name('program.rooms.store');
    Route::patch('/rooms/{room}', [ProgramController::class, 'updateRoom'])->whereUuid('room')->name('program.rooms.update');
    Route::delete('/rooms/{room}', [ProgramController::class, 'destroyRoom'])->whereUuid('room')->name('program.rooms.destroy');

    Route::post('/sessions', [ProgramController::class, 'storeSession'])->name('program.sessions.store');
    Route::patch('/sessions/{session}', [ProgramController::class, 'updateSession'])->whereUuid('session')->name('program.sessions.update');
    Route::post('/sessions/{session}/schedule', [ProgramController::class, 'scheduleSession'])->whereUuid('session')->name('program.sessions.schedule');
    Route::delete('/sessions/{session}', [ProgramController::class, 'destroySession'])->whereUuid('session')->name('program.sessions.destroy');
});

Route::apiV1('public', ['throttle:120,1'])->group(function (): void {
    Route::get('/editions/{edition}/program', [PublicProgramController::class, 'program'])->whereUuid('edition')->name('program.public.program');
    Route::get('/editions/{edition}/program/sessions/{session}', [PublicProgramController::class, 'session'])->whereUuid(['edition', 'session'])->name('program.public.session');
    Route::get('/editions/{edition}/speakers', [PublicProgramController::class, 'speakers'])->whereUuid('edition')->name('program.public.speakers');
    Route::get('/editions/{edition}/speakers/{speaker}', [PublicProgramController::class, 'speaker'])->whereUuid(['edition', 'speaker'])->name('program.public.speaker');
});
