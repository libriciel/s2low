<?php

use Monolog\Level;
use S2low\Enum\HeliosStatus;
use S2low\Repository\HeliosTransactionRepository;
use S2low\Repository\UserRepository;
use S2low\Security\Voter\ArchiveSendingRule;
use S2lowLegacy\Class\helios\HeliosPrepareEnvoiSAE;
use S2lowLegacy\Class\helios\PesAllerRetriever;
use S2lowLegacy\Model\AuthoritySQL;
use S2lowLegacy\Model\HeliosTransactionsSQL;

class HeliosPrepareEnvoiSAETest extends S2lowTestCase
{
    use HeliosUtilitiesTestTrait;
    use PastellConfigurationTestTrait;

    public function getHeliosTransactionsSQL(): HeliosTransactionsSQL
    {
        return $this->getObjectInstancier()->get(HeliosTransactionsSQL::class);
    }

    private function getHeliosPrepareEnvoiSAE(): HeliosPrepareEnvoiSAE
    {
        return new HeliosPrepareEnvoiSAE(
            self::getContainer()->get(PesAllerRetriever::class),
            $this->logger,
            self::getContainer()->get(UserRepository::class),
            self::getContainer()->get(AuthoritySQL::class),
            self::getContainer()->get(HeliosTransactionsSQL::class),
            new ArchiveSendingRule(),
            self::getContainer()->get(HeliosTransactionRepository::class),
        );
    }

    private function getHeliosTransactionSQL()
    {
        return $this->getObjectInstancier()->get(HeliosTransactionsSQL::class);
    }

    public function testSetArchiveEnAttenteEnvoiSEA()
    {
        $this->configurePastell();
        $transaction_id = $this->createTransaction();
        $this->assertTrue(
            $this->getHeliosPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(13, $transaction_id)
        );
        $this->assertEquals(
            HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
            $this->getHeliosTransactionSQL()->getLastStatusInfo($transaction_id)['status_id']
        );

        $this->assertTrue(
            $this->testHandler->hasRecord(
                "La transaction $transaction_id passe en attente de transmission au SAE",
                Level::Info
            )
        );
    }

    public function testSetArchiveEnAttenteEnvoiSAEBadState()
    {
        $transaction_id = $this->createTransaction();
        $this->getHeliosTransactionSQL()->updateStatus($transaction_id, 1, "n'importe quoi");
        $this->assertFalse(
            $this->getHeliosPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(11, $transaction_id)
        );
        $this->assertEquals(
            HeliosStatus::POSTE->value,
            $this->getHeliosTransactionSQL()->getLastStatusInfo($transaction_id)['status_id']
        );
        $this->assertTrue(
            $this->testHandler->hasRecord(
                "Impossible d'archiver une transaction qui n'est pas en état « Information disponible », « acquitté » ou « refusé ».",
                Level::Error
            )
        );
    }

    public function testSetArchiveEnAttenteEnvoiSAEBadTransaction()
    {
        $this->assertFalse(
            $this->getHeliosPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(113, 12)
        );

        $this->assertTrue(
            $this->testHandler->hasRecord(
                "La transaction 12 n'existe pas",
                Level::Error
            )
        );
    }

    public function testSetArchiveEnAttenteEnvoieSAEBadUser()
    {
        $transaction_id = $this->createTransaction();
        $this->assertFalse(
            $this->getHeliosPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(3, $transaction_id)
        );
        $this->assertTrue(
            $this->testHandler->hasRecord(
                "Accès interdit",
                Level::Error
            )
        );
    }

    /**
     * @dataProvider requestersAllowedToArchive
     */
    public function testAllowsTheArchivingRequestOfASuperAdminOrOfAnAdminOfTheTransactionAuthority(int $requesterId): void
    {
        $this->configurePastell();
        $transactionId = $this->createTransaction();

        $isPutOnHold = $this->getHeliosPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA($requesterId, $transactionId);

        static::assertTrue($isPutOnHold);
    }

    public static function requestersAllowedToArchive(): iterable
    {
        yield 'super administrateur' => [1];
        yield 'administrateur de la collectivité de la transaction' => [2];
    }

    /**
     * @dataProvider requestersForbiddenToArchive
     */
    public function testRefusesTheArchivingRequestOfAnyoneElse(int $requesterId): void
    {
        $this->configurePastell();
        $transactionId = $this->createTransaction();

        $isPutOnHold = $this->getHeliosPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA($requesterId, $transactionId);

        static::assertFalse($isPutOnHold);
    }

    public static function requestersForbiddenToArchive(): iterable
    {
        yield 'administrateur d\'une autre collectivité' => [3];
        yield 'utilisateur de la collectivité de la transaction' => [5];
        yield 'utilisateur inconnu' => [999];
    }

    public function testRefusesTheArchivingRequestOfAUserWhoseRoleIsNotRecognised(): void
    {
        $this->configurePastell();
        $transactionId = $this->createTransaction();
        $this->getSQLQuery()->query("UPDATE users SET role = 'XXX' WHERE id = 2");

        $heliosPrepareEnvoiSAE = $this->getHeliosPrepareEnvoiSAE();

        $isPutOnHold = $heliosPrepareEnvoiSAE->setArchiveEnAttenteEnvoiSEA(2, $transactionId);

        static::assertFalse($isPutOnHold);
        static::assertStringStartsWith('Rôle XXX inconnu', $heliosPrepareEnvoiSAE->getLastError());
    }

    public function testsetArchiveEnAttenteEnvoiSEAManuellement()
    {
        $this->configurePastell();
        $transaction_id = $this->createTransaction();
        $this->getHeliosTransactionSQL()->updateStatus(
            $transaction_id,
            HeliosStatus::INFORMATION_DISPONIBLE->value,
            "n'importe quoi"
        );

        $this->getHeliosPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEAManuellement(1, -1);

        $this->assertTrue(
            $this->testHandler->hasRecord(
                "La transaction $transaction_id passe en attente de transmission au SAE",
                Level::Info
            )
        );
    }
}
