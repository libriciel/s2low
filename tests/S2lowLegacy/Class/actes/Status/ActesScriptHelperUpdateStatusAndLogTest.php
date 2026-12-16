<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use Generator;
use S2lowLegacy\Class\actes\ActesScriptHelper;
use S2lowTestCase;

final class ActesScriptHelperUpdateStatusAndLogTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int DOCUMENT_RECU = 7;
    private const int ACQUITTEMENT_ENVOYE = 8;
    private const int ENVOYE_AU_SAE = 12;
    private const int DEMANDE_DE_PIECES_COMPLEMENTAIRES = 3;

    private function actesScriptHelper(): ActesScriptHelper
    {
        return self::getContainer()->get(ActesScriptHelper::class);
    }

    /**
     * @return list<string>
     */
    private function logMessagesOfUser13(): array
    {
        return $this->connection()->fetchFirstColumn(
            "SELECT message FROM logs WHERE user_id = 13 AND module = 'actes' ORDER BY id"
        );
    }

    private function expectedLogMessage(int $transactionId, string $statusName): string
    {
        return sprintf(
            "[%s] Transaction 034-000000000-20200309-2020-001-DE (%d) : passage à l'état %s. Numéro SIREN de la collectivité : 000000000. Type de transaction: 3",
            self::getContainer()->getParameter('app.actes_appli_trigramme'),
            $transactionId,
            $statusName
        );
    }

    public function testWritesTheStatusAndOneLogEntryForEachTransaction(): void
    {
        $firstId = $this->insertTransaction(self::DOCUMENT_RECU, self::DEMANDE_DE_PIECES_COMPLEMENTAIRES);
        $secondId = $this->insertTransaction(self::DOCUMENT_RECU, self::DEMANDE_DE_PIECES_COMPLEMENTAIRES);
        $logCountBefore = count($this->logMessagesOfUser13());

        $this->actesScriptHelper()->updateStatusAndLog([$firstId, $secondId], self::ACQUITTEMENT_ENVOYE, 'Acquittement envoyé', 'flux');

        foreach ([$firstId, $secondId] as $transactionId) {
            $history = $this->historyOf($transactionId);
            self::assertSame([self::ACQUITTEMENT_ENVOYE], array_column($history, 'status_id'));
            self::assertSame('Acquittement envoyé', $history[0]['message']);
            self::assertSame('flux', $history[0]['flux_retour']);
            self::assertSame(self::ACQUITTEMENT_ENVOYE, $this->currentStatusColumn($transactionId));
        }
        self::assertSame(
            [
                $this->expectedLogMessage($firstId, 'acquittement envoyé'),
                $this->expectedLogMessage($secondId, 'acquittement envoyé'),
            ],
            array_slice($this->logMessagesOfUser13(), $logCountBefore)
        );
    }

    public function testDoesNothingForAnEmptyList(): void
    {
        $logCountBefore = count($this->logMessagesOfUser13());

        $this->actesScriptHelper()->updateStatusAndLog([], self::ACQUITTEMENT_ENVOYE, 'Acquittement envoyé');

        self::assertCount($logCountBefore, $this->logMessagesOfUser13());
    }

    public function testWritesTheStatusThenLogsAnEmptyStateNameWithAWarningForAStatusWithoutName(): void
    {
        $transactionId = $this->insertTransaction(self::DOCUMENT_RECU, self::DEMANDE_DE_PIECES_COMPLEMENTAIRES);
        $logCountBefore = count($this->logMessagesOfUser13());
        $warnings = [];

        self::callCollectingWarnings(
            fn(): mixed => $this->actesScriptHelper()->updateStatusAndLog([$transactionId], self::ENVOYE_AU_SAE, 'SAE'),
            $warnings
        );

        self::assertSame(['Undefined array key 12'], $warnings);
        self::assertSame(self::ENVOYE_AU_SAE, $this->currentStatusColumn($transactionId));
        self::assertSame(
            [$this->expectedLogMessage($transactionId, '')],
            array_slice($this->logMessagesOfUser13(), $logCountBefore)
        );
    }

    public static function namedStatusProvider(): Generator
    {
        yield [-1, 'erreur'];
        yield [0, 'annulé'];
        yield [1, 'posté'];
        yield [2, 'en attente'];
        yield [3, 'transmis'];
        yield [4, 'acquittement reçu'];
        yield [7, 'document reçu'];
        yield [8, 'acquittement envoyé'];
        yield [21, "document reçu (pas d'AR)"];
    }

    /**
     * @dataProvider namedStatusProvider
     */
    public function testGetStatusNameKnowsNineStatuses(int $statusId, string $expectedName): void
    {
        self::assertSame($expectedName, $this->actesScriptHelper()->getStatusName($statusId));
    }

    public static function unnamedStatusProvider(): Generator
    {
        foreach ([5, 6, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 22] as $statusId) {
            yield [$statusId];
        }
    }

    /**
     * @dataProvider unnamedStatusProvider
     */
    public function testGetStatusNameHasNoNameForTheOtherStatuses(int $statusId): void
    {
        $warnings = [];

        $name = self::callCollectingWarnings(fn(): mixed => $this->actesScriptHelper()->getStatusName($statusId), $warnings);

        self::assertNull($name);
        self::assertSame(["Undefined array key $statusId"], $warnings);
    }
}
