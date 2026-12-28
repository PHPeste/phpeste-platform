<?php

declare(strict_types=1);

use Laravel\Sanctum\Sanctum;
use PHPeste\Audit\Models\AuditLog;
use PHPeste\Cfp\Contracts\ProgramProposals;
use PHPeste\Community\Enums\EditionRole;
use PHPeste\Community\Models\Edition;
use PHPeste\Community\Models\EditionMember;
use PHPeste\Identity\Models\User;
use PHPeste\Program\Cloning\ProgramCloner;
use PHPeste\Program\Contracts\PublishedProgram;
use PHPeste\Program\Models\Room;
use PHPeste\Program\Models\Session;

beforeEach(function (): void {
    $this->travelTo('2027-06-10 09:00:00');
    $this->edition = Edition::factory()->create(['name' => 'PHPeste 2027', 'starts_on' => '2027-10-08', 'ends_on' => '2027-10-09', 'timezone' => 'America/Fortaleza']);
    $this->organizer = User::factory()->create(['name' => 'Rita Organiza']);
    $this->volunteer = User::factory()->create(['name' => 'Vini Voluntário']);
    $this->ana = User::factory()->create(['name' => 'Ana Palestrante']);
    $this->beto = User::factory()->create(['name' => 'Beto Palestrante']);
    EditionMember::factory()->for($this->edition)->create(['user_id' => $this->organizer->id, 'role' => EditionRole::Organizer]);
    EditionMember::factory()->for($this->edition)->create(['user_id' => $this->volunteer->id, 'role' => EditionRole::Volunteer]);
    $this->api = "/api/v1/editions/{$this->edition->id}/program";

    // O CFP é um contrato: aqui ele devolve o que o teste manda.
    $this->cfp = new class implements ProgramProposals
    {
        /** @var list<array<string, mixed>> */
        public array $proposals = [];

        /** @var list<string> */
        public array $confirmed = [];

        public function tracks(string $editionId): array
        {
            return [['id' => '11111111-1111-4111-8111-111111111111', 'name' => 'Backend']];
        }

        public function confirmed(string $editionId): array
        {
            return $this->proposals;
        }

        public function confirmedSpeakerIds(string $editionId): array
        {
            return $this->confirmed;
        }
    };
    $this->app->instance(ProgramProposals::class, $this->cfp);

    Sanctum::actingAs($this->organizer);
});

function newRoom(object $test, string $name = 'Sala A', array $extra = []): array
{
    return $test->postJson("{$test->api}/rooms", ['name' => $name, ...$extra])->assertCreated()->json('data');
}

function newSession(object $test, array $attributes = []): array
{
    return $test->postJson("{$test->api}/sessions", ['title' => 'Laravel sem medo', 'type' => 'talk', ...$attributes])->assertCreated()->json('data');
}

function programBoard(object $test): array
{
    return $test->getJson($test->api)->assertOk()->json('data');
}

it('cria e edita salas, na ordem em que nasceram', function (): void {
    $a = newRoom($this, 'Sala A', ['capacity' => 200]);
    $b = newRoom($this, 'Sala B');

    expect($a)->toMatchArray(['name' => 'Sala A', 'capacity' => 200, 'position' => 0])
        ->and($b)->toMatchArray(['name' => 'Sala B', 'capacity' => null, 'position' => 1]);

    $this->patchJson("{$this->api}/rooms/{$b['id']}", ['name' => 'Auditório', 'capacity' => 350])->assertOk()->assertJsonPath('data.name', 'Auditório');

    expect(array_column(programBoard($this)['rooms'], 'name'))->toBe(['Sala A', 'Auditório']);
});

it('não apaga sala que tem sessão e reordena as posições ao apagar', function (): void {
    $a = newRoom($this, 'Sala A');
    $b = newRoom($this, 'Sala B');
    $c = newRoom($this, 'Sala C');
    newSession($this, ['room_id' => $b['id']]);

    $this->deleteJson("{$this->api}/rooms/{$b['id']}")->assertUnprocessable()->assertJsonValidationErrors(['room']);
    $this->deleteJson("{$this->api}/rooms/{$a['id']}")->assertNoContent();

    $rooms = programBoard($this)['rooms'];

    expect(array_column($rooms, 'name'))->toBe(['Sala B', 'Sala C'])
        ->and(array_column($rooms, 'position'))->toBe([0, 1])
        ->and($c['id'])->toBe($rooms[1]['id']);
});

