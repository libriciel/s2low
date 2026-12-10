<?php

declare(strict_types=1);

namespace IntegrationTests\Characterization;

use IntegrationTests\S2lowIntegrationTestCase;
use S2low\Enum\UserRole;

final class AdminUsersModificationTest extends S2lowIntegrationTestCase
{
    private const string USER_EDIT_HANDLER_PAGE = '/admin/users/admin_user_edit_handler.php';
    private const string CERTIFICATE_BULK_MODIFICATION_PAGE = '/admin/users/do_modif_bulk_certif.php';
    private const string ADD_USER_TO_SERVICE_PAGE = '/admin/users/add-user-to-service.php';

    private const int AUTHORITY_ID = 1;
    private const int LOGGED_USER = 13;
    private const int USER_OF_THE_AUTHORITY = 8;
    private const int USER_SHARING_A_CERTIFICATE = 50;
    private const array USERS_SHARING_THE_CERTIFICATE = [50, 51, 52, 53];
    private const array USERS_SHARING_THE_CERTIFICATE_IN_THE_AUTHORITY = [50, 53];
    private const string CERTIFICATE_OF_THE_LOGGED_USER = __DIR__ . '/../fixtures/charles S2low - charles.dutheil@libriciel.coop.pem';
    private const string SHARED_CERTIFICATE = __DIR__ . '/../../test/PHPUnit/controller/fixtures/user1.pem';
    private const string OUTDATED_EXPIRATION = '2000-01-01';
    private const string REFUSAL = 'Accès refusé';

