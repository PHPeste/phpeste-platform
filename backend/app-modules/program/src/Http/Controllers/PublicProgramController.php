<?php

declare(strict_types=1);

namespace PHPeste\Program\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PHPeste\Community\Contracts\EditionDirectory;
use PHPeste\Program\PublicApi\PublicProgramReader;

/**
 * Leitura pública da grade publicada, para o site e o app. Sem login, com
 * ETag: quem já tem a versão atual recebe 304 sem corpo.
 *
 * @tags Programação pública
 */
class PublicProgramController
{
    public function __construct(
        private readonly PublicProgramReader $reader,
        private readonly EditionDirectory $editions,
    ) {}

    /**
     * Grade da edição
     *
     * Salas, trilhas e sessões com horário da última versão publicada, mais o tema e o fuso da edição.
     * Responde 404 enquanto a grade não foi publicada.
     */
    public function program(Request $request, string $edition): JsonResponse
    {
        return $this->respond($request, $edition, 'program', fn (): ?array => $this->reader->program($edition));
    }

    /**
     * Sessão da edição
     *
     * Uma sessão publicada, com sala, palestrantes e o link para compartilhar.
     */
    public function session(Request $request, string $edition, string $session): JsonResponse
    {
        return $this->respond($request, $edition, "session:{$session}", fn (): ?array => $this->reader->session($edition, $session));
    }

    /**
     * Palestrantes da edição
     *
     * Quem palestra na grade publicada, com o perfil público, as sessões e as edições anteriores em que já palestrou.
     */
    public function speakers(Request $request, string $edition): JsonResponse
    {
        return $this->respond($request, $edition, 'speakers', fn (): ?array => $this->reader->speakers($edition));
    }

    /**
     * Palestrante da edição
     *
     * Perfil público de quem palestra na grade publicada.
     */
    public function speaker(Request $request, string $edition, string $speaker): JsonResponse
    {
        return $this->respond($request, $edition, "speaker:{$speaker}", fn (): ?array => $this->reader->speaker($edition, $speaker));
    }

    /**
     * @param  callable(): (array<string, mixed>|null)  $build
     */
    private function respond(Request $request, string $edition, string $part, callable $build): JsonResponse
    {
        abort_unless($this->editions->isPublished($edition), 404);

        $stamp = $this->reader->stamp($edition);
        abort_if($stamp === null, 404);

        $etag = sha1("{$stamp}|{$part}");
        $notModified = response()->json(null, 304)->setPublic()->setMaxAge(60)->setEtag($etag);

        if ($notModified->isNotModified($request)) {
            return $notModified;
        }

        $data = $build();
        abort_if($data === null, 404);

        return response()->json(['data' => $data])->setPublic()->setMaxAge(60)->setEtag($etag);
    }
}
