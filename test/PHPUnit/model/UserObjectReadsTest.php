<?php

declare(strict_types=1);

use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\User;
use S2lowLegacy\Lib\SQLQuery;
use S2lowLegacy\Model\LogsSQL;
use S2lowLegacy\Model\UserSQL;

final class UserObjectReadsTest extends S2lowTestCase
{
    private const int USER_ID = 50;
    private const int USER_WITH_PERMISSIONS = 8;
    private const int UNKNOWN_USER_ID = 2147483000;
    private const string INIT_ERROR = "::init - Résultat incorrect pour l'initialisation de l'entité";
    private const string CAN_EDIT_USER_ERROR = 'User::canEditUser - erreur de résultat requête base de données';

    public function testInitLoadsEveryFieldAsTheGenericReadOfDataObjectDid(): void
    {
        $user = new User();
        $user->setId(self::USER_ID);

        self::assertTrue($user->init());

        self::assertSame($this->fieldsReadByTheGenericInit($user), $this->fieldsOf($user));
        self::assertSame('Eric50', $user->get('givenname'));
    }

    public function testInitKeepsNullColumns(): void
    {
        $this->sqlQuery()->query(
            'UPDATE users SET status = NULL, authority_group_id = NULL, email = NULL, name = NULL, login = NULL WHERE id = ?',
            self::USER_ID
        );
        $user = new User();
        $user->setId(self::USER_ID);

        self::assertTrue($user->init());

        self::assertSame($this->fieldsReadByTheGenericInit($user), $this->fieldsOf($user));
        self::assertNull($user->get('status'));
    }

    public function testInitLoadsThePermissions(): void
    {
        $user = new User(self::USER_WITH_PERMISSIONS);

        self::assertTrue($user->init());

        self::assertSame('RW', $user->getPerm('helios'));
        self::assertNull($user->getPerm('actes'));
    }

    public function testInitOfAnUnknownUserFailsWithTheSameMessage(): void
    {
        $user = new User();
        $user->setId(self::UNKNOWN_USER_ID);

        self::assertFalse($user->init());
        self::assertSame(self::INIT_ERROR, $user->getErrorMsg());
        self::assertNull($user->get('role'));
    }

    public function testInitWithoutIdFails(): void
    {
        self::assertFalse((new User())->init());
    }

    public function testGetInfoReturnsTheRowAndTheComputedKeys(): void
    {
        $row = $this->sqlQuery()->queryOne('SELECT * FROM users WHERE id=?', self::USER_ID);

        $info = $this->userSQL()->getInfo(self::USER_ID);

        self::assertSame(
            $row + [
                'pretty_name' => 'Eric50 Pommateau50',
                'role_str' => 'Utilisateur',
                'nb_user_with_my_certificate' => 4,
            ],
            $info
        );
    }

    public function testGetInfoReturnsADisabledAccountWithItsNullColumns(): void
    {
        $this->sqlQuery()->query('UPDATE users SET status = 0, name = NULL, authority_group_id = NULL WHERE id = ?', self::USER_ID);

        $info = $this->userSQL()->getInfo(self::USER_ID);

        self::assertSame(0, $info['status']);
        self::assertNull($info['authority_group_id']);
        self::assertSame('login', $info['pretty_name']);
    }

    public function testGetInfoOfAnUnknownUserIsEmpty(): void
    {
        self::assertSame([], $this->userSQL()->getInfo(self::UNKNOWN_USER_ID));
    }

    public static function emptyIds(): array
    {
        return [
            'null' => [null],
            'zéro' => [0],
            'chaîne vide' => [''],
            'false' => [false],
        ];
    }

    /**
     * @dataProvider emptyIds
     */
    public function testGetInfoWithoutIdIsEmpty(mixed $id): void
    {
        self::assertSame([], $this->userSQL()->getInfo($id));
    }

    public function testGetInfoOfAUserWithAnUnknownRoleFails(): void
    {
        $this->sqlQuery()->query("UPDATE users SET role = 'XYZ' WHERE id = ?", self::USER_ID);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Rôle XYZ inconnu');

        $this->userSQL()->getInfo(self::USER_ID);
    }

    public function testCanEditUserWithoutIdIsRefused(): void
    {
        $me = new User(self::USER_ID);
        $me->init();

        self::assertFalse($me->canEditUser(null));
        self::assertSame(self::CAN_EDIT_USER_ERROR, $me->getErrorMsg());
    }

    public function testCanEditAnUnknownUserIsRefused(): void
    {
        $me = new User(self::USER_ID);
        $me->init();

        self::assertFalse($me->canEditUser(self::UNKNOWN_USER_ID));
        self::assertSame(self::CAN_EDIT_USER_ERROR, $me->getErrorMsg());
    }

    public function testAddLogCopiesTheAuthorityAndTheGroupOfTheUser(): void
    {
        $this->sqlQuery()->query('UPDATE users SET authority_group_id = 2 WHERE id = ?', self::USER_ID);

        $logId = $this->logsSQL()->addLog('2026-12-17 10:00:00', 1, 'Actes', 'test', self::USER_ID, 1, 'message');

        self::assertSame(
            ['authority_id' => 1, 'authority_group_id' => 2],
            $this->sqlQuery()->queryOne('SELECT authority_id, authority_group_id FROM logs WHERE id = ?', $logId)
        );
    }

    public function testAddLogOfAnUnknownUserFailsOnTheInsertion(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('INSERT INTO logs');

        $this->logsSQL()->addLog('2026-12-17 10:00:00', 1, 'Actes', 'test', self::UNKNOWN_USER_ID, 1, 'message');
    }

    private function fieldsReadByTheGenericInit(User $user): array
    {
        $fields = array_keys($this->dbFieldsOf($user));
        $row = $this->sqlQuery()->queryOne('SELECT ' . implode(', ', $fields) . ' FROM users WHERE id=?', self::USER_ID);

        return array_map(Helpers::getFromBDD(...), $row);
    }

    private function fieldsOf(User $user): array
    {
        $fields = [];
        foreach (array_keys($this->dbFieldsOf($user)) as $field) {
            $fields[$field] = $user->get($field);
        }

        return $fields;
    }

    private function dbFieldsOf(User $user): array
    {
        return (new ReflectionProperty(User::class, 'dbFields'))->getValue($user);
    }

    private function userSQL(): UserSQL
    {
        return self::getContainer()->get(UserSQL::class);
    }

    private function logsSQL(): LogsSQL
    {
        return self::getContainer()->get(LogsSQL::class);
    }

    private function sqlQuery(): SQLQuery
    {
        return self::getContainer()->get(SQLQuery::class);
    }
}
