<?php

declare(strict_types=1);

namespace IntegrationTests\Characterization;

use IntegrationTests\S2lowIntegrationTestCase;
use S2low\Enum\UserRole;
use Symfony\Component\DomCrawler\Crawler;

final class AdminUsersConsultationTest extends S2lowIntegrationTestCase
{
    private const string USERS_PAGE = '/admin/users/admin_users.php';
    private const string USER_EDIT_PAGE = '/admin/users/admin_user_edit.php';
    private const string USER_DETAIL_PAGE = '/admin/users/admin_user_detail.php';
    private const string USERS_SHARING_A_CERTIFICATE_PAGE = '/admin/users/admin_user_list.php';
    private const string ROLES_PAGE = '/admin/users/admin_users_role.php';

    private const int USER_OF_THE_AUTHORITY = 8;
    private const int UNKNOWN_USER = 999;
    private const string REFUSAL_WITH_ACUTE_ACCENT = 'Accés refusé';
    private const string REFUSAL = 'Accès refusé';
    private const array DETAIL_OF_THE_USER = [
        'name' => 'Georges',
        'givenname' => 'Gérard',
        'login' => '',
        'email' => 'eric+8@sigmalis.com',
        'telephone' => '',
        'status' => 1,
        'authority_id' => 1,
        'authority_group_id' => '',
        'role' => 'USER',
        'certificate' => '',
        'module' => [1 => '', 2 => 'RW', 3 => ''],
        'other_id' => [self::USER_OF_THE_AUTHORITY],
    ];

    /**
     * @dataProvider titlesOfTheUsersPageByAdministratorRole
     */
    public function testAnAdministratorListsTheUsersItManages(UserRole $role, string $expectedTitle): void
    {
        $this->setUserWithRole($role);

        $page = $this->get(self::USERS_PAGE);

        static::assertSame($expectedTitle, $page->filterXPath('//h1')->text());
        static::assertCount(1, $page->filterXPath($this->linkToTheEditionOf(self::USER_OF_THE_AUTHORITY)));
    }

    public static function titlesOfTheUsersPageByAdministratorRole(): iterable
    {
        yield 'super administrateur' => [
            UserRole::SuperAdministrateur,
            'Gestion des utilisateurs',
        ];
        yield 'administrateur de groupe' => [
            UserRole::AdministrateurGroupe,
            "Gestion des utilisateurs du groupe «\u{00A0}Groupe de test\u{00A0}»",
        ];
        yield 'administrateur de collectivité' => [
            UserRole::AdministrateurCollectivite,
            "Gestion des utilisateurs de la collectivité «\u{00A0}Bourg-en-Bresse\u{00A0}»",
        ];
    }

    /**
     * @dataProvider rolesWithoutAdministration
     */
    public function testTheUsersPageIsRefusedWithoutAdministrationRole(UserRole $role): void
    {
        $this->setUserWithRole($role);

        $page = $this->get(self::USERS_PAGE);

        static::assertSame(self::REFUSAL_WITH_ACUTE_ACCENT, $_SESSION['error'] ?? null);
        static::assertCount(0, $page->filterXPath('//h1'));
    }

    /**
     * @dataProvider administratorRoles
     */
    public function testAnAdministratorOpensTheEditionFormOfAUser(UserRole $role): void
    {
        $this->setUserWithRole($role);

        $page = $this->get(self::USER_EDIT_PAGE, ['id' => (string)self::USER_OF_THE_AUTHORITY]);

        static::assertSame("Modification de l'utilisateur « Gérard Georges »", $page->filterXPath('//h1')->text());
    }

    /**
     * @dataProvider rolesWithoutAdministration
     */
    public function testTheEditionFormIsRefusedWithoutAdministrationRole(UserRole $role): void
    {
        $this->setUserWithRole($role);

        $page = $this->get(self::USER_EDIT_PAGE, ['id' => (string)self::USER_OF_THE_AUTHORITY]);

        static::assertSame(self::REFUSAL_WITH_ACUTE_ACCENT, $_SESSION['error'] ?? null);
        static::assertCount(0, $page->filterXPath('//h1'));
    }

    /**
     * @dataProvider administratorRoles
     */
    public function testAnAdministratorReadsTheDetailOfAUser(UserRole $role): void
    {
        $this->setUserWithRole($role);

        $this->get(self::USER_DETAIL_PAGE, ['id' => (string)self::USER_OF_THE_AUTHORITY]);

        static::assertSame(self::DETAIL_OF_THE_USER, $this->jsonOfTheResponse());
    }

