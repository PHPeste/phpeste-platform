<?php

declare(strict_types=1);

namespace PHPeste\Program\Enums;

enum SessionType: string
{
    case Talk = 'talk';
    case Workshop = 'workshop';
    case Panel = 'panel';
    case Keynote = 'keynote';
    case Break = 'break';

    public static function fromProposalFormat(?string $format): self
    {
        return match ($format) {
            'workshop' => self::Workshop,
            'panel' => self::Panel,
            default => self::Talk,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Talk => 'Palestra',
            self::Workshop => 'Oficina',
            self::Panel => 'Painel',
            self::Keynote => 'Keynote',
            self::Break => 'Pausa',
        };
    }

    /**
     * Pausa não tem palestrante nem precisa de sala (vale para o evento todo).
     */
    public function hasSpeakers(): bool
    {
        return $this !== self::Break;
    }

    public function needsRoom(): bool
    {
        return $this !== self::Break;
    }
}
