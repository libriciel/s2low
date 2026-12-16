<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowTestCase;

final class ActesTransactionsSQLCreationStatusTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int POSTE = 1;
    private const int ACQUITTEMENT_RECU = 4;
    private const int STATUS_ABSENT_FROM_TABLE = 99;
    private const int LETTRE_D_OBSERVATION = 4;

    private function actesTransactionsSQL(): ActesTransactionsSQL
    {
        return self::getContainer()->get(ActesTransactionsSQL::class);
    }

    private function insertEnvelope(): int
    {
        return (int)$this->connection()->fetchOne(
            "INSERT INTO actes_envelopes(user_id, siren, department) VALUES (13, '000000000', '034') RETURNING id"
        );
    }

    public function testCreateWritesTheCurrentStatusWithoutHistory(): void
    {
        $envelopeId = $this->insertEnvelope();

        $transactionId = (int)$this->actesTransactionsSQL()->create($envelopeId, self::POSTE, 13, 1);

        self::assertSame(self::POSTE, $this->currentStatusColumn($transactionId));
        self::assertSame([], $this->historyOf($transactionId));
    }

    public function testCreateAcceptsAStatusAbsentFromTheActesStatusTable(): void
    {
        $envelopeId = $this->insertEnvelope();

        $transactionId = (int)$this->actesTransactionsSQL()->create($envelopeId, self::STATUS_ABSENT_FROM_TABLE, 13, 1);

        self::assertSame(self::STATUS_ABSENT_FROM_TABLE, $this->currentStatusColumn($transactionId));
        self::assertSame([], $this->historyOf($transactionId));
    }

    public function testCreateRelatedTransactionLeavesTheNewTransactionWithoutStatusNorHistory(): void
    {
        $originId = $this->insertTransaction(self::ACQUITTEMENT_RECU);
        $this->insertHistory($originId, self::ACQUITTEMENT_RECU, '2020-03-10 10:05:00+01', 'Acquittement');
        $envelopeId = $this->insertEnvelope();

        $relatedId = (int)$this->actesTransactionsSQL()->createRelatedTransaction(
            $envelopeId,
            self::LETTRE_D_OBSERVATION,
            '2020-04-01',
            $originId
        );

        self::assertNull($this->currentStatusColumn($relatedId));
        self::assertSame([], $this->historyOf($relatedId));
        self::assertSame(self::ACQUITTEMENT_RECU, $this->currentStatusColumn($originId));
        self::assertSame([self::ACQUITTEMENT_RECU], $this->historyStatusesOf($originId));
    }
}
