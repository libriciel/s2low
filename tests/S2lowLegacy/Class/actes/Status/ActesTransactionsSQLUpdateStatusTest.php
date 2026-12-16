<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use Exception;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowTestCase;

final class ActesTransactionsSQLUpdateStatusTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int POSTE = 1;
    private const int EN_ATTENTE_DE_TRANSMISSION = 2;
    private const int TRANSMIS = 3;
    private const int ACQUITTEMENT_RECU = 4;
    private const int ARCHIVE_PAR_LE_SAE = 13;
    private const int STATUS_ABSENT_FROM_TABLE = 99;
    private const int UNKNOWN_TRANSACTION_ID = 2147483000;

    private function actesTransactionsSQL(): ActesTransactionsSQL
    {
        return self::getContainer()->get(ActesTransactionsSQL::class);
    }

    public function testWritesOneHistoryRowAndTheCurrentStatusColumn(): void
    {
        $transactionId = $this->insertTransaction(null);

        $before = date('Y-m-d H:i:s');
        $historyId = $this->actesTransactionsSQL()->updateStatus($transactionId, self::POSTE, 'Dépôt initial');
        $after = date('Y-m-d H:i:s');

        $history = $this->historyOf($transactionId);
        self::assertCount(1, $history);
        self::assertSame($history[0]['id'], $historyId);
        self::assertSame(self::POSTE, $history[0]['status_id']);
        self::assertSame('Dépôt initial', $history[0]['message']);
        self::assertNull($history[0]['flux_retour']);
        self::assertWrittenBetween($before, $after, $history[0]['date']);
        self::assertSame(self::POSTE, $this->currentStatusColumn($transactionId));
    }

    public function testKeepsAMessageOf512MultibyteCharacters(): void
    {
        $transactionId = $this->insertTransaction(null);
        $message = str_repeat('é', 512);

        $this->actesTransactionsSQL()->updateStatus($transactionId, self::POSTE, $message);

        self::assertSame($message, $this->historyOf($transactionId)[0]['message']);
    }

    public function testTruncatesAMessageOf513CharactersTo512Characters(): void
    {
        $transactionId = $this->insertTransaction(null);

        $this->actesTransactionsSQL()->updateStatus($transactionId, self::POSTE, str_repeat('à', 511) . 'éè');

        self::assertSame(str_repeat('à', 511) . 'é', $this->historyOf($transactionId)[0]['message']);
    }

    public function testStoresAnEmptyMessageAsEmptyString(): void
    {
        $transactionId = $this->insertTransaction(null);

        $this->actesTransactionsSQL()->updateStatus($transactionId, self::POSTE, '');

        self::assertSame('', $this->historyOf($transactionId)[0]['message']);
    }

    public function testStoresANullMessageAsEmptyString(): void
    {
        $transactionId = $this->insertTransaction(null);

        $this->actesTransactionsSQL()->updateStatus($transactionId, self::POSTE, null);

        self::assertSame('', $this->historyOf($transactionId)[0]['message']);
    }

    public function testStoresTheFluxRetourOnTheNewHistoryRow(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);
        $fluxRetour = "<?xml version=\"1.0\" encoding=\"ISO-8859-1\"?>\n<actes:ARActe>accusé</actes:ARActe>";

        $this->actesTransactionsSQL()->updateStatus($transactionId, self::ACQUITTEMENT_RECU, 'Acquittement', $fluxRetour);

        $history = $this->historyOf($transactionId);
        self::assertSame($fluxRetour, $history[0]['flux_retour']);
        self::assertSame(self::ACQUITTEMENT_RECU, $this->currentStatusColumn($transactionId));
    }

    public function testDoesNotStoreAFluxRetourEqualToTheStringZero(): void
    {
        $transactionId = $this->insertTransaction(self::TRANSMIS);

        $this->actesTransactionsSQL()->updateStatus($transactionId, self::ACQUITTEMENT_RECU, 'Acquittement', '0');

        self::assertNull($this->historyOf($transactionId)[0]['flux_retour']);
    }

    public function testFifthParameterReplacesTheCurrentDateOfTheHistoryRow(): void
    {
        $transactionId = $this->insertTransaction(null);

        $this->actesTransactionsSQL()->updateStatus($transactionId, self::POSTE, 'Dépôt', '', '2017-07-01');
        $this->actesTransactionsSQL()->updateStatus($transactionId, self::TRANSMIS, 'Transmis', '', '2017-08-01 10:05:00');

        $dates = array_column($this->historyOf($transactionId), 'date');
        self::assertSame(['2017-07-01 00:00:00+02', '2017-08-01 10:05:00+02'], $dates);
        self::assertSame(self::TRANSMIS, $this->currentStatusColumn($transactionId));
    }

    public function testSuccessiveWritesAppendToTheHistoryAndTheLastOneBecomesCurrent(): void
    {
        $transactionId = $this->insertTransaction(null);

        $this->actesTransactionsSQL()->updateStatus($transactionId, self::POSTE, 'un');
        $this->actesTransactionsSQL()->updateStatus($transactionId, self::EN_ATTENTE_DE_TRANSMISSION, 'deux');
        $this->actesTransactionsSQL()->updateStatus($transactionId, self::TRANSMIS, 'trois');

        self::assertSame(
            [self::POSTE, self::EN_ATTENTE_DE_TRANSMISSION, self::TRANSMIS],
            $this->historyStatusesOf($transactionId)
        );
        self::assertSame(['un', 'deux', 'trois'], array_column($this->historyOf($transactionId), 'message'));
        self::assertSame(self::TRANSMIS, $this->currentStatusColumn($transactionId));
    }

    public function testWritesAnyListedStatusWhateverTheStartingStatus(): void
    {
        $transactionId = $this->insertTransaction(self::ARCHIVE_PAR_LE_SAE);
        $this->insertHistory($transactionId, self::ARCHIVE_PAR_LE_SAE, '2020-03-10 10:05:00+01');

        $this->actesTransactionsSQL()->updateStatus($transactionId, self::POSTE, 'retour en arrière');

        self::assertSame([self::ARCHIVE_PAR_LE_SAE, self::POSTE], $this->historyStatusesOf($transactionId));
        self::assertSame(self::POSTE, $this->currentStatusColumn($transactionId));
    }

    public function testRefusesAStatusAbsentFromTheActesStatusTable(): void
    {
        $transactionId = $this->insertTransaction(self::POSTE);

        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/actes_transactions_workflow_status_id_fk/');

        $this->actesTransactionsSQL()->updateStatus($transactionId, self::STATUS_ABSENT_FROM_TABLE, 'hors liste');
    }

    public function testRefusesAnUnknownTransaction(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessageMatches('/actes_transactions_workflow_transaction_id_fk/');

        $this->actesTransactionsSQL()->updateStatus(self::UNKNOWN_TRANSACTION_ID, self::POSTE, 'inconnue');
    }
}
