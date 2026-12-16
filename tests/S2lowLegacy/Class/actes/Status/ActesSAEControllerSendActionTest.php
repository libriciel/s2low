<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use IntegrationTests\S2lowIntegrationTestCase;
use PastellConfigurationTestTrait;
use S2low\Enum\UserRole;
use S2lowLegacy\Controller\ActesSAEController;
use S2lowLegacy\Lib\Environnement;
use S2lowLegacy\Lib\RedirectException;
use Symfony\Component\DependencyInjection\ContainerInterface;

final class ActesSAEControllerSendActionTest extends S2lowIntegrationTestCase
{
    use ActesSaeSendingTestData;
    use PastellConfigurationTestTrait;

    private const int ARCHIVE_PAR_LE_SAE = 13;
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

    public function getObjectInstancier(): ContainerInterface
    {
        return self::getContainer();
    }

    private function sendActionAs(UserRole $role, int $transactionId): RedirectException
    {
        $this->setUserWithRole($role);
        $controller = self::getContainer()->get(ActesSAEController::class);
        $controller->verifUser();
        $controller->getRecuperateurPost()->set('transaction_id', $transactionId);
        try {
            $controller->sendAction();
        } catch (RedirectException $redirect) {
            return $redirect;
        }
        self::fail("sendAction aurait dû rediriger");
    }

    public function testSuperAdminSendsATransactionAlreadyArchivedAndStatus12IsWritten(): void
    {
        $transactionId = $this->acknowledgedTransactionNowAt(self::ARCHIVE_PAR_LE_SAE);

        $redirect = $this->sendActionAs(UserRole::SuperAdministrateur, $transactionId);

        self::assertSame("Redirect to /modules/actes/actes_transac_show.php?id=$transactionId with message : ", $redirect->getMessage());
        self::assertSame(
            'La transaction a été envoyé au SAE',
            self::getContainer()->get(Environnement::class)->session()->get('error')
        );
        self::assertSame(self::ENVOYE_AU_SAE, $this->currentStatusColumn($transactionId));
        $history = $this->historyOf($transactionId);
        self::assertSame([1, 4, self::ARCHIVE_PAR_LE_SAE, self::ENVOYE_AU_SAE], array_column($history, 'status_id'));
        self::assertSame("Envoie de la transaction $transactionId à Pastell", $history[3]['message']);
        self::assertSame('xyzt', $this->saeTransferIdentifierOf($transactionId));
    }

    public function testAuthorityAdministratorIsRefusedAndNothingIsWritten(): void
    {
        $transactionId = $this->acknowledgedTransactionNowAt(self::ARCHIVE_PAR_LE_SAE);

        $redirect = $this->sendActionAs(UserRole::AdministrateurCollectivite, $transactionId);

        self::assertSame('Redirect to ' . WEBSITE_SSL . ' with message : Accès refusé', $redirect->getMessage());
        self::assertSame(self::ARCHIVE_PAR_LE_SAE, $this->currentStatusColumn($transactionId));
        self::assertSame([1, 4, self::ARCHIVE_PAR_LE_SAE], $this->historyStatusesOf($transactionId));
    }
}
