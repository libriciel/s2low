<?php

declare(strict_types=1);

namespace IntegrationTests\EndpointActeAPI;

use IntegrationTests\S2lowIntegrationTestCase;
use PHPUnit\ActesUtilitiesTestTrait;
use S2low\Enum\UserRole;
use S2lowLegacy\Class\actes\ActesStatusSQL;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;

class TransactionReadAccessTest extends S2lowIntegrationTestCase
{
    use ActesUtilitiesTestTrait;

    private const AUTHORITY_ID = 1;
    private const OTHER_AUTHORITY_ID = 2;
    private const LOGGED_USER_ID = 13;
    private const OWNER_ID = 8;
    private const ACCESS_DENIED = "KO\nAccès refusé";

    private ActesTransactionsSQL $actesTransactionsSQL;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actesTransactionsSQL = new ActesTransactionsSQL($this->getSQLQuery());
    }

    protected function getActesTransactionsSQL(): ActesTransactionsSQL
    {
        return $this->actesTransactionsSQL;
    }

    public function endpointProvider(): iterable
    {
        yield 'files list' => ['actes_transac_get_files_list.php', 'PDFTest.pdf'];
        yield 'status' => ['actes_transac_get_status.php', "OK\n4\n"];
        yield 'stamped file' => ['actes_transac_get_tampon.php', '&tampon=true'];
    }

    /**
     * @dataProvider endpointProvider
     */
    public function testServiceColleagueCanRead(string $script, string $expected): void
    {
        $this->setUserWithRole(UserRole::Utilisateur);
        $serviceId = $this->createService('Service A');
        $this->addUserToService(self::OWNER_ID, $serviceId);
        $this->addUserToService(self::LOGGED_USER_ID, $serviceId);

        $content = $this->requestTransactionOfOwner($script);

        static::assertStringContainsString($expected, $content);
        static::assertStringNotContainsString(self::ACCESS_DENIED, $content);
    }

    /**
     * @dataProvider endpointProvider
     */
    public function testUserOfAnotherServiceIsRefused(string $script, string $expected): void
    {
        $this->setUserWithRole(UserRole::Utilisateur);
        $this->addUserToService(self::OWNER_ID, $this->createService('Service A'));
        $this->addUserToService(self::LOGGED_USER_ID, $this->createService('Service B'));

        $content = $this->requestTransactionOfOwner($script);

        static::assertStringContainsString(self::ACCESS_DENIED, $content);
        static::assertStringNotContainsString($expected, $content);
    }

    /**
     * @dataProvider endpointProvider
     */
    public function testArchivistOfTheAuthorityCanRead(string $script, string $expected): void
    {
        $this->setUserWithRole(UserRole::Archiviste);

        $content = $this->requestTransactionOfOwner($script);

        static::assertStringContainsString($expected, $content);
        static::assertStringNotContainsString(self::ACCESS_DENIED, $content);
    }

    /**
     * @dataProvider endpointProvider
     */
    public function testArchivistOfAnotherAuthorityIsRefused(string $script, string $expected): void
    {
        $this->setUserWithRole(UserRole::Archiviste);
        $this->setUserAuthority(self::OTHER_AUTHORITY_ID);
        $this->getSQLQuery()->query(
            'INSERT INTO modules_authorities(id, module_id, authority_id) VALUES (100, 1, ?)',
            self::OTHER_AUTHORITY_ID
        );

        $content = $this->requestTransactionOfOwner($script);

        static::assertStringContainsString(self::ACCESS_DENIED, $content);
        static::assertStringNotContainsString($expected, $content);
    }

    private function requestTransactionOfOwner(string $script): string
    {
        $transactionId = $this->createTransaction(
            ActesStatusSQL::STATUS_ACQUITTEMENT_RECU,
            userId: self::OWNER_ID
        );
        $this->createActeIncludedFiles($transactionId);
        // The fixture trait always creates the envelope for user 13
        $this->getSQLQuery()->query(
            'UPDATE actes_envelopes SET user_id = ? WHERE id = (SELECT envelope_id FROM actes_transactions WHERE id = ?)',
            self::OWNER_ID,
            $transactionId
        );

        $_GET['transaction'] = $transactionId;
        $this->client->request('GET', "/modules/actes/$script", ['transaction' => $transactionId]);

        return $this->client->getResponse()->getContent();
    }

    private function createService(string $name): int
    {
        return (int)$this->getSQLQuery()->queryOne(
            'INSERT INTO service_user(name, authority_id) VALUES (?, ?) RETURNING id',
            $name,
            self::AUTHORITY_ID
        );
    }

    private function addUserToService(int $userId, int $serviceId): void
    {
        $this->getSQLQuery()->query(
            'INSERT INTO service_user_content(id_user, id_service) VALUES (?, ?)',
            $userId,
            $serviceId
        );
    }
}
