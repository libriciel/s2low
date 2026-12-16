<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use Exception;
use Generator;
use PastellConfigurationTestTrait;
use S2low\DTO\SAEStateTransitionRequest;
use S2low\Services\Actes\ActesSAEStateTransitionner;
use S2lowLegacy\Class\actes\ActesPrepareEnvoiSAE;
use S2lowLegacy\Controller\ActesSAEController;
use S2lowLegacy\Lib\ObjectInstancier;
use S2lowTestCase;

final class ActesStatusTransitionRulesTest extends S2lowTestCase
{
    use ActesStatusTestData;
    use PastellConfigurationTestTrait;

    private const array ALL_STATUSES = [-1, 0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22];
    private const int EN_ATTENTE_DE_TRANSMISSION_AU_SAE = 19;
    private const int TRANSMISSION_D_ACTE = 1;
    private const int COURRIER_SIMPLE = 2;
    private const int ACQUITTEMENT_RECU = 4;
    private const int ENVOYE_AU_SAE = 12;
    private const int OTHER_AUTHORITY_ID = 2;
    private const int UNKNOWN_TRANSACTION_ID = 2147483000;
    private const string ACCEPTED = 'acceptée';

    public static function everyStatusProvider(): Generator
    {
        foreach (self::ALL_STATUSES as $statusId) {
            yield "statut $statusId" => [$statusId];
        }
    }

    public function testActesSaeControllerAllowsManualChangesOnlyFromFourSaeStatuses(): void
    {
        $controller = new ActesSAEController(new ObjectInstancier(self::getContainer()));

        $possibleActions = [];
        foreach (self::ALL_STATUSES as $statusId) {
            $possibleActions[$statusId] = $controller->getActionPossible($statusId);
        }

        self::assertSame(
            array_replace(
                array_fill_keys(self::ALL_STATUSES, []),
                [
                    12 => [19, 13, 20],
                    14 => [19, 13, 12],
                    19 => [20, 13],
                    20 => [19, 13],
                ]
            ),
            $possibleActions
        );
    }

    /**
     * @dataProvider everyStatusProvider
     */
    public function testSaeStateTransitionnerAcceptsFrom4_5_12_14To12_13_14_19ExceptTheSameStatus(int $startingStatusId): void
    {
        $outcomes = [];
        foreach (self::ALL_STATUSES as $targetStatusId) {
            $outcomes[$targetStatusId] = $this->outcomeOfSaeStateTransition($startingStatusId, $targetStatusId);
        }

        self::assertSame($this->expectedSaeStateTransitionOutcomes($startingStatusId), $outcomes);
    }

    private function outcomeOfSaeStateTransition(int $startingStatusId, int $targetStatusId): string
    {
        $transactionId = $this->insertTransaction($startingStatusId);
        try {
            self::getContainer()->get(ActesSAEStateTransitionner::class)
                ->do(new SAEStateTransitionRequest($transactionId, $targetStatusId), 1);
        } catch (Exception $exception) {
            self::assertSame($startingStatusId, $this->currentStatusColumn($transactionId));
            self::assertSame([], $this->historyOf($transactionId));

            return $exception->getMessage();
        }
        self::assertSame($targetStatusId, $this->currentStatusColumn($transactionId));
        self::assertSame("Modification par l'API manage_actes_sae_status", $this->historyOf($transactionId)[0]['message']);

        return self::ACCEPTED;
    }

    /**
     * @return array<int, string>
     */
    private function expectedSaeStateTransitionOutcomes(int $startingStatusId): array
    {
        $outcomes = [];
        foreach (self::ALL_STATUSES as $targetStatusId) {
            $outcomes[$targetStatusId] = match (true) {
                !in_array($startingStatusId, [4, 5, 12, 14], true) => "Transition depuis le statut $startingStatusId impossible",
                !in_array($targetStatusId, [12, 13, 14, 19], true) => "Transition vers le statut $targetStatusId impossible",
                $targetStatusId === $startingStatusId => "Transition entre deux status identiques ($targetStatusId) impossible",
                default => self::ACCEPTED,
            };
        }

        return $outcomes;
    }

    public function testSaeStateTransitionnerRefusesATransactionOfAnotherAuthority(): void
    {
        $transactionId = $this->insertTransaction(self::ACQUITTEMENT_RECU);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Mauvaise collectivite');

        self::getContainer()->get(ActesSAEStateTransitionner::class)
            ->do(new SAEStateTransitionRequest($transactionId, self::ENVOYE_AU_SAE), self::OTHER_AUTHORITY_ID);
    }

    public function testSaeStateTransitionnerRefusesAnUnknownTransaction(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Transaction ' . self::UNKNOWN_TRANSACTION_ID . ' non existante');

        self::getContainer()->get(ActesSAEStateTransitionner::class)
            ->do(new SAEStateTransitionRequest(self::UNKNOWN_TRANSACTION_ID, self::ENVOYE_AU_SAE), 1);
    }

    /**
     * @dataProvider everyStatusProvider
     */
    public function testPrepareEnvoiSaeAcceptsOnlyStatuses4_5_14And20(int $startingStatusId): void
    {
        $this->configurePastell();
        $transactionId = $this->insertTransaction($startingStatusId, self::TRANSMISSION_D_ACTE);
        $prepareEnvoiSAE = self::getContainer()->get(ActesPrepareEnvoiSAE::class);

        $result = $prepareEnvoiSAE->setArchiveEnAttenteEnvoiSEA(13, $transactionId, false);

        if (in_array($startingStatusId, [4, 5, 14, 20], true)) {
            self::assertSame($this->historyOf($transactionId)[0]['id'], $result);
            self::assertSame(self::EN_ATTENTE_DE_TRANSMISSION_AU_SAE, $this->currentStatusColumn($transactionId));
            self::assertSame("En attente de l'envoi au SAE", $this->historyOf($transactionId)[0]['message']);

            return;
        }
        self::assertFalse($result);
        self::assertSame(
            "Impossible d'archiver une transaction qui n'est pas en état « Acquittement reçu » ou « Validé ».",
            $prepareEnvoiSAE->getLastError()
        );
        self::assertSame($startingStatusId, $this->currentStatusColumn($transactionId));
        self::assertSame([], $this->historyOf($transactionId));
    }

    public function testPrepareEnvoiSaeRefusesATransactionThatIsNotAnActeTransmission(): void
    {
        $this->configurePastell();
        $transactionId = $this->insertTransaction(self::ACQUITTEMENT_RECU, self::COURRIER_SIMPLE);
        $prepareEnvoiSAE = self::getContainer()->get(ActesPrepareEnvoiSAE::class);

        self::assertFalse($prepareEnvoiSAE->setArchiveEnAttenteEnvoiSEA(13, $transactionId, false));
        self::assertSame(self::ACQUITTEMENT_RECU, $this->currentStatusColumn($transactionId));
    }
}
