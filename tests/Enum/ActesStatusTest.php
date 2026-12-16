<?php

declare(strict_types=1);

namespace S2low\Tests\Enum;

use S2low\Enum\ActesStatus;
use S2lowLegacy\Class\actes\ActesStatusSQL;
use S2lowTestCase;

final class ActesStatusTest extends S2lowTestCase
{
    public function testActesStatusEnumHasExactlyTheseCases(): void
    {
        $cases = [];
        foreach (ActesStatus::cases() as $case) {
            $cases[$case->name] = $case->value;
        }

        self::assertSame(
            [
                'ERREUR' => -1,
                'ANNULE' => 0,
                'POSTE' => 1,
                'EN_ATTENTE_DE_TRANSMISSION' => 2,
                'TRANSMIS' => 3,
                'ACQUITTEMENT_RECU' => 4,
                'VALIDE' => 5,
                'REFUSE' => 6,
                'DOCUMENT_RECU' => 7,
                'ACQUITTEMENT_ENVOYE' => 8,
                'DOCUMENT_ENVOYE' => 9,
                'REFUS_D_ENVOI' => 10,
                'ACQUITTEMENT_DE_DOCUMENT_RECU' => 11,
                'ENVOYE_AU_SAE' => 12,
                'ARCHIVE_PAR_LE_SAE' => 13,
                'ERREUR_LORS_DE_L_ARCHIVAGE' => 14,
                'RECU_PAR_LE_SAE' => 15,
                'DETRUITE' => 16,
                'EN_ATTENTE_D_ETRE_POSTEE' => 17,
                'EN_ATTENTE_D_ETRE_SIGNEE' => 18,
                'EN_ATTENTE_DE_TRANSMISSION_SAE' => 19,
                'ERREUR_LORS_DE_L_ENVOI_SAE' => 20,
                'DOCUMENT_RECU_SANS_AR' => 21,
                'ERREUR_SAE_DOCUMENTS_INDISPONIBLES' => 22,
            ],
            $cases
        );
    }

    public function testActesStatusEnumHasOneCasePerRowOfTheActesStatusTable(): void
    {
        $tableIds = array_keys(self::getContainer()->get(ActesStatusSQL::class)->getAllStatus());

        $enumValues = array_map(static fn (ActesStatus $status): int => $status->value, ActesStatus::cases());
        sort($enumValues);

        self::assertSame($tableIds, $enumValues);
    }
}
