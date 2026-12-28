<?php

declare(strict_types=1);

use Laravel\Sanctum\Sanctum;
use PHPeste\Cfp\Contracts\ProgramProposals;
use PHPeste\Community\Enums\EditionRole;
use PHPeste\Community\Enums\EditionStatus;
use PHPeste\Community\Models\Community;
use PHPeste\Community\Models\Edition;
use PHPeste\Community\Models\EditionMember;
use PHPeste\Identity\Models\SpeakerProfile;
use PHPeste\Identity\Models\User;

beforeEach(function (): void {
    $this->travelTo('2027-06-10 09:00:00');
    $this->community = Community::factory()->create();
    $this->edition = Edition::factory()->for($this->community)->status(EditionStatus::SalesOpen)->create(['name' => 'PHPeste 2027', 'starts_on' => '2027-10-08', 'ends_on' => '2027-10-09', 'timezone' => 'America/Fortaleza']);
    $this->organizer = User::factory()->create(['name' => 'Rita Organiza']);
    $this->ana = User::factory()->create(['name' => 'Ana Conta', 'email' => 'ana.privada@exemplo.test']);
    $this->beto = User::factory()->create(['name' => 'Beto Conta', 'email' => 'beto.privado@exemplo.test']);
    EditionMember::factory()->for($this->edition)->create(['user_id' => $this->organizer->id, 'role' => EditionRole::Organizer]);
    SpeakerProfile::create(['user_id' => $this->ana->id, 'display_name' => 'Ana Martins', 'job_title' => 'Engenheira', 'company' => 'Sertão Labs', 'bio' => 'Escreve PHP há 15 anos.', 'city' => 'João Pessoa', 'state' => 'PB', 'links' => ['github' => 'https://github.com/ana']]);
    SpeakerProfile::create(['user_id' => $this->beto->id, 'display_name' => 'Beto Lima', 'state' => 'CE', 'links' => []]);
    $this->admin = "/api/v1/editions/{$this->edition->id}/program";
    $this->public = "/api/v1/public/editions/{$this->edition->id}";

    $this->app->instance(ProgramProposals::class, new class implements ProgramProposals
    {
        public function tracks(string $editionId): array
        {
            return [['id' => '11111111-1111-4111-8111-111111111111', 'name' => 'Backend']];
        }

        public function confirmed(string $editionId): array
        {
            return [];
        }

        public function confirmedSpeakerIds(string $editionId): array
        {
            return [];
        }
    });
    Sanctum::actingAs($this->organizer);
    $this->patchJson("{$this->admin}/settings", ['require_confirmed_speakers' => false])->assertOk();
});

function publishedProgram(object $test, string $title = 'Laravel sem medo'): array
{
    $room = $test->postJson("{$test->admin}/rooms", ['name' => 'Sala A'])->assertCreated()->json('data');
    $session = $test->postJson("{$test->admin}/sessions", ['title' => $title, 'type' => 'talk', 'room_id' => $room['id'], 'starts_at' => '2027-10-08T09:00', 'speaker_ids' => [$test->ana->id]])->assertCreated()->json('data');
    $test->postJson("{$test->admin}/publish")->assertOk();

    return $session;
}

it('responde 404 até a grade ser publicada, e para edição em rascunho', function (): void {
    $this->getJson("{$this->public}/program")->assertNotFound();

    publishedProgram($this);
    $this->getJson("{$this->public}/program")->assertOk();

    $draft = Edition::factory()->for($this->community)->create();
    $this->getJson("/api/v1/public/editions/{$draft->id}/program")->assertNotFound();
});

it('entrega a grade publicada com tema, fuso, salas e sessões, sem exigir login', function (): void {
    $session = publishedProgram($this);
    $this->app['auth']->forgetGuards();

    $data = $this->getJson("{$this->public}/program")->assertOk()->json('data');

    expect($data['timezone'])->toBe('America/Fortaleza')
        ->and($data['edition'])->toMatchArray(['name' => 'PHPeste 2027'])
        ->and($data['theme'])->toHaveKeys(['colors', 'fonts', 'radius', 'logos'])
        ->and($data['version'])->toBe(1)
        ->and($data['rooms'][0]['name'])->toBe('Sala A')
        ->and($data['tracks'][0]['name'])->toBe('Backend')
        ->and($data['sessions'])->toHaveCount(1)
        ->and($data['sessions'][0])->toMatchArray(['id' => $session['id'], 'title' => 'Laravel sem medo', 'starts_at' => '2027-10-08T09:00:00-03:00'])
        ->and($data['sessions'][0]['share_url'])->toEndWith("/programacao/{$session['id']}")
        ->and($data['sessions'][0]['speakers'][0]['share_url'])->toEndWith("/palestrantes/{$this->ana->id}");
});

