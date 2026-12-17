<?php

declare(strict_types=1);

namespace S2low\Tests\Security\Authorization;

use S2low\Enum\AdministeredModule;
use S2low\Enum\Module;
use S2low\Security\Authorization\ModuleAdministration;
use S2low\Security\SecurityUser;
use S2lowLegacy\Lib\SQLQuery;
use S2lowLegacy\Model\AuthoritySQL;
use S2low\Repository\UserRepository;
use S2lowTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

class ModuleAdministrationTest extends S2lowTestCase
{
    private const int AUTHORITY = 1;
    private const int HELIOS_GROUP = 1;
    private const int OTHER_GROUP = 2;

    private const int SUPER_ADMIN = 1;
    private const int HELIOS_GROUP_ADMIN = 7;
    private const int OTHER_GROUP_ADMIN = 10;
    private const int AUTHORITY_ADMIN = 3;
    private const int SIMPLE_USER = 5;

    /**
     * @dataProvider usersFacingHelios
     */
    public function testOnlyTheSuperAdminAndTheHeliosGroupAdminAdministerHelios(int $userId, bool $expected): void
    {
        $this->designateHeliosGroup(self::HELIOS_GROUP);
        $this->connectAs($userId);

        static::assertSame($expected, $this->moduleAdministration()->isHeliosAdmin(self::AUTHORITY));
    }

    /**
     * @return array[]
     */
    public function usersFacingHelios(): array
    {
        return [
            'le super admin administre Helios' => [self::SUPER_ADMIN, true],
            'l_admin du groupe Helios administre Helios' => [self::HELIOS_GROUP_ADMIN, true],
            'l_admin d_un autre groupe n_administre pas Helios' => [self::OTHER_GROUP_ADMIN, false],
            'l_admin de collectivite n_administre pas Helios' => [self::AUTHORITY_ADMIN, false],
            'un utilisateur simple n_administre pas Helios' => [self::SIMPLE_USER, false],
        ];
    }

    public function testWithoutADesignatedGroupTheHeliosGroupAdminDoesNotAdminister(): void
    {
        $this->designateHeliosGroup(null);
        $this->connectAs(self::HELIOS_GROUP_ADMIN);

        static::assertFalse($this->moduleAdministration()->isHeliosAdmin(self::AUTHORITY));
    }

    public function testWithoutADesignatedGroupTheSuperAdminStillAdministers(): void
    {
        $this->designateHeliosGroup(null);
        $this->connectAs(self::SUPER_ADMIN);

        static::assertTrue($this->moduleAdministration()->isHeliosAdmin(self::AUTHORITY));
    }

    /**
     * La collectivité est en cours de création : c'est le groupe de son créateur qui sera désigné.
     */
    public function testOnAnAuthorityThatDoesNotExistYetAnyGroupAdminAdministers(): void
    {
        $this->connectAs(self::OTHER_GROUP_ADMIN);

        static::assertTrue($this->moduleAdministration()->isHeliosAdmin(0));
    }

    public function testOnAnAuthorityThatDoesNotExistYetTheAuthorityAdminDoesNotAdminister(): void
    {
        $this->connectAs(self::AUTHORITY_ADMIN);

        static::assertFalse($this->moduleAdministration()->isHeliosAdmin(0));
    }

    public function testOnAnAuthorityThatDoesNotExistYetTheSuperAdminStillAdministers(): void
    {
        $this->connectAs(self::SUPER_ADMIN);

        static::assertTrue($this->moduleAdministration()->isHeliosAdmin(0));
    }

    public function testNobodyConnectedAdministersNothing(): void
    {
        $this->designateHeliosGroup(self::HELIOS_GROUP);

        static::assertFalse($this->moduleAdministration()->isHeliosAdmin(self::AUTHORITY));
    }

