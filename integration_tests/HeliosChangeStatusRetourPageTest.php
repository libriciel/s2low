<?php

declare(strict_types=1);

namespace IntegrationTests;

use HeliosUtilitiesTestTrait;
use S2low\Enum\UserRole;
use S2low\Repository\HeliosTransactionRepository;
use S2low\Services\Helios\HeliosStatusChange;
use S2lowLegacy\Model\HeliosRetourSQL;
use S2lowLegacy\Model\HeliosTransactionsSQL;

final class HeliosChangeStatusRetourPageTest extends S2lowIntegrationTestCase
{
    use HeliosUtilitiesTestTrait;

    private const string PAGE = '/modules/helios/helios_change_status_retour.php';
    private const int AUTHORITY_OF_THE_USER = 1;
    private const int OTHER_AUTHORITY = 2;
    private const int UNKNOWN_RETOUR_ID = 999999;

    private HeliosTransactionsSQL $heliosTransactionsSQL;

    protected function setUp(): void
    {
        parent::setUp();
        $this->heliosTransactionsSQL = new HeliosTransactionsSQL(
            $this->getSQLQuery(),
            new HeliosStatusChange($this->getSQLQuery()->getConnection()),
            new HeliosTransactionRepository($this->getSQLQuery()->getConnection())
        );
        $this->setUserWithRole(UserRole::Utilisateur);
    }

    public function getHeliosTransactionsSQL(): HeliosTransactionsSQL
    {
        return $this->heliosTransactionsSQL;
    }

    public function testMarksAsReadAReturnOfTheAuthorityOfTheUser(): void
    {
        $retourId = (int) $this->addPESRetourToCollectivite(self::AUTHORITY_OF_THE_USER, 'retour.xml');

        $this->requestMarkAsRead($retourId);

        static::assertSame("Changement d'état effectué avec succès", $_SESSION['error']);
        static::assertSame(HeliosRetourSQL::STATUS_LU, $this->statusOf($retourId));
    }

    public function testRefusesToMarkAsReadAReturnOfAnotherAuthority(): void
    {
        $retourId = (int) $this->addPESRetourToCollectivite(self::OTHER_AUTHORITY, 'retour.xml');

        $this->requestMarkAsRead($retourId);

        static::assertSame('Accès refusé', $_SESSION['error']);
        static::assertSame(HeliosRetourSQL::STATUS_NON_LU, $this->statusOf($retourId));
    }

    public function testRefusesToMarkAsReadAnUnknownReturn(): void
    {
        $this->requestMarkAsRead(self::UNKNOWN_RETOUR_ID);

        static::assertSame('Accès refusé', $_SESSION['error']);
    }

    private function requestMarkAsRead(int $retourId): void
    {
        $_GET['id'] = (string) $retourId;
        $this->client->request('GET', self::PAGE, ['id' => $retourId]);
    }

    private function statusOf(int $retourId): int
    {
        return (int) $this->getSQLQuery()->queryOne('SELECT status FROM helios_retour WHERE id = ?', $retourId);
    }
}