it('sessão nasce na fila de pendentes e ganha horário no fuso da edição', function (): void {
    $a = newRoom($this);
    $created = newSession($this, ['room_id' => $a['id'], 'duration_minutes' => 45]);

    expect($created)->toMatchArray(['scheduled' => false, 'starts_at' => null, 'duration_minutes' => 45, 'type' => 'talk']);

    $board = programBoard($this);
    expect($board['pending'])->toHaveCount(1)->and($board['sessions'])->toBe([]);

    $placed = $this->postJson("{$this->api}/sessions/{$created['id']}/schedule", ['room_id' => $a['id'], 'starts_at' => '2027-10-08T09:00'])->assertOk()->json('data');

    expect($placed)->toMatchArray(['scheduled' => true, 'day' => '2027-10-08', 'starts_at' => '2027-10-08T09:00:00-03:00', 'ends_at' => '2027-10-08T09:45:00-03:00']);
    // No banco fica em UTC.
    expect(Session::query()->forEdition($this->edition->id)->first()->starts_at->toDateTimeString())->toBe('2027-10-08 12:00:00');

    $board = programBoard($this);
    expect($board['sessions'])->toHaveCount(1)->and($board['pending'])->toBe([])->and($board['totals'])->toMatchArray(['sessions' => 1, 'scheduled' => 1, 'pending' => 0]);

    $this->postJson("{$this->api}/sessions/{$created['id']}/schedule", ['starts_at' => null])->assertOk()->assertJsonPath('data.scheduled', false);
    expect(programBoard($this)['pending'])->toHaveCount(1);
});

it('nunca grava conflito de sala e aponta a sessão que atrapalha', function (): void {
    $a = newRoom($this, 'Sala A');
    $b = newRoom($this, 'Sala B');
    $first = newSession($this, ['title' => 'Abertura', 'room_id' => $a['id'], 'starts_at' => '2027-10-08T09:00', 'duration_minutes' => 60]);

    $response = $this->postJson("{$this->api}/sessions", ['title' => 'Atravessada', 'type' => 'talk', 'room_id' => $a['id'], 'starts_at' => '2027-10-08T09:30', 'duration_minutes' => 30])
        ->assertUnprocessable();

    $response->assertJsonPath('conflicts.0.kind', 'room')
        ->assertJsonPath('conflicts.0.session_id', $first['id'])
        ->assertJsonPath('conflicts.0.title', 'Abertura')
        ->assertJsonPath('conflicts.0.room', 'Sala A');
    expect($response->json('message'))->toContain('Abertura')->toContain('Sala A')->toContain('09:00')->toContain('10:00');
    expect(Session::query()->forEdition($this->edition->id)->count())->toBe(1);

    // Outra sala no mesmo horário e a mesma sala encostando (10:00) são livres.
    newSession($this, ['title' => 'Paralela', 'room_id' => $b['id'], 'starts_at' => '2027-10-08T09:30']);
    newSession($this, ['title' => 'Em seguida', 'room_id' => $a['id'], 'starts_at' => '2027-10-08T10:00']);
    expect(Session::query()->forEdition($this->edition->id)->count())->toBe(3);
});

it('editar ou arrastar para um conflito também é recusado, e a sessão não muda', function (): void {
    $a = newRoom($this, 'Sala A');
    newSession($this, ['title' => 'Primeira', 'room_id' => $a['id'], 'starts_at' => '2027-10-08T09:00', 'duration_minutes' => 30]);
    $second = newSession($this, ['title' => 'Segunda', 'room_id' => $a['id'], 'starts_at' => '2027-10-08T10:00', 'duration_minutes' => 30]);

    $this->postJson("{$this->api}/sessions/{$second['id']}/schedule", ['room_id' => $a['id'], 'starts_at' => '2027-10-08T09:15'])->assertUnprocessable()->assertJsonPath('conflicts.0.title', 'Primeira');
    $this->patchJson("{$this->api}/sessions/{$second['id']}", ['duration_minutes' => 30, 'starts_at' => '2027-10-08T09:29'])->assertUnprocessable();

    expect(Session::query()->forEdition($this->edition->id)->findOrFail($second['id'])->starts_at->toDateTimeString())->toBe('2027-10-08 13:00:00');

    // Uma sessão não conflita com ela mesma ao ser editada.
    $this->patchJson("{$this->api}/sessions/{$second['id']}", ['title' => 'Segunda (nova)'])->assertOk()->assertJsonPath('data.title', 'Segunda (nova)');
});