    public function testTheActesGroupAdminAdministersActesAndNotHelios(): void
    {
        $this->designateActesGroup(self::OTHER_GROUP);
        $this->designateHeliosGroup(self::HELIOS_GROUP);
        $this->connectAs(self::OTHER_GROUP_ADMIN);

        static::assertTrue($this->moduleAdministration()->isActesAdmin(self::AUTHORITY));
        static::assertFalse($this->moduleAdministration()->isHeliosAdmin(self::AUTHORITY));
    }

    public function testTheHeliosGroupAdminAdministersHeliosAndNotActes(): void
    {
        $this->designateActesGroup(self::OTHER_GROUP);
        $this->designateHeliosGroup(self::HELIOS_GROUP);
        $this->connectAs(self::HELIOS_GROUP_ADMIN);

        static::assertTrue($this->moduleAdministration()->isHeliosAdmin(self::AUTHORITY));
        static::assertFalse($this->moduleAdministration()->isActesAdmin(self::AUTHORITY));
    }

    public function testTheGroupAdminIsGrantedOnEachAuthorityOnlyTheModulesItsGroupAdministers(): void
    {
        $this->designateActesGroup(self::OTHER_GROUP);
        $this->designateHeliosGroup(self::HELIOS_GROUP);
        $this->connectAs(self::HELIOS_GROUP_ADMIN);

        $grantableModules = $this->moduleAdministration()->getGrantableModulesByAuthority(
            [self::AUTHORITY],
            [Module::ACTES->value, Module::HELIOS->value, Module::MAIL->value]
        );

        static::assertSame([self::AUTHORITY => [Module::HELIOS->value, Module::MAIL->value]], $grantableModules);
    }

    public function testTheSuperAdminIsGrantedEveryModuleOnEachAuthority(): void
    {
        $this->designateActesGroup(self::OTHER_GROUP);
        $this->designateHeliosGroup(self::HELIOS_GROUP);
        $this->connectAs(self::SUPER_ADMIN);

        $grantableModules = $this->moduleAdministration()->getGrantableModulesByAuthority(
            [self::AUTHORITY],
            [Module::ACTES->value, Module::HELIOS->value, Module::MAIL->value]
        );

        static::assertSame(
            [self::AUTHORITY => [Module::ACTES->value, Module::HELIOS->value, Module::MAIL->value]],
            $grantableModules
        );
    }

    public function testTheGrantableModulesOfManyAuthoritiesCostOneQueryPerAdministeredModule(): void
    {
        $this->connectAs(self::HELIOS_GROUP_ADMIN);
        $authoritySQL = $this->createMock(AuthoritySQL::class);
        $authoritySQL->expects(static::never())->method('getInfo');
        $authoritySQL->expects(static::exactly(count(AdministeredModule::cases())))
            ->method('getAllAdministeredForModuleBy')
            ->willReturn([]);
        $moduleAdministration = new ModuleAdministration($authoritySQL, self::getContainer()->get(Security::class));

        $moduleAdministration->getGrantableModulesByAuthority(
            [1, 2, 3, 4, 5],
            [Module::ACTES->value, Module::HELIOS->value, Module::MAIL->value]
        );
    }

    private function connectAs(int $userId): void
    {
        self::getContainer()->get('security.token_storage')->setToken(
            new UsernamePasswordToken(
                new SecurityUser(self::getContainer()->get(UserRepository::class)->findRowOfAccountInUse($userId)),
                'main'
            )
        );
    }

    private function moduleAdministration(): ModuleAdministration
    {
        return self::getContainer()->get(ModuleAdministration::class);
    }

    private function designateActesGroup(?int $groupId): void
    {
        self::getContainer()->get(SQLQuery::class)->query(
            'UPDATE authorities SET actes_group_id = ? WHERE id = ?',
            [$groupId, self::AUTHORITY]
        );
    }

    private function designateHeliosGroup(?int $groupId): void
    {
        self::getContainer()->get(SQLQuery::class)->query(
            'UPDATE authorities SET helios_group_id = ? WHERE id = ?',
            [$groupId, self::AUTHORITY]
        );
    }
}
