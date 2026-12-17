<?php

use IntegrationTests\S2lowIntegrationTestCase;
use PHPUnit\ActesUtilitiesTestTrait;
use S2lowLegacy\Class\actes\ActesPrepareEnvoiSAE;
use S2lowLegacy\Class\actes\ActesPrepareSaeWorker;
use S2low\Enum\ActesStatus;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowLegacy\Lib\SQLQuery;
use S2lowLegacy\Model\AuthoritySQL;
use S2lowLegacy\Model\PastellProperties;

class ActesPrepareEnvoiSAETest extends S2lowIntegrationTestCase
{
    use ActesUtilitiesTestTrait;
    use PastellConfigurationTestTrait;

    /**
     * @return ActesPrepareEnvoiSAE
     */
    private function getActesPrepareEnvoiSAE()
    {
        return self::getContainer()->get(ActesPrepareEnvoiSAE::class);
    }

    /**
     * @throws Exception
     */
    public function testSetArchiveEnAttenteEnvoiSEABadState()
    {
        $transaction_id = $this->createTransaction(1);
        $result = $this->getActesPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(13, $transaction_id);
        $this->assertFalse($result);
        $this->assertEquals(
            "Impossible d'archiver une transaction qui n'est pas en état « Acquittement reçu » ou « Validé ».",
            $this->getActesPrepareEnvoiSAE()->getLastError()
        );
    }

    /**
     * @throws Exception
     */
    public function testSetArchiveEnAttenteEnvoiSAE()
    {
        $this->configurePastell();
        $transaction_id = $this->createTransaction(4);
        $result = $this->getActesPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(13, $transaction_id);
        $this->assertNotFalse($result);
    }

    /**
     * @throws Exception
     */
    public function testSetArchiveEnAttenteEnvoiSAEPastellNotConfigured()
    {
        $transaction_id = $this->createTransaction(4);
        $authoritySQL = $this->getObjectInstancier()->get(AuthoritySQL::class);

        $authoritySQL->updateSAE(1, new PastellProperties());
        $this->assertFalse(
            $this->getActesPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(13, $transaction_id)
        );

        $this->assertEquals(
            "La collectivité n'a pas de Pastell configuré",
            $this->getActesPrepareEnvoiSAE()->getLastError()
        );
    }

    /**
     * @throws Exception
     */
    public function testAccesRefuse()
    {
        $transaction_id = $this->createTransaction(4);
        $result = $this->getActesPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(53, $transaction_id);
        $this->assertFalse($result);
        $this->assertEquals("Accès interdit", $this->getActesPrepareEnvoiSAE()->getLastError());
    }

    public function testWorkerPreparesTheTransactionOfItsAuthorWithoutAConnectedUser(): void
    {
        $this->configurePastell();
        $transaction_id = $this->createTransaction(4);
        self::getContainer()->get('security.token_storage')->setToken(null);

        self::getContainer()->get(ActesPrepareSaeWorker::class)->work($transaction_id);

        $this->assertSame(
            ActesStatus::EN_ATTENTE_DE_TRANSMISSION_SAE->value,
            $this->getActesTransactionsSQL()->getInfo($transaction_id)['last_status_id']
        );
    }

    public function testAllowsTheAuthorWhoseRoleIsNotRecognised(): void
    {
        $this->configurePastell();
        $transaction_id = $this->createTransaction(4);
        self::getContainer()->get(SQLQuery::class)->query("UPDATE users SET role = 'XXX' WHERE id = 13");

        $result = $this->getActesPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(13, $transaction_id);

        $this->assertNotFalse($result);
    }

    public function testRefusesAnotherUserWithoutAConnectedUser(): void
    {
        $this->configurePastell();
        $transaction_id = $this->createTransaction(4);
        self::getContainer()->get('security.token_storage')->setToken(null);

        $result = $this->getActesPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(53, $transaction_id);

        $this->assertFalse($result);
        $this->assertSame("Accès interdit", $this->getActesPrepareEnvoiSAE()->getLastError());
    }

    public static function requestersUnknownToTheRule(): iterable
    {
        yield 'sans identifiant' => [null];
        yield 'identifiant nul' => [0];
        yield 'utilisateur inconnu' => [2147483000];
    }

    /**
     * @dataProvider requestersUnknownToTheRule
     */
    public function testRefusesARequesterWhoIsNotAUser(?int $requesterId): void
    {
        $this->configurePastell();
        $transaction_id = $this->createTransaction(4);

        $result = $this->getActesPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA($requesterId, $transaction_id);

        $this->assertFalse($result);
        $this->assertSame("Accès interdit", $this->getActesPrepareEnvoiSAE()->getLastError());
    }

    public function testRefusesAnotherUserWhoseRoleIsNotRecognised(): void
    {
        $this->configurePastell();
        $transaction_id = $this->createTransaction(4);
        self::getContainer()->get(SQLQuery::class)->query("UPDATE users SET role = 'XXX' WHERE id = 53");

        $result = $this->getActesPrepareEnvoiSAE()->setArchiveEnAttenteEnvoiSEA(53, $transaction_id);

        $this->assertFalse($result);
        $this->assertStringStartsWith('Rôle XXX inconnu', $this->getActesPrepareEnvoiSAE()->getLastError());
    }

    public function getActesTransactionsSQL(): \S2lowLegacy\Class\actes\ActesTransactionsSQL
    {
        return self::getContainer()->get(ActesTransactionsSQL::class);
    }

    public function getObjectInstancier()
    {
        return self::getContainer();
    }
}
