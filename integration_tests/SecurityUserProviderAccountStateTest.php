<?php

declare(strict_types=1);

namespace IntegrationTests;

use S2low\Enum\UserRole;
use S2low\Security\SecurityUser;
use S2low\Security\SecurityUserProvider;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

final class SecurityUserProviderAccountStateTest extends S2lowIntegrationTestCase
{
    private const int USER_SHARING_A_CERTIFICATE = 50;
    private const int AUTHORITY_OF_THE_USER = 1;
    private const string LOGIN = 'login';

    private SecurityUserProvider $provider;
    private string $certificateHash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider = self::getContainer()->get(SecurityUserProvider::class);
        $this->certificateHash = (string) $this->getSQLQuery()->queryOne(
            'SELECT certificate_hash FROM users WHERE id = ?',
            self::USER_SHARING_A_CERTIFICATE
        );
    }

    public static function disablings(): array
    {
        return [
            'compte désactivé' => ['UPDATE users SET status = 0 WHERE id = 50'],
            'collectivité désactivée' => ['UPDATE authorities SET status = 0 WHERE id = 1'],
            'groupe de la collectivité désactivé' => ['UPDATE authority_groups SET status = 0 WHERE id = 1'],
        ];
    }

    public function testAnAccountInUseIsLoadedByEveryAuthenticationPath(): void
    {
        $refreshedUser = $this->provider->refreshUser($this->provider->loadUserByIdentifier((string) self::USER_SHARING_A_CERTIFICATE));

        static::assertSame(self::USER_SHARING_A_CERTIFICATE, $refreshedUser->getId());
        static::assertContains(self::USER_SHARING_A_CERTIFICATE, $this->idsOf($this->provider->loadUsersByCertificateHash($this->certificateHash)));
        static::assertSame(self::USER_SHARING_A_CERTIFICATE, $this->provider->loadUserByCertificateAndLogin($this->certificateHash, self::LOGIN)?->getId());
        static::assertSame(
            self::USER_SHARING_A_CERTIFICATE,
            $this->provider->loadUserByCertificateAndAuthority($this->certificateHash, self::AUTHORITY_OF_THE_USER)?->getId()
        );
    }

    /**
     * @dataProvider disablings
     */
    public function testTheOpenSessionOfADisabledAccountIsNotRefreshed(string $disabling): void
    {
        $user = $this->provider->loadUserByIdentifier((string) self::USER_SHARING_A_CERTIFICATE);
        $this->getSQLQuery()->query($disabling);

        $this->expectException(UserNotFoundException::class);

        $this->provider->refreshUser($user);
    }

    /**
     * @dataProvider disablings
     */
    public function testADisabledAccountIsNotFoundByItsCertificate(string $disabling): void
    {
        $this->getSQLQuery()->query($disabling);

        static::assertNotContains(
            self::USER_SHARING_A_CERTIFICATE,
            $this->idsOf($this->provider->loadUsersByCertificateHash($this->certificateHash))
        );
    }

    /**
     * @dataProvider disablings
     */
    public function testADisabledAccountIsNotFoundByItsSharedCertificateAndLogin(string $disabling): void
    {
        $this->getSQLQuery()->query($disabling);

        static::assertNull($this->provider->loadUserByCertificateAndLogin($this->certificateHash, self::LOGIN));
    }

    /**
     * @dataProvider disablings
     */
    public function testADisabledAccountIsNotFoundByItsCertificateAndAuthority(string $disabling): void
    {
        $this->getSQLQuery()->query($disabling);

        try {
            $foundUserId = $this->provider->loadUserByCertificateAndAuthority($this->certificateHash, self::AUTHORITY_OF_THE_USER)?->getId();
        } catch (UserNotFoundException) {
            $foundUserId = null;
        }

        static::assertNotSame(self::USER_SHARING_A_CERTIFICATE, $foundUserId);
    }

    public static function disablingsOfTheAuthorityOrItsGroup(): array
    {
        return [
            'collectivité désactivée' => ['UPDATE authorities SET status = 0 WHERE id = 1'],
            'groupe de la collectivité désactivé' => ['UPDATE authority_groups SET status = 0 WHERE id = 1'],
        ];
    }

    /**
     * @dataProvider disablingsOfTheAuthorityOrItsGroup
     */
    public function testASuperAdministratorOfADisabledAuthorityOrGroupIsLoadedByEveryAuthenticationPath(string $disabling): void
    {
        $this->setUserWithRole(UserRole::SuperAdministrateur, self::USER_SHARING_A_CERTIFICATE);
        $openSession = $this->provider->loadUserByIdentifier((string) self::USER_SHARING_A_CERTIFICATE);
        $this->getSQLQuery()->query($disabling);

        static::assertSame(self::USER_SHARING_A_CERTIFICATE, $this->provider->refreshUser($openSession)->getId());
        static::assertSame(self::USER_SHARING_A_CERTIFICATE, $this->provider->loadUserByIdentifier((string) self::USER_SHARING_A_CERTIFICATE)->getId());
        static::assertSame(self::USER_SHARING_A_CERTIFICATE, $this->provider->loadUserByCertificateAndLogin($this->certificateHash, self::LOGIN)?->getId());
        static::assertSame(
            self::USER_SHARING_A_CERTIFICATE,
            $this->provider->loadUserByCertificateAndAuthority($this->certificateHash, self::AUTHORITY_OF_THE_USER)?->getId()
        );
    }

    public static function accountsOfTheSharedCertificateAfterDisabling(): array
    {
        return [
            'collectivité désactivée : restent les comptes des collectivités 2 et 3' => ['UPDATE authorities SET status = 0 WHERE id = 1', [50, 51, 52]],
            'groupe désactivé : les trois collectivités en font partie' => ['UPDATE authority_groups SET status = 0 WHERE id = 1', [50]],
        ];
    }

    /**
     * @param array<int> $expectedUserIds
     * @dataProvider accountsOfTheSharedCertificateAfterDisabling
     */
    public function testTheAccountsOfACertificateIncludeTheSuperAdministratorOfADisabledAuthorityOrGroupOnly(
        string $disabling,
        array $expectedUserIds
    ): void {
        $this->setUserWithRole(UserRole::SuperAdministrateur, self::USER_SHARING_A_CERTIFICATE);
        $this->getSQLQuery()->query($disabling);

        static::assertSame($expectedUserIds, $this->idsOf($this->provider->loadUsersByCertificateHash($this->certificateHash)));
    }

    public function testADisabledSuperAdministratorAccountIsNotLoaded(): void
    {
        $this->setUserWithRole(UserRole::SuperAdministrateur, self::USER_SHARING_A_CERTIFICATE);
        $this->getSQLQuery()->query('UPDATE users SET status = 0 WHERE id = 50');

        static::assertNotContains(
            self::USER_SHARING_A_CERTIFICATE,
            $this->idsOf($this->provider->loadUsersByCertificateHash($this->certificateHash))
        );
        static::assertNull($this->provider->loadUserByCertificateAndLogin($this->certificateHash, self::LOGIN));
        $this->expectException(UserNotFoundException::class);
        $this->provider->loadUserByIdentifier((string) self::USER_SHARING_A_CERTIFICATE);
    }

    /**
     * @param array<SecurityUser> $users
     * @return array<int>
     */
    private function idsOf(array $users): array
    {
        return array_map(static fn(SecurityUser $user): int => $user->getId(), $users);
    }
}
