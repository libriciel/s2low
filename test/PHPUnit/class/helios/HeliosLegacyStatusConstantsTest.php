<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use S2low\Enum\HeliosStatus;
use S2lowLegacy\Class\helios\HeliosStatusSQL;
use S2lowLegacy\Model\HeliosTransactionsSQL;

final class HeliosLegacyStatusConstantsTest extends TestCase
{
    private const array NON_STATUS_CONSTANTS = ['MAX_ID', 'AUTHORITY_ID'];

    public function testHeliosTransactionsSQLDeclaresExactlyTheseStatusConstants(): void
    {
        self::assertSame(
            [
                'ERREUR' => -1,
                'ANNULE' => 0,
                'POSTE' => 1,
                'ATTENTE' => 2,
                'TRANSMIS' => 3,
                'ACQUITTE' => 4,
                'VALIDE' => 5,
                'REFUSE' => 6,
                'EN_TRAITEMENT' => 7,
                'INFORMATION_DISPONIBLE' => 8,
                'ENVOYE_AU_SAE' => 9,
                'ACCEPTE_SAE' => 10,
                'REFUSE_SAE' => 11,
                'ATTENTE_POSTEE' => 14,
                'ATTENTE_SIGNEE' => 13,
                'STATUS_EN_ATTENTE_TRANMISSION_SAE' => 19,
                'STATUS_ERREUR_LORS_DE_L_ENVOI_SAE' => 20,
                'DETRUITE' => 22,
                'TRANSMIS_SANS_ACK' => 24,
            ],
            $this->publicStatusConstants(HeliosTransactionsSQL::class)
        );
    }

    public function testHeliosStatusSQLDeclaresExactlyTheseStatusConstantsIncluding21And23(): void
    {
        self::assertSame(
            [
                'ERREUR' => -1,
                'POSTE' => 1,
                'ATTENTE' => 2,
                'INFORMATION_DISPONIBLE' => 8,
                'STATUS_EN_ATTENTE_TRANMISSION_SAE' => 19,
                'STATUS_ERREUR_LORS_DE_L_ENVOI_SAE' => 20,
                'STATUS_ERREUR_SAE_DOC_INDISPONIBLES' => 23,
                'ENVOYER_AU_SAE' => 9,
                'ACCEPTER_PAR_LE_SAE' => 10,
                'ADETRUIRE' => 21,
                'DETRUITE' => 22,
            ],
            $this->publicStatusConstants(HeliosStatusSQL::class)
        );
    }

    public function testTheSameStatusValueCarriesDifferentNamesInTheConstantsAndTheEnum(): void
    {
        $namesByValue = [];
        foreach ($this->publicStatusConstants(HeliosTransactionsSQL::class) as $name => $value) {
            $namesByValue[$value]['HeliosTransactionsSQL'] = $name;
        }
        foreach ($this->publicStatusConstants(HeliosStatusSQL::class) as $name => $value) {
            $namesByValue[$value]['HeliosStatusSQL'] = $name;
        }
        foreach (HeliosStatus::cases() as $case) {
            $namesByValue[$case->value]['HeliosStatus'] = $case->name;
        }
        $divergentNames = array_filter(
            $namesByValue,
            static fn (array $names): bool => count(array_unique($names)) > 1
        );
        ksort($divergentNames);

        self::assertSame(
            [
                2 => ['HeliosTransactionsSQL' => 'ATTENTE', 'HeliosStatusSQL' => 'ATTENTE', 'HeliosStatus' => 'EN_ATTENTE'],
                9 => ['HeliosTransactionsSQL' => 'ENVOYE_AU_SAE', 'HeliosStatusSQL' => 'ENVOYER_AU_SAE', 'HeliosStatus' => 'ENVOYE_AU_SAE'],
                10 => ['HeliosTransactionsSQL' => 'ACCEPTE_SAE', 'HeliosStatusSQL' => 'ACCEPTER_PAR_LE_SAE', 'HeliosStatus' => 'ACCEPTE_PAR_SAE'],
                11 => ['HeliosTransactionsSQL' => 'REFUSE_SAE', 'HeliosStatus' => 'REFUSE_PAR_SAE'],
                19 => [
                    'HeliosTransactionsSQL' => 'STATUS_EN_ATTENTE_TRANMISSION_SAE',
                    'HeliosStatusSQL' => 'STATUS_EN_ATTENTE_TRANMISSION_SAE',
                    'HeliosStatus' => 'EN_ATTENTE_TRANSMISSION_SAE',
                ],
                20 => [
                    'HeliosTransactionsSQL' => 'STATUS_ERREUR_LORS_DE_L_ENVOI_SAE',
                    'HeliosStatusSQL' => 'STATUS_ERREUR_LORS_DE_L_ENVOI_SAE',
                    'HeliosStatus' => 'ERREUR_LORS_DE_L_ENVOI_SAE',
                ],
            ],
            $divergentNames
        );
    }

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

    private function publicStatusConstants(string $class): array
    {
        $constants = (new ReflectionClass($class))->getConstants(ReflectionClassConstant::IS_PUBLIC);
        return array_diff_key($constants, array_flip(self::NON_STATUS_CONSTANTS));
    }
}
