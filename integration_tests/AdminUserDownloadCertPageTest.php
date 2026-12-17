<?php

declare(strict_types=1);

namespace IntegrationTests;

use S2low\Enum\UserRole;

final class AdminUserDownloadCertPageTest extends S2lowIntegrationTestCase
{
    private const string PAGE = '/admin/users/admin_user_download_cert.php';
    private const int USER_OF_THE_SAME_AUTHORITY = 50;
    private const int USER_OF_ANOTHER_AUTHORITY = 51;
    private const int UNKNOWN_USER = 999999;

    public function testAnAuthorityAdminIsNotRefusedTheCertificateOfAUserOfItsAuthority(): void
    {
        $this->setUserWithRole(UserRole::AdministrateurCollectivite);

        $this->requestCertificateOf(self::USER_OF_THE_SAME_AUTHORITY);

        static::assertArrayNotHasKey('error', $_SESSION);
    }

    public function testAnAuthorityAdminIsRefusedTheCertificateOfAUserOfAnotherAuthority(): void
    {
        $this->setUserWithRole(UserRole::AdministrateurCollectivite);

        $this->requestCertificateOf(self::USER_OF_ANOTHER_AUTHORITY);

        static::assertSame('Accès refusé', $_SESSION['error'] ?? null);
    }

    public function testTheSuperAdminIsRefusedTheCertificateOfAnUnknownUser(): void
    {
        $this->setUserWithRole(UserRole::SuperAdministrateur);

        $this->requestCertificateOf(self::UNKNOWN_USER);

        static::assertSame('Accès refusé', $_SESSION['error'] ?? null);
    }

    private function requestCertificateOf(int $userId): void
    {
        $_GET['id'] = (string) $userId;
        $this->client->request('GET', self::PAGE, ['id' => $userId]);
    }
}
