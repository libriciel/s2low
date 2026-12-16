<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use Generator;
use PastellConfigurationTestTrait;
use S2lowLegacy\Class\actes\ActesArchiveControler;
use S2lowTestCase;

final class ActesForcedSaeSendingTest extends S2lowTestCase
{
    use ActesSaeSendingTestData;
    use PastellConfigurationTestTrait;

    private const int ENVOYE_AU_SAE = 12;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePastell();
        $this->replaceSaeBoundariesByDoubles($this->mockPastellFactory());
    }

    protected function tearDown(): void
    {
        $this->removeSaeStorageDirectory();
        parent::tearDown();
    }

    public static function startingStatusProvider(): Generator
    {
        yield 'acquittement reçu' => [4];
        yield 'annulé' => [0];
        yield 'transmis' => [3];
        yield 'archivé par le SAE' => [13];
        yield 'déjà envoyé au SAE' => [12];
        yield 'en erreur' => [-1];
    }

    /**
     * @dataProvider startingStatusProvider
     */
    public function testSendArchiveThrowWritesStatus12WhateverTheStartingStatus(int $startingStatusId): void
    {
        $transactionId = $this->acknowledgedTransactionNowAt($startingStatusId);
        $historyBefore = $this->historyStatusesOf($transactionId);

        $before = date('Y-m-d H:i:s');
        self::getContainer()->get(ActesArchiveControler::class)->sendArchiveThrow($transactionId);
        $after = date('Y-m-d H:i:s');

        self::assertSame(self::ENVOYE_AU_SAE, $this->currentStatusColumn($transactionId));
        $history = $this->historyOf($transactionId);
        self::assertSame([...$historyBefore, self::ENVOYE_AU_SAE], array_column($history, 'status_id'));
        $written = $history[count($history) - 1];
        self::assertSame("Envoie de la transaction $transactionId à Pastell", $written['message']);
        self::assertWrittenBetween($before, $after, $written['date']);
        self::assertSame('xyzt', $this->saeTransferIdentifierOf($transactionId));
    }
}
