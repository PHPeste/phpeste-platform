<?php

declare(strict_types=1);

namespace PHPeste\Program\PublicApi;

use PHPeste\Branding\Contracts\EditionThemes;
use PHPeste\Community\Contracts\EditionDirectory;
use PHPeste\Identity\Contracts\SpeakerProfiles;
use PHPeste\Program\Contracts\PublishedProgram;
use PHPeste\Program\Models\ProgramVersion;

/**
 * O que site e app leem da grade: sempre a última versão publicada, nunca o
 * rascunho, e só dado público (perfil do palestrante, sem e-mail, acessibilidade
 * nem logística). Cada resposta fica em cache até a próxima publicação.
 */
class PublicProgramReader
{
    public function __construct(
        private readonly PublishedProgram $published,
        private readonly EditionDirectory $editions,
        private readonly EditionThemes $themes,
        private readonly SpeakerProfiles $profiles,
        private readonly ShareLinks $links,
        private readonly PublicProgramCache $cache,
    ) {}

    /**
     * Identifica o que está no ar sem montar a resposta: serve de ETag. `null`
     * enquanto nenhuma versão foi publicada.
     */
    public function stamp(string $editionId): ?string
    {
        $version = ProgramVersion::query()->forEdition($editionId)->max('version');

        if ($version === null) {
            return null;
        }

        return sha1(implode('|', [$editionId, (int) $version, $this->cache->epoch($editionId), json_encode($this->themes->published($editionId))]));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function program(string $editionId): ?array
    {
        $current = $this->published->current($editionId);

        if ($current === null) {
            return null;
        }

        return $this->cache->remember($editionId, $current['version'], 'program', fn (): array => [
            'edition' => $this->edition($editionId),
            'version' => $current['version'],
            'published_at' => $current['published_at'],
            'timezone' => $current['timezone'],
            'theme' => $this->themes->published($editionId),
            'rooms' => $current['rooms'],
            'tracks' => $current['tracks'],
            'sessions' => array_map(fn (array $session): array => $this->decorate($editionId, $session), $current['sessions']),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function session(string $editionId, string $sessionId): ?array
    {
        $current = $this->published->current($editionId);

        if ($current === null) {
            return null;
        }

        return $this->cache->remember($editionId, $current['version'], "session:{$sessionId}", function () use ($editionId, $sessionId, $current): ?array {
            foreach ($current['sessions'] as $session) {
                if ($session['id'] === $sessionId) {
                    $rooms = array_column($current['rooms'], null, 'id');

                    return [
                        'edition' => $this->edition($editionId),
                        'timezone' => $current['timezone'],
                        'theme' => $this->themes->published($editionId),
                        'room' => $rooms[$session['room_id']] ?? null,
                        ...$this->decorate($editionId, $session),
                    ];
                }
            }

            return null;
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function speakers(string $editionId): ?array
    {
        $current = $this->published->current($editionId);

        if ($current === null) {
            return null;
        }

        return $this->cache->remember($editionId, $current['version'], 'speakers', function () use ($editionId, $current): array {
            $ids = [];

            foreach ($current['sessions'] as $session) {
                foreach ($session['speakers'] as $speaker) {
                    $ids[$speaker['id']] = true;
                }
            }

            $history = $this->history($editionId);
            $speakers = [];

            foreach (array_keys($ids) as $userId) {
                $speakers[] = $this->speakerPayload($editionId, (string) $userId, $current['sessions'], $history);
            }

            usort($speakers, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

            return [
                'edition' => $this->edition($editionId),
                'version' => $current['version'],
                'timezone' => $current['timezone'],
                'theme' => $this->themes->published($editionId),
                'speakers' => $speakers,
            ];
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function speaker(string $editionId, string $userId): ?array
    {
        $current = $this->published->current($editionId);

        if ($current === null) {
            return null;
        }

        return $this->cache->remember($editionId, $current['version'], "speaker:{$userId}", function () use ($editionId, $userId, $current): ?array {
            $speaks = false;

            foreach ($current['sessions'] as $session) {
                foreach ($session['speakers'] as $speaker) {
                    $speaks = $speaks || $speaker['id'] === $userId;
                }
            }

            if (!$speaks) {
                return null;
            }

            return [
                'edition' => $this->edition($editionId),
                'timezone' => $current['timezone'],
                'theme' => $this->themes->published($editionId),
                ...$this->speakerPayload($editionId, $userId, $current['sessions'], $this->history($editionId)),
            ];
        });
    }

    /**
     * @return array{id: string, name: string, starts_on: string|null, city: string|null, state: string|null}
     */
    private function edition(string $editionId): array
    {
        $summary = $this->editions->summary($editionId) ?? ['id' => $editionId, 'name' => '', 'starts_on' => null, 'city' => null, 'state' => null];

        return ['id' => $summary['id'], 'name' => $summary['name'], 'starts_on' => $summary['starts_on'], 'city' => $summary['city'], 'state' => $summary['state']];
    }

    /**
     * @param  array<string, mixed>  $session
     * @return array<string, mixed>
     */
    private function decorate(string $editionId, array $session): array
    {
        /** @var list<array<string, mixed>> $speakers */
        $speakers = $session['speakers'];
        $session['speakers'] = array_map(fn (array $speaker): array => [...$speaker, 'share_url' => $this->links->speaker($editionId, (string) $speaker['id'])], $speakers);
        $session['share_url'] = $this->links->session($editionId, (string) $session['id']);

        return $session;
    }

    /**
     * @param  list<array<string, mixed>>  $sessions
     * @param  array<string, list<array{id: string, name: string, year: int}>>  $history
     * @return array<string, mixed>
     */
    private function speakerPayload(string $editionId, string $userId, array $sessions, array $history): array
    {
        $profile = $this->profiles->publicProfile($userId);
        $previous = $history[$userId] ?? [];
        $talks = [];

        foreach ($sessions as $session) {
            foreach ($session['speakers'] as $speaker) {
                if ($speaker['id'] === $userId) {
                    $talks[] = ['id' => $session['id'], 'title' => $session['title'], 'type' => $session['type'], 'room_id' => $session['room_id'], 'starts_at' => $session['starts_at'], 'ends_at' => $session['ends_at'], 'share_url' => $this->links->session($editionId, (string) $session['id'])];
                }
            }
        }

        return [
            'id' => $userId,
            'name' => $profile['display_name'] ?? 'Palestrante',
            'job_title' => $profile['job_title'] ?? null,
            'company' => $profile['company'] ?? null,
            'bio' => $profile['bio'] ?? null,
            'city' => $profile['city'] ?? null,
            'state' => $profile['state'] ?? null,
            'photo_url' => $profile['photo_url'] ?? null,
            'links' => array_filter($profile['links'] ?? [], fn (?string $url): bool => $url !== null && $url !== ''),
            'sessions' => $talks,
            'previous_editions' => $previous,
            'previous_editions_label' => $this->label($previous),
            'share_url' => $this->links->speaker($editionId, $userId),
        ];
    }

    /**
     * Quem já palestrou nas edições anteriores da comunidade, pela última grade
     * publicada de cada uma.
     *
     * @return array<string, list<array{id: string, name: string, year: int}>>
     */
    private function history(string $editionId): array
    {
        $history = [];

        foreach ($this->editions->previousEditions($editionId) as $edition) {
            $version = ProgramVersion::query()->forEdition($edition['id'])->orderByDesc('version')->first();

            if (!$version instanceof ProgramVersion) {
                continue;
            }

            /** @var list<array{speakers: list<array{id: string}>}> $sessions */
            $sessions = $version->snapshot['sessions'] ?? [];

            foreach ($sessions as $session) {
                foreach ($session['speakers'] as $speaker) {
                    $history[$speaker['id']][$edition['id']] = $edition;
                }
            }
        }

        return array_map(array_values(...), $history);
    }

    /**
     * @param  list<array{id: string, name: string, year: int}>  $previous
     */
    private function label(array $previous): ?string
    {
        $years = array_values(array_unique(array_column($previous, 'year')));
        sort($years);

        if ($years === []) {
            return null;
        }

        $last = array_pop($years);

        return 'Palestrou em '.($years === [] ? (string) $last : implode(', ', $years).' e '.$last);
    }
}
