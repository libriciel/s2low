<?php

declare(strict_types=1);

namespace S2low\Enum;

enum FrenchDiallingCode: string
{
    case METROPOLE = '33';
    case REUNION_MAYOTTE = '262';
    case SAINT_PIERRE_ET_MIQUELON = '508';
    case GUADELOUPE_SAINT_MARTIN_SAINT_BARTHELEMY = '590';
    case GUYANE = '594';
    case MARTINIQUE = '596';
    case WALLIS_ET_FUTUNA = '681';
    case NOUVELLE_CALEDONIE = '687';
    case POLYNESIE_FRANCAISE = '689';

    private const int DIGITS_PER_GROUP = 2;

    public function subscriberNumberLength(): int
    {
        return match ($this) {
            self::METROPOLE,
            self::REUNION_MAYOTTE,
            self::GUADELOUPE_SAINT_MARTIN_SAINT_BARTHELEMY,
            self::GUYANE,
            self::MARTINIQUE => 9,
            self::POLYNESIE_FRANCAISE => 8,
            self::SAINT_PIERRE_ET_MIQUELON,
            self::WALLIS_ET_FUTUNA,
            self::NOUVELLE_CALEDONIE => 6,
        };
    }

    public function formatSubscriberNumber(string $subscriberNumber): string
    {
        $firstGroupLength = $this->firstGroupLength();
        $groups = str_split(substr($subscriberNumber, $firstGroupLength), self::DIGITS_PER_GROUP);
        if ($firstGroupLength > 0) {
            array_unshift($groups, substr($subscriberNumber, 0, $firstGroupLength));
        }

        return implode(' ', $groups);
    }

    private function firstGroupLength(): int
    {
        return match ($this) {
            self::METROPOLE => 1,
            self::REUNION_MAYOTTE,
            self::GUADELOUPE_SAINT_MARTIN_SAINT_BARTHELEMY,
            self::GUYANE,
            self::MARTINIQUE => 3,
            self::POLYNESIE_FRANCAISE,
            self::SAINT_PIERRE_ET_MIQUELON,
            self::WALLIS_ET_FUTUNA,
            self::NOUVELLE_CALEDONIE => 0,
        };
    }
}
