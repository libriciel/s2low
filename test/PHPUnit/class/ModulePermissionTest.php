<?php

declare(strict_types=1);

use S2low\Security\SecurityUser;
use S2lowLegacy\Class\ModulePermission;
use S2lowLegacy\Class\ServiceUser;
use S2lowLegacy\Class\User;
use S2low\Repository\UserRepository;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class ModulePermissionTest extends S2lowTestCase
{
    private const ARCHIVIST_OF_AUTHORITY_1 = 12;
    private const USER_OF_AUTHORITY_1 = 5;
    private const USER_OF_AUTHORITY_2 = 51;
    private const UNKNOWN_USER = 999999;

    public function testArchivistCanViewTransactionOfOwnAuthority(): void
    {
        $permission = $this->createActesPermission();

        $canView = $permission->canView(
            $this->connectAs(self::ARCHIVIST_OF_AUTHORITY_1),
            $this->loadUser(self::USER_OF_AUTHORITY_1)
        );

        static::assertTrue($canView);
    }

    public function testArchivistCannotViewTransactionOfAnotherAuthority(): void
    {
        $permission = $this->createActesPermission();

        $canView = $permission->canView(
            $this->connectAs(self::ARCHIVIST_OF_AUTHORITY_1),
            $this->loadUser(self::USER_OF_AUTHORITY_2)
        );

        static::assertFalse($canView);
    }

    public function testArchivistCannotViewTransactionOfUnknownOwner(): void
    {
        $permission = $this->createActesPermission();

        $canView = $permission->canView(
            $this->connectAs(self::ARCHIVIST_OF_AUTHORITY_1),
            $this->loadUser(self::UNKNOWN_USER)
        );

        static::assertFalse($canView);
    }

    private function createActesPermission(): ModulePermission
    {
        return new ModulePermission($this->getObjectInstancier()->get(ServiceUser::class), 'actes');
    }

    private function connectAs(int $id): User
    {
        $user = new SecurityUser(self::getContainer()->get(UserRepository::class)->findRowOfAccountInUse($id));
        self::getContainer()->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        return $this->loadUser($id);
    }

    private function loadUser(int $id): User
    {
        $user = new User($id);
        $user->init();
        return $user;
    }
}
