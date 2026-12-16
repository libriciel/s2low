<?php

declare(strict_types=1);

namespace S2low\Tests\Enum;

use PHPUnit\Framework\TestCase;
use S2low\Enum\HeliosStatus;
use ValueError;

final class HeliosStatusTest extends TestCase
{
    public function testHeliosStatusEnumHasExactlyTheseCases(): void
    {
        $cases = [];
        foreach (HeliosStatus::cases() as $case) {
            $cases[$case->name] = $case->value;
        }

        self::assertSame(
            [
                'ERREUR' => -1,
                'ANNULE' => 0,
                'POSTE' => 1,
                'EN_ATTENTE' => 2,
                'TRANSMIS' => 3,
                'ACQUITTE' => 4,
                'VALIDE' => 5,
                'REFUSE' => 6,
                'EN_TRAITEMENT' => 7,
                'INFORMATION_DISPONIBLE' => 8,
                'ENVOYE_AU_SAE' => 9,
                'ACCEPTE_PAR_SAE' => 10,
                'REFUSE_PAR_SAE' => 11,
                'ATTENTE_SIGNEE' => 13,
                'ATTENTE_POSTEE' => 14,
                'EN_ATTENTE_TRANSMISSION_SAE' => 19,
                'ERREUR_LORS_DE_L_ENVOI_SAE' => 20,
                'DETRUITE' => 22,
                'TRANSMIS_SANS_ACK' => 24,
            ],
            $cases
        );
    }

    public function testHeliosStatusEnumHasNoCaseFor21And23(): void
    {
        self::assertNull(HeliosStatus::tryFrom(21));
        self::assertNull(HeliosStatus::tryFrom(23));
    }

    public function testHeliosStatusFromRejects23WithAValueError(): void
    {
        $this->expectException(ValueError::class);
        $this->expectExceptionMessage('23 is not a valid backing value for enum S2low\Enum\HeliosStatus');

        HeliosStatus::from(23);
    }

    public function testHeliosStatusFromRejects21WithAValueError(): void
    {
        $this->expectException(ValueError::class);
        $this->expectExceptionMessage('21 is not a valid backing value for enum S2low\Enum\HeliosStatus');

        HeliosStatus::from(21);
    }
}
