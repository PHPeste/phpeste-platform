<?php

declare(strict_types=1);

namespace PHPeste\Program\Schedule;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use PHPeste\Community\Contracts\EditionDirectory;

/**
 * Horário da grade no fuso da edição. O banco guarda UTC; a pessoa digita e
 * vê o horário de lá (`2027-10-08T09:00` entra, `2027-10-08T09:00:00-03:00` sai).
 */
class EditionClock
{
    public const string INPUT_FORMAT = 'Y-m-d\TH:i';

    /** @var array<string, array{timezone: string, starts_on: string|null, ends_on: string|null}> */
    private array $editions = [];

    public function __construct(private readonly EditionDirectory $directory) {}

    public function timezone(string $editionId): string
    {
        return $this->edition($editionId)['timezone'];
    }

    public function parse(string $editionId, string $local): Carbon
    {
        $parsed = Date::createFromFormat(self::INPUT_FORMAT, $local, $this->timezone($editionId));

        return ($parsed ?? throw new InvalidArgumentException('Horário inválido.'))->utc();
    }

    public function iso(string $editionId, ?Carbon $at): ?string
    {
        return $at?->copy()->setTimezone($this->timezone($editionId))->format('Y-m-d\TH:i:sP');
    }

    public function time(string $editionId, ?Carbon $at): ?string
    {
        return $at?->copy()->setTimezone($this->timezone($editionId))->format('H:i');
    }

    public function day(string $editionId, ?Carbon $at): ?string
    {
        return $at?->copy()->setTimezone($this->timezone($editionId))->format('Y-m-d');
    }

    /**
     * Mensagem de erro quando a sessão cai fora dos dias da edição (se a
     * edição já tem datas), ou null se está tudo certo.
     */
    public function outsideEditionDays(string $editionId, Carbon $startsAt, Carbon $endsAt): ?string
    {
        $edition = $this->edition($editionId);

        if ($edition['starts_on'] === null || $edition['ends_on'] === null) {
            return null;
        }

        $first = $this->day($editionId, $startsAt);
        $last = $this->day($editionId, $endsAt->copy()->subMinute());

        if ($first >= $edition['starts_on'] && $last <= $edition['ends_on']) {
            return null;
        }

        return sprintf('A sessão precisa ficar nos dias da edição (%s a %s).', Date::parse($edition['starts_on'])->format('d/m/Y'), Date::parse($edition['ends_on'])->format('d/m/Y'));
    }

    /**
     * @return array{timezone: string, starts_on: string|null, ends_on: string|null}
     */
    private function edition(string $editionId): array
    {
        return $this->editions[$editionId] ??= (function () use ($editionId): array {
            $summary = $this->directory->summary($editionId);

            return [
                'timezone' => $summary['timezone'] ?? 'America/Fortaleza',
                'starts_on' => $summary['starts_on'] ?? null,
                'ends_on' => $summary['ends_on'] ?? null,
            ];
        })();
    }
}
