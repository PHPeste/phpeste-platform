<?php

declare(strict_types=1);

namespace PHPeste\Program\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use PHPeste\Community\Enums\EditionPermission;
use PHPeste\Community\Tenancy\CurrentEdition;
use PHPeste\Identity\Contracts\UserAccounts;
use PHPeste\Program\Actions\DeleteRoom;
use PHPeste\Program\Actions\DeleteSession;
use PHPeste\Program\Actions\PublishProgram;
use PHPeste\Program\Actions\SaveRoom;
use PHPeste\Program\Actions\SaveSession;
use PHPeste\Program\Actions\UpdateProgramSettings;
use PHPeste\Program\Http\Requests\SaveProgramSettingsRequest;
use PHPeste\Program\Http\Requests\SaveRoomRequest;
use PHPeste\Program\Http\Requests\SaveSessionRequest;
use PHPeste\Program\Http\Requests\ScheduleSessionRequest;
use PHPeste\Program\Models\ProgramSettings;
use PHPeste\Program\Models\ProgramVersion;
use PHPeste\Program\Models\Room;
use PHPeste\Program\Models\Session;
use PHPeste\Program\Schedule\ProgramPresenter;

/**
 * Grade do evento (rascunho). Toda a equipe da edição vê o quadro;
 * quem tem `program.manage` mexe nas salas, nas sessões e publica. Nada
 * daqui é público: o que o público vê é a versão publicada.
 */
class ProgramController
{
    public function board(CurrentEdition $edition, ProgramPresenter $presenter): JsonResponse
    {
        $editionId = (string) $edition->id();
        $settings = $this->settings($editionId);

        return response()->json(['data' => [...$presenter->board($editionId, $settings), 'can_manage' => Gate::allows(EditionPermission::ManageProgram->value)]]);
    }

    public function storeRoom(SaveRoomRequest $request, CurrentEdition $edition, SaveRoom $save, ProgramPresenter $presenter): JsonResponse
    {
        Gate::authorize(EditionPermission::ManageProgram->value);

        return response()->json(['data' => $presenter->room($save->handle((string) $edition->id(), null, $request->room()))], 201);
    }

    public function updateRoom(SaveRoomRequest $request, CurrentEdition $edition, SaveRoom $save, ProgramPresenter $presenter): JsonResponse
    {
        Gate::authorize(EditionPermission::ManageProgram->value);

        /** @var Room $room */
        $room = $this->find($request, 'room', Room::class);

        return response()->json(['data' => $presenter->room($save->handle((string) $edition->id(), $room, $request->room()))]);
    }

    public function destroyRoom(Request $request, DeleteRoom $delete): Response
    {
        Gate::authorize(EditionPermission::ManageProgram->value);

        /** @var Room $room */
        $room = $this->find($request, 'room', Room::class);
        $delete->handle($room);

        return response()->noContent();
    }

    public function storeSession(SaveSessionRequest $request, CurrentEdition $edition, SaveSession $save, ProgramPresenter $presenter): JsonResponse
    {
        Gate::authorize(EditionPermission::ManageProgram->value);

        $editionId = (string) $edition->id();
        $session = $save->handle($editionId, null, $request->attributesForSession());

        return response()->json(['data' => $presenter->sessions($editionId, $this->settings($editionId), [$session])[0]], 201);
    }

    public function updateSession(SaveSessionRequest $request, CurrentEdition $edition, SaveSession $save, ProgramPresenter $presenter): JsonResponse
    {
        Gate::authorize(EditionPermission::ManageProgram->value);

        /** @var Session $current */
        $current = $this->find($request, 'session', Session::class);
        $editionId = (string) $edition->id();
        $session = $save->handle($editionId, $current, $request->attributesForSession());

        return response()->json(['data' => $presenter->sessions($editionId, $this->settings($editionId), [$session])[0]]);
    }

    /**
     * Arrastar na grade: muda sala e horário (ou devolve para a fila).
     */
    public function scheduleSession(ScheduleSessionRequest $request, CurrentEdition $edition, SaveSession $save, ProgramPresenter $presenter): JsonResponse
    {
        Gate::authorize(EditionPermission::ManageProgram->value);

        /** @var Session $current */
        $current = $this->find($request, 'session', Session::class);
        $editionId = (string) $edition->id();
        $session = $save->handle($editionId, $current, $request->placement());

        return response()->json(['data' => $presenter->sessions($editionId, $this->settings($editionId), [$session])[0]]);
    }

    public function destroySession(Request $request, DeleteSession $delete): Response
    {
        Gate::authorize(EditionPermission::ManageProgram->value);

        /** @var Session $session */
        $session = $this->find($request, 'session', Session::class);
        $delete->handle($session);

        return response()->noContent();
    }

    public function updateSettings(SaveProgramSettingsRequest $request, CurrentEdition $edition, UpdateProgramSettings $update): JsonResponse
    {
        Gate::authorize(EditionPermission::ManageProgram->value);

        $settings = $update->handle((string) $edition->id(), $request->boolean('require_confirmed_speakers'));

        return response()->json(['data' => ['require_confirmed_speakers' => $settings->require_confirmed_speakers]]);
    }

    public function publish(Request $request, CurrentEdition $edition, PublishProgram $publish, ProgramPresenter $presenter): JsonResponse
    {
        Gate::authorize(EditionPermission::ManageProgram->value);

        $editionId = (string) $edition->id();
        $publish->handle($editionId, $this->actor($request));

        return response()->json(['data' => $presenter->publication($this->settings($editionId))]);
    }

    public function versions(CurrentEdition $edition, UserAccounts $users): JsonResponse
    {
        $versions = ProgramVersion::query()->orderByDesc('version')->get(['id', 'version', 'published_by', 'published_at', 'snapshot']);
        $names = $users->profiles(array_values(array_unique(array_filter($versions->map(fn (ProgramVersion $version): ?string => $version->published_by)->all()))));

        return response()->json(['data' => $versions->map(fn (ProgramVersion $version): array => [
            'version' => $version->version,
            'published_at' => $version->published_at->toIso8601String(),
            'published_by' => $version->published_by === null ? null : ['id' => $version->published_by, 'name' => $names[$version->published_by]['name'] ?? null],
            'sessions' => count($version->snapshot['sessions'] ?? []),
        ])->values()->all()]);
    }

    private function settings(string $editionId): ProgramSettings
    {
        return ProgramSettings::query()->find($editionId) ?? new ProgramSettings(['edition_id' => $editionId, 'require_confirmed_speakers' => true, 'published_version' => 0]);
    }

    private function actor(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @return TModel
     */
    private function find(Request $request, string $parameter, string $model): Model
    {
        $id = $request->route($parameter);
        abort_unless(is_string($id), 404);

        return $model::query()->whereKey($id)->firstOrFail();
    }
}