it('palestrante em duas salas ao mesmo tempo é conflito', function (): void {
    $a = newRoom($this, 'Sala A');
    $b = newRoom($this, 'Sala B');
    newSession($this, ['title' => 'Palestra da Ana', 'room_id' => $a['id'], 'starts_at' => '2027-10-08T14:00', 'speaker_ids' => [$this->ana->id]]);

    $response = $this->postJson("{$this->api}/sessions", ['title' => 'Oficina', 'type' => 'workshop', 'room_id' => $b['id'], 'starts_at' => '2027-10-08T14:15', 'speaker_ids' => [$this->ana->id, $this->beto->id]])
        ->assertUnprocessable();

    $response->assertJsonPath('conflicts.0.kind', 'speaker')->assertJsonPath('conflicts.0.speaker_id', $this->ana->id);
    expect($response->json('message'))->toContain('Ana Palestrante')->toContain('Palestra da Ana');

    newSession($this, ['title' => 'Só o Beto', 'room_id' => $b['id'], 'starts_at' => '2027-10-08T14:15', 'speaker_ids' => [$this->beto->id]]);
});

it('recusa horário fora dos dias da edição, palestrante inexistente e sala de outra edição', function (): void {
    $a = newRoom($this);
    $other = Edition::factory()->create();
    $foreign = Room::create(['edition_id' => $other->id, 'name' => 'Sala de fora', 'position' => 0]);

    $this->postJson("{$this->api}/sessions", ['title' => 'Tarde demais', 'type' => 'talk', 'room_id' => $a['id'], 'starts_at' => '2027-10-10T09:00'])->assertUnprocessable()->assertJsonValidationErrors(['starts_at']);
    $this->postJson("{$this->api}/sessions", ['title' => 'Dormindo', 'type' => 'talk', 'room_id' => $a['id'], 'starts_at' => '2027-10-09T23:45', 'duration_minutes' => 30])->assertUnprocessable()->assertJsonValidationErrors(['starts_at']);
    $this->postJson("{$this->api}/sessions", ['title' => 'Quem?', 'type' => 'talk', 'speaker_ids' => [(string) Str::uuid()]])->assertUnprocessable()->assertJsonValidationErrors(['speaker_ids']);
    $this->postJson("{$this->api}/sessions", ['title' => 'Sala errada', 'type' => 'talk', 'room_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors(['room_id']);
    $this->postJson("{$this->api}/sessions", ['title' => 'Horário torto', 'type' => 'talk', 'starts_at' => '08/10/2027 09:00'])->assertUnprocessable()->assertJsonValidationErrors(['starts_at']);
    expect(Session::query()->forEdition($this->edition->id)->count())->toBe(0);
});

it('pausa vale para o evento todo: sem sala, sem palestrante', function (): void {
    $a = newRoom($this);
    $break = newSession($this, ['title' => 'Café', 'type' => 'break', 'starts_at' => '2027-10-08T10:30']);

    expect($break)->toMatchArray(['type' => 'break', 'duration_minutes' => 15, 'room_id' => null, 'warnings' => []]);
    // A pausa sem sala não ocupa a Sala A.
    newSession($this, ['title' => 'Durante o café', 'room_id' => $a['id'], 'starts_at' => '2027-10-08T10:30']);
    $this->postJson("{$this->api}/sessions", ['title' => 'Café com Ana', 'type' => 'break', 'speaker_ids' => [$this->ana->id]])->assertUnprocessable()->assertJsonValidationErrors(['speaker_ids']);
});

it('cria a sessão a partir de uma proposta confirmada, uma só vez', function (): void {
    $proposalId = '22222222-2222-4222-8222-222222222222';
    $this->cfp->proposals = [['id' => $proposalId, 'title' => 'PHP no Sertão', 'summary' => 'Como levar PHP longe.', 'format' => 'workshop', 'minutes' => 120, 'track_id' => '11111111-1111-4111-8111-111111111111', 'speaker_ids' => [$this->ana->id]]];
    $this->cfp->confirmed = [$this->ana->id];

    expect(programBoard($this)['candidates'])->toHaveCount(1)->and(programBoard($this)['candidates'][0]['type'])->toBe('workshop');

    $created = $this->postJson("{$this->api}/sessions", ['proposal_id' => $proposalId])->assertCreated()->json('data');

    expect($created)->toMatchArray(['title' => 'PHP no Sertão', 'type' => 'workshop', 'duration_minutes' => 120, 'proposal_id' => $proposalId, 'track' => 'Backend'])
        ->and($created['speakers'])->toBe([['id' => $this->ana->id, 'name' => 'Ana Palestrante', 'confirmed' => true]]);
    expect(programBoard($this)['candidates'])->toBe([]);

    $this->postJson("{$this->api}/sessions", ['proposal_id' => $proposalId])->assertUnprocessable()->assertJsonValidationErrors(['proposal_id']);
    $this->postJson("{$this->api}/sessions", ['proposal_id' => '33333333-3333-4333-8333-333333333333'])->assertUnprocessable()->assertJsonValidationErrors(['proposal_id']);
});

it('só quem tem program.manage mexe na grade; a equipe toda enxerga', function (): void {
    $a = newRoom($this);
    $created = newSession($this);

    Sanctum::actingAs($this->volunteer);

    $this->getJson($this->api)->assertOk()->assertJsonPath('data.can_manage', false);
    $this->postJson("{$this->api}/rooms", ['name' => 'Sala Z'])->assertForbidden();
    $this->postJson("{$this->api}/sessions", ['title' => 'X', 'type' => 'talk'])->assertForbidden();
    $this->postJson("{$this->api}/sessions/{$created['id']}/schedule", ['room_id' => $a['id'], 'starts_at' => '2027-10-08T09:00'])->assertForbidden();
    $this->postJson("{$this->api}/publish")->assertForbidden();
    $this->patchJson("{$this->api}/settings", ['require_confirmed_speakers' => false])->assertForbidden();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson($this->api)->assertForbidden();
});

it('grade em rascunho não aparece para o público até ser publicada', function (): void {
    $a = newRoom($this);
    newSession($this, ['room_id' => $a['id'], 'starts_at' => '2027-10-08T09:00']);

    expect(resolve(PublishedProgram::class)->current($this->edition->id))->toBeNull()
        ->and(programBoard($this)['publication'])->toMatchArray(['version' => 0, 'published_at' => null, 'has_unpublished_changes' => true]);

    $this->postJson("{$this->api}/publish")->assertOk()->assertJsonPath('data.version', 1)->assertJsonPath('data.has_unpublished_changes', false);

    $public = resolve(PublishedProgram::class)->current($this->edition->id);

    expect($public['version'])->toBe(1)
        ->and($public['timezone'])->toBe('America/Fortaleza')
        ->and($public['sessions'])->toHaveCount(1)
        ->and($public['sessions'][0])->toMatchArray(['title' => 'Laravel sem medo', 'starts_at' => '2027-10-08T09:00:00-03:00'])
        ->and($public['rooms'][0]['name'])->toBe('Sala A');
});

it('editar depois de publicar não muda o que o público vê até publicar de novo', function (): void {
    $a = newRoom($this);
    $s = newSession($this, ['room_id' => $a['id'], 'starts_at' => '2027-10-08T09:00']);
    $this->postJson("{$this->api}/publish")->assertOk();

    $this->travel(10)->minutes();
    $this->patchJson("{$this->api}/sessions/{$s['id']}", ['title' => 'Título novo'])->assertOk();
    newSession($this, ['title' => 'Segunda', 'room_id' => $a['id'], 'starts_at' => '2027-10-08T11:00']);

    expect(programBoard($this)['publication']['has_unpublished_changes'])->toBeTrue();
    $public = resolve(PublishedProgram::class)->current($this->edition->id);
    expect($public['sessions'])->toHaveCount(1)->and($public['sessions'][0]['title'])->toBe('Laravel sem medo');

    $this->travel(10)->minutes();
    $this->postJson("{$this->api}/publish")->assertOk()->assertJsonPath('data.version', 2);

    $public = resolve(PublishedProgram::class)->current($this->edition->id);
    expect($public['version'])->toBe(2)->and(array_column($public['sessions'], 'title'))->toBe(['Título novo', 'Segunda']);

    $versions = $this->getJson("{$this->api}/versions")->assertOk()->json('data');
    expect(array_column($versions, 'version'))->toBe([2, 1])->and($versions[0]['sessions'])->toBe(2)->and($versions[0]['published_by']['name'])->toBe('Rita Organiza');
    expect(AuditLog::query()->where('action', 'program.published')->count())->toBe(2);
});

it('publica só o que tem horário e pede sala para o que tem horário', function (): void {
    $a = newRoom($this);
    newSession($this, ['title' => 'Pendente']);

    $this->postJson("{$this->api}/publish")->assertUnprocessable()->assertJsonValidationErrors(['publish']);

    newSession($this, ['title' => 'Sem sala', 'starts_at' => '2027-10-08T09:00']);
    $this->postJson("{$this->api}/publish")->assertUnprocessable()->assertJsonPath('errors.publish.0', '«Sem sala» tem horário mas ainda não tem sala.');

    $noRoom = Session::query()->forEdition($this->edition->id)->where('title', 'Sem sala')->firstOrFail();
    $this->postJson("{$this->api}/sessions/{$noRoom->id}/schedule", ['room_id' => $a['id'], 'starts_at' => '2027-10-08T09:00'])->assertOk();
    $this->postJson("{$this->api}/publish")->assertOk();

    expect(array_column(resolve(PublishedProgram::class)->current($this->edition->id)['sessions'], 'title'))->toBe(['Sem sala']);
});

it('palestrante que não confirmou não é publicado, a não ser que a opção seja desligada', function (): void {
    $a = newRoom($this);
    newSession($this, ['title' => 'Palestra da Ana', 'room_id' => $a['id'], 'starts_at' => '2027-10-08T09:00', 'speaker_ids' => [$this->ana->id]]);

    expect(programBoard($this)['sessions'][0]['warnings'])->toBe(['speaker_unconfirmed']);

    $this->postJson("{$this->api}/publish")->assertUnprocessable()->assertJsonPath('errors.publish.0', '«Palestra da Ana»: Ana Palestrante ainda não confirmou participação.');
    expect(resolve(PublishedProgram::class)->current($this->edition->id))->toBeNull();

    $this->cfp->confirmed = [$this->ana->id];
    $this->postJson("{$this->api}/publish")->assertOk();

    // Quem é da equipe (mediação, por exemplo) conta como confirmado.
    newSession($this, ['title' => 'Mediação', 'room_id' => $a['id'], 'starts_at' => '2027-10-08T10:00', 'speaker_ids' => [$this->volunteer->id]]);
    $this->postJson("{$this->api}/publish")->assertOk()->assertJsonPath('data.version', 2);

    $this->cfp->confirmed = [];
    $this->postJson("{$this->api}/publish")->assertUnprocessable();
    $this->patchJson("{$this->api}/settings", ['require_confirmed_speakers' => false])->assertOk()->assertJsonPath('data.require_confirmed_speakers', false);
    $this->postJson("{$this->api}/publish")->assertOk()->assertJsonPath('data.version', 3);
});

it('as salas vão para a próxima edição, as sessões não', function (): void {
    $a = newRoom($this, 'Sala A', ['capacity' => 120]);
    newRoom($this, 'Sala B');
    newSession($this, ['room_id' => $a['id'], 'starts_at' => '2027-10-08T09:00']);
    $next = Edition::factory()->create();

    resolve(ProgramCloner::class)->clone($this->edition->id, $next->id);

    $rooms = Room::query()->forEdition($next->id)->orderBy('position')->get();
    expect($rooms->pluck('name')->all())->toBe(['Sala A', 'Sala B'])->and($rooms[0]->capacity)->toBe(120)
        ->and(Session::query()->forEdition($next->id)->count())->toBe(0);
});
