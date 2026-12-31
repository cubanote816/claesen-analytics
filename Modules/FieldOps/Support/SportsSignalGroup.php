<?php

declare(strict_types=1);

namespace Modules\FieldOps\Support;

/**
 * CLA-911 (019 phase 2) — the seven groups of the sports-facility signal,
 * in the order they are applied (A first, G last).
 *
 * The proposed mark follows the owner's decision of 2026-12-29: A, B and D are
 * sports confirmed by the ERP; C and E go to «Por revisar» (never hidden by
 * themselves); F and G are sports by default, unconfirmed.
 */
enum SportsSignalGroup: string
{
    case A = 'A';
    case B = 'B';
    case C = 'C';
    case D = 'D';
    case E = 'E';
    case F = 'F';
    case G = 'G';

    public const MARK_SPORTS_CONFIRMED = 'sports_confirmed';

    public const MARK_REVIEW = 'review';

    public const MARK_SPORTS_DEFAULT = 'sports_default';

    public function label(): string
    {
        return match ($this) {
            self::A => 'sports project at the complex',
            self::B => 'the client is a club',
            self::C => 'only non-sports projects at the complex',
            self::D => 'the client only has sports projects',
            self::E => 'the client only has non-sports projects',
            self::F => 'mixed client, no link',
            self::G => 'no data',
        };
    }

    /** One of the MARK_* constants. */
    public function proposedMark(): string
    {
        return match ($this) {
            self::A, self::B, self::D => self::MARK_SPORTS_CONFIRMED,
            self::C, self::E => self::MARK_REVIEW,
            self::F, self::G => self::MARK_SPORTS_DEFAULT,
        };
    }

    /** @return list<string> «A» … «G» */
    public static function values(): array
    {
        return array_map(fn (self $group) => $group->value, self::cases());
    }
}
