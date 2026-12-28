<?php

declare(strict_types=1);

namespace PHPeste\Cfp\Contracts;

/**
 * O que a programação precisa saber do CFP: as trilhas da edição e as
 * propostas cuja participação o palestrante já confirmou.
 */
interface ProgramProposals
{
    /**
     * @return list<array{id: string, name: string}>
     */
    public function tracks(string $editionId): array;

    /**
     * Propostas com a participação confirmada, prontas para virar sessão.
     *
     * @return list<array{id: string, title: string, summary: string|null, format: string|null, minutes: int|null, track_id: string|null, speaker_ids: list<string>}>
     */
    public function confirmed(string $editionId): array;

    /**
     * Quem já confirmou participação na edição (qualquer proposta).
     *
     * @return list<string>
     */
    public function confirmedSpeakerIds(string $editionId): array;
}
