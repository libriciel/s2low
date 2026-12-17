<?php

declare(strict_types=1);

namespace S2low\Tests\Repository;

use S2low\DTO\UserAccount;
use S2low\Enum\UserRole;
use S2low\Enum\UserStatus;
use S2low\Exceptions\UnknownUserException;
use S2low\Exceptions\UnknownUserRoleException;
use S2low\Exceptions\UnknownUserStatusException;
use S2low\Repository\UserRepository;
use S2lowLegacy\Lib\SQLQuery;
use S2lowTestCase;

final class UserRepositoryTest extends S2lowTestCase
{
    private const int USER_ID = 50;
    private const int UNKNOWN_USER_ID = 2147483000;
    private const int AUTHORITY_ID = 1;
    private const int USER_GROUP_ID = 2;
    private const int STATUS_OUTSIDE_THE_ENUM = 2;
    private const string SECURITY_COLUMNS = 'id, email, login, password, role, authority_id, authority_group_id, status, certificate_hash, name, givenname, cert_not_after';

    public function testFindRowReturnsTheRowTheLegacyQueryReturned(): void
    {
        self::assertSame($this->legacyRow(), $this->repository()->findRow(self::USER_ID));
    }

    public function testFindRowKeepsNullColumns(): void
    {
        $this->sqlQuery()->query(
            'UPDATE users SET status = NULL, email = NULL, name = NULL, login = NULL, authority_group_id = NULL WHERE id = ?',
            self::USER_ID
        );

        $row = $this->repository()->findRow(self::USER_ID);

        self::assertSame($this->legacyRow(), $row);
        self::assertNull($row['status']);
    }

    public function testFindRowOfAnUnknownUserReturnsNull(): void
    {
        self::assertNull($this->repository()->findRow(self::UNKNOWN_USER_ID));
    }

    public function testFindOfAnUnknownUserReturnsNull(): void
    {
        self::assertNull($this->repository()->find(self::UNKNOWN_USER_ID));
    }

    public function testFindReadsTheUserAccount(): void
    {
        $this->sqlQuery()->query('UPDATE users SET authority_group_id = ? WHERE id = ?', self::USER_GROUP_ID, self::USER_ID);

        $user = $this->repository()->find(self::USER_ID);

        self::assertSame(self::USER_ID, $user->id);
        self::assertSame(UserRole::Utilisateur, $user->role);
        self::assertSame(self::AUTHORITY_ID, $user->authorityId);
        self::assertSame(self::USER_GROUP_ID, $user->authorityGroupId);
        self::assertSame($this->legacyRow()['email'], $user->email);
        self::assertTrue($user->isEnabled());
        self::assertSame(UserStatus::Enabled, $user->status());
    }

    public function testAUserWithoutGroupNorEmailHasNone(): void
    {
        $this->sqlQuery()->query('UPDATE users SET authority_group_id = NULL, email = NULL WHERE id = ?', self::USER_ID);

        $user = $this->repository()->find(self::USER_ID);

        self::assertNull($user->authorityGroupId);
        self::assertNull($user->email);
    }

    public function testADisabledAccountIsNotEnabled(): void
    {
        $user = $this->userWithStatus(0);

        self::assertFalse($user->isEnabled());
        self::assertSame(UserStatus::Disabled, $user->status());
    }

    public function testAStatusOutsideTheEnumIsNotEnabled(): void
    {
        self::assertFalse($this->userWithStatus(self::STATUS_OUTSIDE_THE_ENUM)->isEnabled());
    }

    public function testANullStatusIsNotEnabled(): void
    {
        self::assertFalse($this->userWithStatus(null)->isEnabled());
    }

    public function testTheTypedStatusOfAValueOutsideTheEnumFailsWithTheUserAndTheValue(): void
    {
        $user = $this->userWithStatus(self::STATUS_OUTSIDE_THE_ENUM);

        $this->expectException(UnknownUserStatusException::class);
        $this->expectExceptionMessage('Utilisateur 50 : état 2 inconnu (users.status)');

        $user->status();
    }

    public function testTheTypedStatusOfANullValueFailsWithTheUser(): void
    {
        $user = $this->userWithStatus(null);

        $this->expectException(UnknownUserStatusException::class);
        $this->expectExceptionMessage('Utilisateur 50 : état absent (users.status)');

        $user->status();
    }

