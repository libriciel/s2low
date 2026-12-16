<?php

declare(strict_types=1);

use Psr\Log\LoggerInterface;
use S2lowLegacy\Class\helios\HeliosVerificationSaeWorker;
use S2lowLegacy\Class\PastellWrapper;
use S2lowLegacy\Class\PastellWrapperFactory;

final class HeliosVerificationSaeWorkerTest extends S2lowTestCase
{
    use PastellConfigurationTestTrait;

    private const int INFORMATION_DISPONIBLE = 8;
    private const int ENVOYE_AU_SAE = 9;
    private const int ERREUR_LORS_DE_L_ENVOI_SAE = 20;
    private const string SIXTEEN_DAYS_AGO = '-16 days';
    private const string FOURTEEN_DAYS_AGO = '-14 days';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePastell();
        self::getContainer()->set(LoggerInterface::class, $this->logger);
    }

    public function testSelectsTransactionsSentToSaeWhoseInformationIsAvailableForMoreThan15Days(): void
    {
        $sentToSae = $this->insertTransaction(4300, self::ENVOYE_AU_SAE, self::SIXTEEN_DAYS_AGO);
        $this->insertTransaction(4301, self::ENVOYE_AU_SAE, self::FOURTEEN_DAYS_AGO);
        $this->insertTransaction(4302, self::INFORMATION_DISPONIBLE, self::SIXTEEN_DAYS_AGO);
        $this->insertTransaction(4303, self::ERREUR_LORS_DE_L_ENVOI_SAE, self::SIXTEEN_DAYS_AGO);

        $ids = $this->worker()->getAllId();

        self::assertSame([$sentToSae], $ids);
    }

    public function testWorkWritesTheStatusGivenByTheSaeVerification(): void
    {
        $transactionId = $this->insertTransaction(4300, self::ENVOYE_AU_SAE, self::SIXTEEN_DAYS_AGO);
        $pastell = $this->createMock(PastellWrapper::class);
        $pastell->method('getInfo')->willReturn(['last_action' => ['action' => 'fatal-error'], 'data' => []]);
        $pastellFactory = $this->createMock(PastellWrapperFactory::class);
        $pastellFactory->method('getNewInstance')->willReturn($pastell);
        self::getContainer()->set(PastellWrapperFactory::class, $pastellFactory);

        $this->worker()->work($transactionId);

        self::assertSame(
            self::ERREUR_LORS_DE_L_ENVOI_SAE,
            $this->getSQLQuery()->queryOne('SELECT last_status_id FROM helios_transactions WHERE id = ?', $transactionId)
        );
    }

    private function worker(): HeliosVerificationSaeWorker
    {
        return self::getContainer()->get(HeliosVerificationSaeWorker::class);
    }

    private function insertTransaction(int $id, int $lastStatus, string $informationAvailableSince): int
    {
        $this->getSQLQuery()->query(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, file_size, siren, sha1, submission_date, last_status_id, sae_transfer_identifier)'
            . " VALUES (?, 13, 1, 'pes.xml', 10, '123456789', 'sha1', '2020-01-01 10:00:00+01', ?, 'document-pastell')",
            $id,
            $lastStatus
        );
        $this->getSQLQuery()->query(
            "INSERT INTO helios_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, ?, ?, 'Information disponible')",
            $id,
            self::INFORMATION_DISPONIBLE,
            date('Y-m-d H:i:s', strtotime($informationAvailableSince))
        );
        return $id;
    }
}
