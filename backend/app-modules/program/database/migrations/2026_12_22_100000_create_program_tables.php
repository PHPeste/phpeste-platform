<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Uma linha por edição: guarda as opções da grade e serve de trava
        // (lockForUpdate) para quem mexe no horário, de modo que dois pedidos
        // ao mesmo tempo nunca gravem um conflito.
        Schema::create('program_settings', function (Blueprint $table): void {
            $table->foreignUuid('edition_id')->primary()->constrained('editions')->cascadeOnDelete();
            $table->boolean('require_confirmed_speakers')->default(true);
            $table->unsignedInteger('published_version')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('changed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('program_rooms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('edition_id')->constrained('editions')->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedInteger('capacity')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['edition_id', 'position']);
        });

        Schema::create('program_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('edition_id')->constrained('editions')->cascadeOnDelete();
            $table->foreignUuid('room_id')->nullable()->constrained('program_rooms')->restrictOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('type', 16);
            $table->uuid('track_id')->nullable();
            $table->uuid('proposal_id')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->timestamps();

            $table->unique(['edition_id', 'proposal_id']);
            $table->index(['edition_id', 'starts_at']);
            $table->index(['edition_id', 'room_id', 'starts_at']);
        });

        Schema::create('program_session_speakers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('edition_id')->constrained('editions')->cascadeOnDelete();
            $table->foreignUuid('session_id')->constrained('program_sessions')->cascadeOnDelete();
            $table->uuid('user_id');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['session_id', 'user_id']);
            $table->index(['edition_id', 'user_id']);
        });

        // Cada publicação guarda a grade inteira como estava: é o que a API
        // pública lê, então editar o rascunho não muda o que o público vê.
        Schema::create('program_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('edition_id')->constrained('editions')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->uuid('published_by')->nullable();
            $table->timestamp('published_at');
            $table->timestamps();

            $table->unique(['edition_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_versions');
        Schema::dropIfExists('program_session_speakers');
        Schema::dropIfExists('program_sessions');
        Schema::dropIfExists('program_rooms');
        Schema::dropIfExists('program_settings');
    }
};
