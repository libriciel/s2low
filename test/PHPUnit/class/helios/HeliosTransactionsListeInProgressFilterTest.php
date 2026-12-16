<?php

declare(strict_types=1);

use S2lowLegacy\Class\helios\HeliosTransactionsListe;

final class HeliosTransactionsListeInProgressFilterTest extends S2lowTestCase
{
    private const int IN_PROGRESS_PSEUDO_STATUS = 999;
    private const int FIRST_TRANSACTION_ID = 4700;
    private const int PAGE_SIZE = 100;

    public function testInProgressPseudoStatusSelectsTheColumnValues1To3And13And14(): void
    {
        $statusByTransactionId = [];
        foreach (range(-1, 24) as $offset => $status) {
            $transactionId = self::FIRST_TRANSACTION_ID + $offset;
            $this->insertTransaction($transactionId, $status);
            $statusByTransactionId[$transactionId] = $status;
        }
        $liste = self::getContainer()->get(HeliosTransactionsListe::class);
        $liste->setPageNumber(1, self::PAGE_SIZE);
        $liste->setStatus(self::IN_PROGRESS_PSEUDO_STATUS);

        $selected = array_map(
            static fn (array $line): int => $statusByTransactionId[$line['id']],
            $liste->getAll()
        );
        sort($selected);

        self::assertSame([1, 2, 3, 13, 14], $selected);
    }

    public function testInProgressPseudoStatusReadsTheColumnAndNotTheHistory(): void
    {
        $this->insertTransaction(self::FIRST_TRANSACTION_ID, 4);
        $this->getSQLQuery()->query(
            "INSERT INTO helios_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, 3, '2020-01-02 10:00:00+01', 'Transmis')",
            self::FIRST_TRANSACTION_ID
        );
        $liste = self::getContainer()->get(HeliosTransactionsListe::class);
        $liste->setStatus(self::IN_PROGRESS_PSEUDO_STATUS);

        self::assertSame([], $liste->getAll());
    }

    private function insertTransaction(int $id, int $lastStatus): void
    {
        $this->getSQLQuery()->query(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, file_size, siren, sha1, submission_date, last_status_id)'
            . " VALUES (?, 13, 1, 'pes.xml', 10, '123456789', 'sha1', '2020-01-01 10:00:00+01', ?)",
            $id,
            $lastStatus
        );
    }
}
