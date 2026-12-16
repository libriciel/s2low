<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use ActesTransaction;
use Generator;
use ReflectionClass;
use S2lowLegacy\Class\actes\ActesStatusSQL;
use S2lowLegacy\Class\actes\TransactionSQL;
use S2lowTestCase;

final class ActesStatusListsTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const array ACTES_STATUS_TABLE = [
        -1 => 'Erreur',
        0 => 'Annulé',
        1 => 'Posté',
        2 => 'En attente de transmission',
        3 => 'Transmis',
        4 => 'Acquittement reçu',
        5 => 'Validé',
        6 => 'Refusé',
        7 => 'Document reçu',
        8 => 'Acquittement envoyé',
        9 => 'Document envoyé',
        10 => "Refus d'envoie",
        11 => 'Acquittement de document reçu',
        12 => 'Envoyé au SAE',
        13 => 'Archivé par le SAE',
        14 => "Erreur lors de l'archivage",
        15 => 'Reçu par le SAE',
        16 => 'Détruite',
        17 => "En attente d'être postée",
        18 => "En attente d'être signé",
        19 => 'En attente de transmission au SAE',
        20 => "Erreur lors de l'envoi au SAE",
        21 => "Document reçu (pas d'AR)",
        22 => "Impossible d'envoyer au SAE (documents indisponibles)",
    ];

    private const array EN_COURS_STATUSES = [1, 2, 3, 4, 7, 8, 17, 18];

    private function transactionSQL(): TransactionSQL
    {
        return self::getContainer()->get(TransactionSQL::class);
    }

    public function testActesStatusTableHas24RowsFromMinusOneTo22(): void
    {
        $statuses = self::getContainer()->get(ActesStatusSQL::class)->getAllStatus();

        self::assertSame(self::ACTES_STATUS_TABLE, $statuses);
    }

    public function testActesTransactionGetStatusListReadsTheSameTable(): void
    {
        $statuses = ActesTransaction::getStatusList();
        ksort($statuses);

        self::assertSame(self::ACTES_STATUS_TABLE, $statuses);
    }

    public function testActesStatusSqlConstantsAreNineteenAndLack6_9_10_11And15(): void
    {
        $constants = (new ReflectionClass(ActesStatusSQL::class))->getConstants();
        ksort($constants);

        self::assertSame(
            [
                'STATUS_ACQUITTEMENT_ENVOYE' => 8,
                'STATUS_ACQUITTEMENT_RECU' => 4,
                'STATUS_ANNULER' => 0,
                'STATUS_ARCHIVE_PAR_LE_SAE' => 13,
                'STATUS_DETRUITE' => 16,
                'STATUS_DOCUMENT_RECU' => 7,
                'STATUS_DOCUMENT_RECU_PAS_DAR' => 21,
                'STATUS_ENVOYE_AU_SAE' => 12,
                'STATUS_EN_ATTENTE_DE_TRANSMISSION' => 2,
                'STATUS_EN_ATTENTE_D_ETRE_POSTE' => 17,
                'STATUS_EN_ATTENTE_D_ETRE_SIGNEE' => 18,
                'STATUS_EN_ATTENTE_TRANMISSION_SAE' => 19,
                'STATUS_EN_ERREUR' => -1,
                'STATUS_ERREUR_LORS_DE_L_ARCHIVAGE' => 14,
                'STATUS_ERREUR_LORS_DE_L_ENVOI_SAE' => 20,
                'STATUS_ERREUR_SAE_DOC_INDISPONIBLES' => 22,
                'STATUS_POSTE' => 1,
                'STATUS_TRANSMIS' => 3,
                'STATUS_VALIDE' => 5,
            ],
            $constants
        );
    }

    public function testActesStatusSqlGetStatusLibelleNamesFiveSaeStatusesAndReturnsTheIdOtherwise(): void
    {
        $labels = [];
        foreach (array_keys(self::ACTES_STATUS_TABLE) as $statusId) {
            $labels[$statusId] = ActesStatusSQL::getStatusLibelle($statusId);
        }

        $expected = array_combine(array_keys(self::ACTES_STATUS_TABLE), array_keys(self::ACTES_STATUS_TABLE));
        $expected[12] = 'Envoyé au SAE';
        $expected[13] = 'Archivé par le SAE';
        $expected[14] = "Erreur lors de l'archivage";
        $expected[19] = 'En attente de transmission au SAE';
        $expected[20] = "Erreur lors de l'envoi au SAE";
        self::assertSame($expected, $labels);
    }

    public function testTransactionSqlStatusLabelsAreTwentyThreeAndLack22(): void
    {
        self::assertSame(
            [
                -1 => 'Erreur',
                0 => 'Annulé',
                1 => 'Posté',
                2 => 'En attente de transmission',
                3 => 'Transmis',
                4 => 'Acquittement reçu',
                5 => 'Validé',
                6 => 'Refusé',
                7 => 'Document reçu',
                8 => 'Acquittement envoyé',
                9 => 'Document envoyé',
                10 => "Refus d'envoi",
                11 => 'Acquittement de document reçu',
                12 => 'Envoyé au SAE',
                13 => 'Archivé par le SAE',
                14 => "Erreur lors de l'archivage",
                15 => 'Reçu par le SAE',
                16 => 'Détruite',
                17 => "En attente d'être postée",
                18 => "En attente d'être signée",
                19 => 'En attente de transmission au SAE',
                20 => "Erreur lors de l'envoi au SAE",
                21 => "Document reçu (pas d'AR)",
            ],
            $this->transactionSQL()->getStatus()
        );
    }

    public function testTransactionSqlStatusLabelsDifferFromTheTableFor10And18AndLack22(): void
    {
        $tableLabels = self::getContainer()->get(ActesStatusSQL::class)->getAllStatus();
        $transactionSqlLabels = $this->transactionSQL()->getStatus();

        self::assertSame([22], array_keys(array_diff_key($tableLabels, $transactionSqlLabels)));
        self::assertSame(
            [10 => "Refus d'envoie", 18 => "En attente d'être signé", 22 => "Impossible d'envoyer au SAE (documents indisponibles)"],
            array_diff_assoc($tableLabels, $transactionSqlLabels)
        );
    }

    public function testTransactionSqlListGivesNoLabelAndWarnsForATransactionAtStatus22(): void
    {
        $transactionId = $this->insertTransaction(22);
        $transactionSQL = $this->transactionSQL();
        $transactionSQL->setAuthority(1);
        $transactionSQL->setStatus(22);
        $warnings = [];

        $rows = self::callCollectingWarnings(static fn(): mixed => $transactionSQL->getAll(), $warnings);

        self::assertSame([$transactionId], array_column($rows, 'transaction_id'));
        self::assertSame(22, $rows[0]['current_status']);
        self::assertNull($rows[0]['current_status_name']);
        self::assertSame(['Undefined array key 22'], $warnings);
    }

    public function testTransactionSqlListLabelsATransactionWithItsOwnLabelNotTheTableOne(): void
    {
        $transactionId = $this->insertTransaction(18);
        $transactionSQL = $this->transactionSQL();
        $transactionSQL->setAuthority(1);
        $transactionSQL->setStatus(18);

        $rows = $transactionSQL->getAll();

        self::assertSame([$transactionId], array_column($rows, 'transaction_id'));
        self::assertSame("En attente d'être signée", $rows[0]['current_status_name']);
    }

    public function testTransactionSqlEnCoursPseudoStatusIs999(): void
    {
        self::assertSame(999, TransactionSQL::EN_COURS);
    }

    public static function everyStatusProvider(): Generator
    {
        foreach (array_keys(self::ACTES_STATUS_TABLE) as $statusId) {
            yield "statut $statusId" => [$statusId];
        }
    }

    /**
     * @dataProvider everyStatusProvider
     */
    public function testTransactionSqlEnCoursFilterKeepsOnlyStatuses1_2_3_4_7_8_17And18(int $statusId): void
    {
        $transactionId = $this->insertTransaction($statusId);
        $this->connection()->executeStatement("UPDATE actes_transactions SET number = 'FILTREENCOURS' WHERE id = ?", [$transactionId]);
        $transactionSQL = $this->transactionSQL();
        $transactionSQL->setAuthority(1);
        $transactionSQL->setNumero('FILTREENCOURS');
        $transactionSQL->setStatus(TransactionSQL::EN_COURS);

        $count = (int)$transactionSQL->getNbTransaction();

        self::assertSame(in_array($statusId, self::EN_COURS_STATUSES, true) ? 1 : 0, $count);
    }
}
