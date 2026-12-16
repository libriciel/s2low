<?php

declare(strict_types=1);

use S2lowLegacy\Model\HeliosTransactionsSQL;

final class HeliosStatusWriteAtomicityTest extends S2lowTestCase
{
    private const int TRANSACTION_ID = 4800;
    private const int TRANSMIS = 3;
    private const int ACQUITTE = 4;
    private const string CHECK_VIOLATION_SQL_ERROR = '/SQLSTATE\\[23514\\]/';

    public function testUpdateStatusWritesNothingWhenTheCurrentStatusUpdateFails(): void
    {
        $this->getSQLQuery()->query(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, file_size, siren, sha1, submission_date, last_status_id)'
            . " VALUES (?, 13, 1, 'pes.xml', 10, '123456789', 'sha1', '2020-01-01 10:00:00+01', ?)",
            self::TRANSACTION_ID,
            self::TRANSMIS
        );
        $this->getSQLQuery()->query(
            'ALTER TABLE helios_transactions ADD CONSTRAINT test_refuse_current_status'
            . ' CHECK (id <> ' . self::TRANSACTION_ID . ' OR last_status_id <> ' . self::ACQUITTE . ') NOT VALID'
        );

        try {
            self::getContainer()->get(HeliosTransactionsSQL::class)
                ->updateStatus(self::TRANSACTION_ID, self::ACQUITTE, 'Acquittement reçu');
            self::fail("L'écriture du statut courant aurait dû échouer");
        } catch (Exception $exception) {
            self::assertMatchesRegularExpression(self::CHECK_VIOLATION_SQL_ERROR, $exception->getMessage());
        }

        self::assertSame(
            [],
            $this->getSQLQuery()->query('SELECT id FROM helios_transactions_workflow WHERE transaction_id = ?', self::TRANSACTION_ID)
        );
        self::assertSame(
            self::TRANSMIS,
            $this->getSQLQuery()->queryOne('SELECT last_status_id FROM helios_transactions WHERE id = ?', self::TRANSACTION_ID)
        );
    }
}