it('segunda leitura sem mudança responde 304, e publicar de novo volta a dar 200', function (): void {
    publishedProgram($this);

    $first = $this->getJson("{$this->public}/program")->assertOk();
    $etag = $first->headers->get('ETag');
    expect($etag)->not->toBeEmpty()->and($first->headers->get('Cache-Control'))->toContain('public');

    $this->getJson("{$this->public}/program", ['If-None-Match' => $etag])->assertStatus(304)->assertNoContent(304);

    $this->travel(5)->minutes();
    $this->postJson("{$this->admin}/sessions", ['title' => 'Nova', 'type' => 'talk'])->assertCreated();
    $this->getJson("{$this->public}/program", ['If-None-Match' => $etag])->assertStatus(304);

    $this->postJson("{$this->admin}/publish")->assertOk();
    $again = $this->getJson("{$this->public}/program", ['If-None-Match' => $etag])->assertOk();
    expect($again->headers->get('ETag'))->not->toBe($etag);
});

it('muda o ETag quando o tema publicado da edição muda', function (): void {
    publishedProgram($this);
    $etag = $this->getJson("{$this->public}/program")->assertOk()->headers->get('ETag');

    $this->postJson("/api/v1/editions/{$this->edition->id}/theme/draft/preset", ['preset' => 'brasa'])->assertOk();
    $this->postJson("/api/v1/editions/{$this->edition->id}/theme/publish")->assertOk();

    $this->getJson("{$this->public}/program", ['If-None-Match' => $etag])->assertOk();
});

it('mostra a sessão e o palestrante com perfil público, e nunca e-mail nem dado privado', function (): void {
    $session = publishedProgram($this);

    $detail = $this->getJson("{$this->public}/program/sessions/{$session['id']}")->assertOk()->json('data');
    expect($detail['title'])->toBe('Laravel sem medo')
        ->and($detail['room']['name'])->toBe('Sala A')
        ->and($detail['speakers'][0]['name'])->toBe('Ana Martins');

    $speaker = $this->getJson("{$this->public}/speakers/{$this->ana->id}")->assertOk()->json('data');
    expect($speaker)->toMatchArray(['name' => 'Ana Martins', 'job_title' => 'Engenheira', 'company' => 'Sertão Labs', 'bio' => 'Escreve PHP há 15 anos.', 'city' => 'João Pessoa', 'state' => 'PB'])
        ->and($speaker['links'])->toBe(['github' => 'https://github.com/ana'])
        ->and($speaker['sessions'])->toHaveCount(1);

    $everything = json_encode([$detail, $speaker, $this->getJson("{$this->public}/speakers")->json(), $this->getJson("{$this->public}/program")->json()]);
    expect($everything)->not->toContain('ana.privada@exemplo.test')
        ->and($everything)->not->toContain('accessibility')
        ->and($everything)->not->toContain('dietary')
        ->and($everything)->not->toContain('"email"');
});

it('devolve 404 para sessão ou palestrante que não está na grade publicada', function (): void {
    publishedProgram($this);

    $this->getJson("{$this->public}/program/sessions/".fake()->uuid())->assertNotFound();
    $this->getJson("{$this->public}/speakers/{$this->beto->id}")->assertNotFound();
    $this->getJson("{$this->public}/speakers/not-a-uuid")->assertNotFound();
});