    /**
     * @dataProvider rolesWithoutAdministration
     */
    public function testTheDetailOfAUserIsRefusedWithoutAdministrationRole(UserRole $role): void
    {
        $this->setUserWithRole($role);

        $this->get(self::USER_DETAIL_PAGE, ['id' => (string)self::USER_OF_THE_AUTHORITY]);

        static::assertSame(
            ['status' => 'error', 'error-message' => self::REFUSAL_WITH_ACUTE_ACCENT],
            $this->jsonOfTheResponse()
        );
    }

    public function testASuperAdminReadsAnEmptyDetailForAnUnknownUser(): void
    {
        $this->setUserWithRole(UserRole::SuperAdministrateur);

        $this->get(self::USER_DETAIL_PAGE, ['id' => (string)self::UNKNOWN_USER]);

        static::assertSame(
            [
                'name' => '',
                'givenname' => '',
                'login' => '',
                'email' => '',
                'telephone' => '',
                'status' => '',
                'authority_id' => '',
                'authority_group_id' => '',
                'role' => '',
                'certificate' => '',
                'module' => [1 => '', 2 => '', 3 => ''],
                'other_id' => false,
            ],
            $this->jsonOfTheResponse()
        );
    }

    /**
     * @dataProvider administratorRoles
     */
    public function testAnAdministratorListsTheUsersSharingACertificate(UserRole $role): void
    {
        $this->setUserWithRole($role);

        $page = $this->get(self::USERS_SHARING_A_CERTIFICATE_PAGE, ['user_id' => (string)self::USER_OF_THE_AUTHORITY]);

        static::assertSame('Utilisateurs partageant le même certificat', $page->filterXPath('//h1')->text());
        static::assertCount(1, $page->filterXPath("//td[contains(., 'eric+8@sigmalis.com')]"));
    }

    /**
     * @dataProvider rolesWithoutAdministration
     */
    public function testTheUsersSharingACertificateAreRefusedWithoutAdministrationRole(UserRole $role): void
    {
        $this->setUserWithRole($role);

        $this->get(self::USERS_SHARING_A_CERTIFICATE_PAGE, ['user_id' => (string)self::USER_OF_THE_AUTHORITY]);

        static::assertSame(self::REFUSAL, $_SESSION['error'] ?? null);
        static::assertSame('', $this->client->getResponse()->getContent());
    }

    /**
     * @dataProvider administratorRoles
     */
    public function testAnAdministratorReadsTheRoles(UserRole $role): void
    {
        $this->setUserWithRole($role);

        $this->get(self::ROLES_PAGE);

        static::assertSame(
            [
                'SADM' => 'Super administrateur',
                'GADM' => 'Administrateur de groupe',
                'ADM' => 'Administrateur collectivité',
                'USER' => 'Utilisateur',
                'ARCH' => 'Archiviste',
            ],
            $this->jsonOfTheResponse()
        );
    }

    /**
     * @dataProvider rolesWithoutAdministration
     */
    public function testTheRolesAreRefusedWithoutAdministrationRole(UserRole $role): void
    {
        $this->setUserWithRole($role);

        $this->get(self::ROLES_PAGE);

        static::assertSame(['status' => 'error', 'error-message' => self::REFUSAL], $this->jsonOfTheResponse());
    }

    public static function administratorRoles(): iterable
    {
        yield 'super administrateur' => [UserRole::SuperAdministrateur];
        yield 'administrateur de groupe' => [UserRole::AdministrateurGroupe];
        yield 'administrateur de collectivité' => [UserRole::AdministrateurCollectivite];
    }

    public static function rolesWithoutAdministration(): iterable
    {
        yield 'utilisateur' => [UserRole::Utilisateur];
        yield 'archiviste' => [UserRole::Archiviste];
    }

    private function get(string $page, array $query = []): Crawler
    {
        $_GET = $query;

        return $this->client->request('GET', $page);
    }

    private function linkToTheEditionOf(int $userId): string
    {
        return "//a[contains(@href, 'admin_user_edit.php?id=$userId')]";
    }

    private function jsonOfTheResponse(): array
    {
        $content = $this->client->getResponse()->getContent();
        static::assertSame(1, preg_match('/^\{.*\}/m', $content, $matches), $content);

        return json_decode($matches[0], true, flags: JSON_THROW_ON_ERROR);
    }
}
