<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use S2lowLegacy\Class\helios\HeliosStatusSQL;

final class HeliosLegacyStatusConstantsTest extends TestCase
{
    public function testHeliosStatusSQLGivesALabelToFourStatusesOnly(): void
    {
        $labels = [];
        foreach (range(-1, 24) as $status) {
            $labels[$status] = HeliosStatusSQL::getStatusLibelle($status);
        }

        self::assertSame(
            [
                9 => 'Envoyé au SAE',
                10 => 'Accepté par le SAE',
                19 => 'En attente de transmission au SAE',
                20 => "Erreur lors de l'envoi au SAE",
            ],
            array_filter($labels, static fn (int|string $label, int $status): bool => $label !== $status, ARRAY_FILTER_USE_BOTH)
        );
    }
}
