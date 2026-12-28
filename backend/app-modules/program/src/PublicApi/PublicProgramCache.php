<?php

declare(strict_types=1);

namespace PHPeste\Program\PublicApi;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Cache da leitura pública. A chave leva a versão publicada e uma "época" por
 * edição: publicar uma versão nova troca a versão, e `bump` troca a época
 * (usada quando outra edição da comunidade publica e muda o "palestrou em").
 * Assim nada depende de tag de cache nem precisa varrer chaves antigas.
 */
class PublicProgramCache
{
    private const int TTL_MINUTES = 10;

    public function epoch(string $editionId): int
    {
        return (int) Cache::get($this->epochKey($editionId), 0);
    }

    public function bump(string $editionId): void
    {
        Cache::forever($this->epochKey($editionId), $this->epoch($editionId) + 1);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public function remember(string $editionId, int $version, string $part, Closure $build): mixed
    {
        $key = sprintf('program:public:%s:e%d:v%d:%s', $editionId, $this->epoch($editionId), $version, $part);

        return Cache::remember($key, now()->addMinutes(self::TTL_MINUTES), $build);
    }

    private function epochKey(string $editionId): string
    {
        return "program:public:epoch:{$editionId}";
    }
}