it('lista só quem palestra na grade publicada, em ordem alfabética', function (): void {
    publishedProgram($this);
    $room = $this->getJson("{$this->admin}")->json('data.rooms.0');
    $this->postJson("{$this->admin}/sessions", ['title' => 'Rascunho do Beto', 'type' => 'talk', 'room_id' => $room['id'], 'starts_at' => '2027-10-08T11:00', 'speaker_ids' => [$this->beto->id]])->assertCreated();

    $speakers = $this->getJson("{$this->public}/speakers")->assertOk()->json('data.speakers');
    expect(array_column($speakers, 'name'))->toBe(['Ana Martins']);

    $this->postJson("{$this->admin}/publish")->assertOk();
    $speakers = $this->getJson("{$this->public}/speakers")->json('data.speakers');
    expect(array_column($speakers, 'name'))->toBe(['Ana Martins', 'Beto Lima']);
});

it('conta as edições anteriores da comunidade em que a pessoa palestrou', function (): void {
    $older = Edition::factory()->for($this->community)->status(EditionStatus::Closed)->create(['name' => 'PHPeste 2024', 'starts_on' => '2024-10-04', 'ends_on' => '2024-10-05', 'timezone' => 'America/Fortaleza']);
    $other = Edition::factory()->status(EditionStatus::Closed)->create(['name' => 'Outra comunidade 2025', 'starts_on' => '2025-10-04', 'ends_on' => '2025-10-05']);
    EditionMember::factory()->for($older)->create(['user_id' => $this->organizer->id, 'role' => EditionRole::Organizer]);
    EditionMember::factory()->for($other)->create(['user_id' => $this->organizer->id, 'role' => EditionRole::Organizer]);

    foreach ([$older, $other] as $edition) {
        $base = "/api/v1/editions/{$edition->id}/program";
        $room = $this->postJson("{$base}/rooms", ['name' => 'Sala'])->assertCreated()->json('data');
        $this->patchJson("{$base}/settings", ['require_confirmed_speakers' => false])->assertOk();
        $this->travelTo('2027-06-10 09:00:00');
        $this->postJson("{$base}/sessions", ['title' => 'Antiga', 'type' => 'talk', 'room_id' => $room['id'], 'starts_at' => $edition->starts_on->toDateString().'T09:00', 'speaker_ids' => [$this->ana->id]])->assertCreated();
        $this->postJson("{$base}/publish")->assertOk();
    }

    publishedProgram($this);

    $speaker = $this->getJson("{$this->public}/speakers/{$this->ana->id}")->assertOk()->json('data');
    expect($speaker['previous_editions'])->toHaveCount(1)
        ->and($speaker['previous_editions'][0])->toMatchArray(['id' => $older->id, 'name' => 'PHPeste 2024', 'year' => 2_024])
        ->and($speaker['previous_editions_label'])->toBe('Palestrou em 2024');
});

it('publicar a edição nova atualiza o "palestrou em" das edições seguintes', function (): void {
    $next = Edition::factory()->for($this->community)->status(EditionStatus::SalesOpen)->create(['name' => 'PHPeste 2028', 'starts_on' => '2028-10-06', 'ends_on' => '2028-10-07', 'timezone' => 'America/Fortaleza']);
    EditionMember::factory()->for($next)->create(['user_id' => $this->organizer->id, 'role' => EditionRole::Organizer]);
    $nextAdmin = "/api/v1/editions/{$next->id}/program";
    $room = $this->postJson("{$nextAdmin}/rooms", ['name' => 'Sala'])->assertCreated()->json('data');
    $this->patchJson("{$nextAdmin}/settings", ['require_confirmed_speakers' => false])->assertOk();
    $this->postJson("{$nextAdmin}/sessions", ['title' => '2028', 'type' => 'talk', 'room_id' => $room['id'], 'starts_at' => '2028-10-06T09:00', 'speaker_ids' => [$this->ana->id]])->assertCreated();
    $this->postJson("{$nextAdmin}/publish")->assertOk();

    $before = $this->getJson("/api/v1/public/editions/{$next->id}/speakers/{$this->ana->id}")->assertOk()->json('data');
    expect($before['previous_editions'])->toBe([]);

    publishedProgram($this);

    $after = $this->getJson("/api/v1/public/editions/{$next->id}/speakers/{$this->ana->id}")->assertOk()->json('data');
    expect($after['previous_editions_label'])->toBe('Palestrou em 2027');
});