    public function testFindOfAUserWithAnUnknownRoleFailsAsTheLegacyReadDid(): void
    {
        $this->sqlQuery()->query("UPDATE users SET role = 'XYZ' WHERE id = ?", self::USER_ID);

        $this->expectException(UnknownUserRoleException::class);
        $this->expectExceptionMessage('Rôle XYZ inconnu (utilisateur 50)');

        $this->repository()->find(self::USER_ID);
    }

    public function testGetReadsTheUserAccount(): void
    {
        self::assertSame(self::USER_ID, $this->repository()->get(self::USER_ID)->id);
    }

    public function testGetOfAnUnknownUserFailsWithItsId(): void
    {
        $this->expectException(UnknownUserException::class);
        $this->expectExceptionMessage('Utilisateur 2147483000 introuvable');

        $this->repository()->get(self::UNKNOWN_USER_ID);
    }

    public function testFindRowOfAccountInUseReturnsTheSecurityColumns(): void
    {
        $row = $this->sqlQuery()->queryOne('SELECT ' . self::SECURITY_COLUMNS . ' FROM users WHERE id = ?', self::USER_ID);

        self::assertSame($row, $this->repository()->findRowOfAccountInUse(self::USER_ID));
    }

    public function testFindRowOfAccountInUseOfAnUnknownUserReturnsNull(): void
    {
        self::assertNull($this->repository()->findRowOfAccountInUse(self::UNKNOWN_USER_ID));
    }

    public static function accountsNotInUse(): array
    {
        return [
            'compte désactivé' => ['UPDATE users SET status = 0 WHERE id = 50'],
            'compte à l’état NULL' => ['UPDATE users SET status = NULL WHERE id = 50'],
            'compte à l’état 2' => ['UPDATE users SET status = 2 WHERE id = 50'],
            'collectivité désactivée' => ['UPDATE authorities SET status = 0 WHERE id = 1'],
            'collectivité à l’état NULL' => ['UPDATE authorities SET status = NULL WHERE id = 1'],
            'groupe de la collectivité désactivé' => ['UPDATE authority_groups SET status = 0 WHERE id = 1'],
            'super administrateur désactivé' => ["UPDATE users SET role = 'SADM', status = 0 WHERE id = 50"],
        ];
    }

    /**
     * @dataProvider accountsNotInUse
     */
    public function testFindRowOfAccountInUseIgnoresAnAccountNotInUse(string $disabling): void
    {
        $this->sqlQuery()->query($disabling);

        self::assertNull($this->repository()->findRowOfAccountInUse(self::USER_ID));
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
    public function testFindRowOfAccountInUseReturnsAnActiveSuperAdministratorOfADisabledAuthorityOrGroup(string $disabling): void
    {
        $this->sqlQuery()->query("UPDATE users SET role = 'SADM' WHERE id = ?", self::USER_ID);
        $this->sqlQuery()->query($disabling);

        self::assertSame(self::USER_ID, $this->repository()->findRowOfAccountInUse(self::USER_ID)['id']);
    }

    public function testFindRowOfAccountInUseReturnsAnAccountOfAnAuthorityWithoutGroup(): void
    {
        $this->sqlQuery()->query('UPDATE authorities SET authority_group_id = NULL WHERE id = ?', self::AUTHORITY_ID);
        $this->sqlQuery()->query('UPDATE authority_groups SET status = 0 WHERE id = 1');

        self::assertSame(self::USER_ID, $this->repository()->findRowOfAccountInUse(self::USER_ID)['id']);
    }

    private function userWithStatus(?int $status): UserAccount
    {
        $this->sqlQuery()->query('UPDATE users SET status = ? WHERE id = ?', $status, self::USER_ID);

        return $this->repository()->find(self::USER_ID);
    }

    private function legacyRow(): array|false
    {
        return $this->sqlQuery()->queryOne('SELECT * FROM users WHERE id=?', self::USER_ID);
    }

    private function repository(): UserRepository
    {
        return self::getContainer()->get(UserRepository::class);
    }

    private function sqlQuery(): SQLQuery
    {
        return self::getContainer()->get(SQLQuery::class);
    }
}
