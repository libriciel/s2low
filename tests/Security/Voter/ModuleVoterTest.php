<?php

declare(strict_types=1);

namespace S2low\Tests\Security\Voter;

use PHPUnit\Framework\TestCase;
use S2low\Enum\Module;
use S2low\Security\Voter\ModuleAttribute;
use S2low\Security\Voter\ModuleRights;
use S2low\Security\Voter\ModuleVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class ModuleVoterTest extends TestCase
{
    private const array PERMISSIONS = [null, 'NONE', 'RO', 'RW', 'CS', 'TT', 'GRANT'];

    /**
     * @dataProvider permissionsOfAnAgent
     */
    public function testGrantsTheUseOfAnActiveModuleAccordingToThePermissionOfAnAgent(
        ModuleAttribute $attribute,
        ?string $permission,
        int $expectedVote,
    ): void {
        $vote = $this->vote(ConnectedUser::token('USER'), self::rights(Module::ACTES, $permission), $attribute);

        static::assertSame($expectedVote, $vote);
    }

    public static function permissionsOfAnAgent(): iterable
    {
        $grantedPermissions = [
            'Access' => ['RO', 'RW', 'CS', 'TT', 'GRANT'],
            'Edit' => ['RW'],
            'Create' => ['RW', 'CS'],
            'Transmit' => ['RW', 'TT'],
        ];
        foreach ($grantedPermissions as $action => $permissions) {
            foreach (self::PERMISSIONS as $permission) {
                $vote = in_array($permission, $permissions, true) ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;
                $label = $permission ?? 'aucun droit';
                yield "$action, $label" => [constant(ModuleAttribute::class . '::' . $action), $permission, $vote];
                yield "Agent$action, $label" => [constant(ModuleAttribute::class . '::Agent' . $action), $permission, $vote];
            }
        }
    }

    /**
     * @dataProvider rolesFacingTheUseOfAModule
     */
    public function testGrantsTheUseOfAModuleAccordingToTheRole(
        TokenInterface $token,
        ModuleAttribute $attribute,
        int $expectedVote,
    ): void {
        $rightsWithoutPermission = new ModuleRights(Module::HELIOS, true, true, false, null);

        $vote = $this->vote($token, $rightsWithoutPermission, $attribute);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingTheUseOfAModule(): iterable
    {
        $roles = [
            'super admin' => [ConnectedUser::token('SADM'), true],
            'admin de groupe' => [ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP), true],
            'admin de groupe sans groupe' => [ConnectedUser::token('GADM'), true],
            'admin de collectivité' => [ConnectedUser::token('ADM'), false],
            'utilisateur' => [ConnectedUser::token('USER'), false],
            'archiviste' => [ConnectedUser::token('ARCH'), false],
            'rôle inconnu' => [ConnectedUser::token('XXX'), false],
        ];
        foreach ($roles as $role => [$token, $isGroupOrSuperAdmin]) {
            foreach (['Access', 'Edit', 'Create', 'Transmit'] as $action) {
                $vote = $isGroupOrSuperAdmin ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;
                yield "$role, $action" => [$token, constant(ModuleAttribute::class . '::' . $action), $vote];
                yield "$role, Agent$action" => [$token, constant(ModuleAttribute::class . '::Agent' . $action), VoterInterface::ACCESS_DENIED];
            }
        }
    }

    /**
     * @dataProvider everyUseOfAModule
     */
    public function testRefusesTheUseOfAnInactiveModuleEvenToTheSuperAdmin(ModuleAttribute $attribute): void
    {
        $inactiveModule = new ModuleRights(Module::ACTES, false, true, true, 'RW');

        $vote = $this->vote(ConnectedUser::token('SADM'), $inactiveModule, $attribute);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    /**
     * @dataProvider everyUseOfAModule
     */
    public function testRefusesTheUseOfAModuleNotGrantedToTheAuthorityOfAnAgent(ModuleAttribute $attribute): void
    {
        $moduleNotGrantedToTheAuthority = new ModuleRights(Module::ACTES, true, true, false, 'RW');

        $vote = $this->vote(ConnectedUser::token('ADM'), $moduleNotGrantedToTheAuthority, $attribute);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    /**
     * @dataProvider everyUseOfAModule
     */
    public function testIgnoresTheStateOfTheAccountForTheUseOfAModule(ModuleAttribute $attribute): void
    {
        $inactiveAccount = new ModuleRights(Module::ACTES, true, false, true, 'RW');

        $vote = $this->vote(ConnectedUser::token('USER'), $inactiveAccount, $attribute);

        static::assertSame(VoterInterface::ACCESS_GRANTED, $vote);
    }

    public static function everyUseOfAModule(): iterable
    {
        foreach (ModuleAttribute::cases() as $attribute) {
            if ($attribute !== ModuleAttribute::Enter) {
                yield $attribute->name => [$attribute];
            }
        }
    }

    /**
     * @dataProvider permissionsToEnterAModule
     */
    public function testGrantsTheEntryInAModuleAccordingToThePermissionOfAnAgent(
        Module $module,
        ?string $permission,
        int $expectedVote,
    ): void {
        $vote = $this->vote(ConnectedUser::token('USER'), self::rights($module, $permission), ModuleAttribute::Enter);

        static::assertSame($expectedVote, $vote);
    }

    public static function permissionsToEnterAModule(): iterable
    {
        $grantedPermissions = [
            'actes' => [Module::ACTES, ['RO', 'RW', 'CS', 'TT']],
            'helios' => [Module::HELIOS, ['RO', 'RW']],
            'mail' => [Module::MAIL, ['RO', 'RW']],
        ];
        foreach ($grantedPermissions as $label => [$module, $permissions]) {
            foreach (self::PERMISSIONS as $permission) {
                $vote = in_array($permission, $permissions, true) ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;
                yield $label . ', ' . ($permission ?? 'aucun droit') => [$module, $permission, $vote];
            }
        }
    }

    /**
     * @dataProvider rolesEnteringAModule
     */
    public function testGrantsTheEntryInAModuleOfAnActiveAccountAccordingToTheRole(
        TokenInterface $token,
        ModuleRights $rights,
        int $expectedVote,
    ): void {
        $vote = $this->vote($token, $rights, ModuleAttribute::Enter);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesEnteringAModule(): iterable
    {
        $situations = [
            'module sans droit' => new ModuleRights(Module::HELIOS, true, true, false, null),
            'module inactif' => new ModuleRights(Module::HELIOS, false, true, true, 'RW'),
            'compte inactif' => new ModuleRights(Module::HELIOS, true, false, true, 'RW'),
        ];
        $expectations = [
            'super admin' => [ConnectedUser::token('SADM'), [1, 0, 0]],
            'admin de groupe' => [ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP), [1, 0, 0]],
            'admin de groupe sans groupe' => [ConnectedUser::token('GADM'), [1, 0, 0]],
            'admin de collectivité' => [ConnectedUser::token('ADM'), [0, 0, 0]],
            'utilisateur' => [ConnectedUser::token('USER'), [0, 0, 0]],
            'rôle inconnu' => [ConnectedUser::token('XXX'), [0, 0, 0]],
        ];
        foreach ($expectations as $role => [$token, $grantedBySituation]) {
            foreach (array_keys($situations) as $index => $label) {
                $vote = $grantedBySituation[$index] === 1 ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;
                yield "$role, $label" => [$token, $situations[$label], $vote];
            }
        }
    }

    /**
     * @dataProvider everyModuleAttribute
     */
    public function testRefusesWhenNobodyIsConnected(ModuleAttribute $attribute): void
    {
        $vote = $this->vote(ConnectedUser::anonymous(), self::rights(Module::ACTES, 'RW'), $attribute);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    /**
     * @dataProvider everyModuleAttribute
     */
    public function testRefusesWithoutTheRightsOnTheModule(ModuleAttribute $attribute): void
    {
        $vote = (new ModuleVoter())->vote(ConnectedUser::token('SADM'), Module::ACTES, [$attribute]);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    public static function everyModuleAttribute(): iterable
    {
        foreach (ModuleAttribute::cases() as $attribute) {
            yield $attribute->name => [$attribute];
        }
    }

    public function testAbstainsOnAnotherAttribute(): void
    {
        $vote = (new ModuleVoter())->vote(ConnectedUser::token('SADM'), self::rights(Module::ACTES, 'RW'), ['ROLE_SADM']);

        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $vote);
    }

    private function vote(TokenInterface $token, ModuleRights $rights, ModuleAttribute $attribute): int
    {
        return (new ModuleVoter())->vote($token, $rights, [$attribute]);
    }

    private static function rights(Module $module, ?string $permission): ModuleRights
    {
        return new ModuleRights($module, true, true, true, $permission);
    }
}