    private int $outputBufferLevel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outputBufferLevel = ob_get_level();
    }

    protected function tearDown(): void
    {
        // En test, l'enregistrement réussi d'un utilisateur ne redirige pas : le rendu d'un gabarit absent échoue en laissant un tampon ouvert.
        while (ob_get_level() > $this->outputBufferLevel) {
            ob_end_clean();
        }
        $_FILES = [];
        parent::tearDown();
    }

    public function testASuperAdminSavesAUser(): void
    {
        $this->setUserWithRole(UserRole::SuperAdministrateur);

        $this->postTheEditionOfTheLoggedUser(UserRole::SuperAdministrateur);

        static::assertSame(
            'Modification de l\'utilisateur Erica Pommateau2 (id=13). Résultat ok.',
            $_SESSION['error'] ?? null
        );
        static::assertSame('Erica', $this->givenNameOfTheLoggedUser());
    }

    /**
     * @dataProvider rolesWithoutAdministration
     */
    public function testSavingAUserIsRefusedWithoutAdministrationRole(UserRole $role): void
    {
        $this->setUserWithRole($role);

        $this->postTheEditionOfTheLoggedUser($role);

        static::assertSame(self::REFUSAL, $_SESSION['error'] ?? null);
        static::assertSame('Eric2', $this->givenNameOfTheLoggedUser());
    }

    /**
     * @dataProvider usersWhoseCertificateIsReplacedByAdministratorRole
     */
    public function testAnAdministratorReplacesTheCertificateOfTheUsersItManages(UserRole $role, array $expectedUsers): void
    {
        $this->setUserWithRole($role);
        $this->givenUsersSharingACertificateWithAnOutdatedExpiration();

        $this->postTheCertificateBulkModification();

        static::assertSame('Certificat mis à jour', $_SESSION['error'] ?? null);
        static::assertSame($expectedUsers, $this->usersWhoseCertificateExpirationWasReplaced());
    }

    public static function usersWhoseCertificateIsReplacedByAdministratorRole(): iterable
    {
        yield 'super administrateur' => [UserRole::SuperAdministrateur, self::USERS_SHARING_THE_CERTIFICATE];
        yield 'administrateur de groupe' => [UserRole::AdministrateurGroupe, self::USERS_SHARING_THE_CERTIFICATE];
        yield 'administrateur de collectivité' => [
            UserRole::AdministrateurCollectivite,
            self::USERS_SHARING_THE_CERTIFICATE_IN_THE_AUTHORITY,
        ];
    }

    /**
     * @dataProvider rolesWithoutAdministration
     */
    public function testReplacingACertificateIsRefusedWithoutAdministrationRole(UserRole $role): void
    {
        $this->setUserWithRole($role);
        $this->givenUsersSharingACertificateWithAnOutdatedExpiration();

        $this->postTheCertificateBulkModification();

        static::assertSame(self::REFUSAL, $_SESSION['error'] ?? null);
        static::assertSame([], $this->usersWhoseCertificateExpirationWasReplaced());
    }

    /**
     * @dataProvider administratorRoles
     */
    public function testAnAdministratorAddsAUserToAService(UserRole $role): void
    {
        $this->setUserWithRole($role);
        $serviceId = $this->givenAServiceOfTheAuthority();

        $this->postTheAdditionToTheService($serviceId);

        static::assertSame("L'utilisateur a été ajouté au service", $_SESSION['error'] ?? null);
        static::assertSame([self::USER_OF_THE_AUTHORITY], $this->usersOfTheService($serviceId));
    }

    /**
     * @dataProvider rolesWithoutAdministration
     */
    public function testAddingAUserToAServiceIsRefusedWithoutAdministrationRole(UserRole $role): void
    {
        $this->setUserWithRole($role);
        $serviceId = $this->givenAServiceOfTheAuthority();

        $this->postTheAdditionToTheService($serviceId);

        static::assertSame(self::REFUSAL, $_SESSION['error'] ?? null);
        static::assertSame([], $this->usersOfTheService($serviceId));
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

    private function postTheEditionOfTheLoggedUser(UserRole $role): void
    {
        $_FILES = ['certificate' => ['tmp_name' => self::CERTIFICATE_OF_THE_LOGGED_USER]];

        $this->post(self::USER_EDIT_HANDLER_PAGE, [
            'id' => (string)self::LOGGED_USER,
            'name' => 'Pommateau2',
            'givenname' => 'Erica',
            'email' => 'erica@example.invalid',
            'status' => '1',
            'role' => $role->value,
            'authority_id' => (string)self::AUTHORITY_ID,
            'auth_method' => '1',
        ]);
    }

    private function givenNameOfTheLoggedUser(): string
    {
        return $this->sqlQuery->queryOne('SELECT givenname FROM users WHERE id = ?', [self::LOGGED_USER]);
    }

    private function givenUsersSharingACertificateWithAnOutdatedExpiration(): void
    {
        $this->sqlQuery->query(
            'UPDATE users SET cert_not_after = ? WHERE certificate_hash = (SELECT certificate_hash FROM users WHERE id = ?)',
            [self::OUTDATED_EXPIRATION, self::USER_SHARING_A_CERTIFICATE]
        );
    }

    private function postTheCertificateBulkModification(): void
    {
        $_FILES = ['certificat' => ['tmp_name' => self::SHARED_CERTIFICATE]];

        $this->post(
            self::CERTIFICATE_BULK_MODIFICATION_PAGE,
            ['user_id' => (string)self::USER_SHARING_A_CERTIFICATE, 'confirm' => 'OUI']
        );
    }

    private function usersWhoseCertificateExpirationWasReplaced(): array
    {
        return $this->sqlQuery->queryOneCol(
            'SELECT id FROM users WHERE certificate_hash = (SELECT certificate_hash FROM users WHERE id = ?) AND cert_not_after > ? ORDER BY id',
            [self::USER_SHARING_A_CERTIFICATE, self::OUTDATED_EXPIRATION]
        );
    }

    private function givenAServiceOfTheAuthority(): int
    {
        return $this->sqlQuery->queryOne(
            'INSERT INTO service_user(name, authority_id) VALUES (?, ?) RETURNING id',
            ['Finances', self::AUTHORITY_ID]
        );
    }

    private function postTheAdditionToTheService(int $serviceId): void
    {
        $this->post(
            self::ADD_USER_TO_SERVICE_PAGE,
            ['id_service' => (string)$serviceId, 'id_user' => (string)self::USER_OF_THE_AUTHORITY]
        );
    }

    private function usersOfTheService(int $serviceId): array
    {
        return $this->sqlQuery->queryOneCol('SELECT id_user FROM service_user_content WHERE id_service = ?', [$serviceId]);
    }

    private function post(string $page, array $form): void
    {
        $_POST = $form;

        $this->client->request('POST', $page);
    }
}
