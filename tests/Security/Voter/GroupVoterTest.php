<?php

declare(strict_types=1);

namespace S2low\Tests\Security\Voter;

use PHPUnit\Framework\TestCase;
use S2low\Enum\AdministeredModule;
use S2low\Security\Voter\GroupAttribute;
use S2low\Security\Voter\GroupModules;
use S2low\Security\Voter\GroupVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class GroupVoterTest extends TestCase
{
    /**
     * @dataProvider rolesFacingGroups
     */
    public function testGrantsTheAdministrationOfAGroupOnlyToItsAdministratorsAndTheSuperAdmin(
        TokenInterface $token,
        mixed $groupId,
        int $expectedVote,
    ): void {
        $vote = (new GroupVoter())->vote($token, $groupId, [GroupAttribute::Administer]);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingGroups(): iterable
    {
        $granted = VoterInterface::ACCESS_GRANTED;
        $denied = VoterInterface::ACCESS_DENIED;
        $groups = [
            'son groupe' => ConnectedUser::OWN_GROUP,
            'un autre groupe' => ConnectedUser::OTHER_GROUP,
            'aucun groupe' => null,
        ];
        $expectations = [
            'super admin' => [ConnectedUser::token('SADM'), [1, 1, 0]],
            'admin de groupe' => [ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP), [1, 0, 0]],
            'admin de groupe sans groupe' => [ConnectedUser::token('GADM'), [0, 0, 0]],
            'admin de collectivité membre du groupe' => [ConnectedUser::token('ADM', ConnectedUser::OWN_GROUP), [0, 0, 0]],
            'utilisateur membre du groupe' => [ConnectedUser::token('USER', ConnectedUser::OWN_GROUP), [0, 0, 0]],
            'rôle inconnu membre du groupe' => [ConnectedUser::token('INCONNU', ConnectedUser::OWN_GROUP), [0, 0, 0]],
            'personne de connecté' => [ConnectedUser::anonymous(), [0, 0, 0]],
        ];
        foreach ($expectations as $role => [$token, $grantedByGroup]) {
            foreach (array_keys($groups) as $index => $label) {
                yield "$role, $label" => [$token, $groups[$label], $grantedByGroup[$index] === 1 ? $granted : $denied];
            }
        }
    }

    /**
     * @dataProvider rolesFacingModulesOfGroups
     */
    public function testGrantsTheAdministrationOfAModuleOnlyToTheAdministratorOfAGroupThatAdministersIt(
        TokenInterface $token,
        GroupModules $groupModules,
        int $expectedVote,
    ): void {
        $vote = (new GroupVoter())->vote($token, $groupModules, [GroupAttribute::AdministerModule]);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingModulesOfGroups(): iterable
    {
        $subjects = [
            'Actes de son groupe' => new GroupModules(ConnectedUser::OWN_GROUP, AdministeredModule::ACTES, [AdministeredModule::ACTES, AdministeredModule::HELIOS]),
            "Actes de son groupe, qui n'administre que Helios" => new GroupModules(ConnectedUser::OWN_GROUP, AdministeredModule::ACTES, [AdministeredModule::HELIOS]),
            "Helios de son groupe, qui n'administre rien" => new GroupModules(ConnectedUser::OWN_GROUP, AdministeredModule::HELIOS, []),
            "Actes d'un autre groupe" => new GroupModules(ConnectedUser::OTHER_GROUP, AdministeredModule::ACTES, [AdministeredModule::ACTES]),
            'Actes du groupe 0' => new GroupModules(0, AdministeredModule::ACTES, []),
        ];
        $expectations = [
            'super admin' => [ConnectedUser::token('SADM', ConnectedUser::OWN_GROUP), '00000'],
            'admin de groupe' => [ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP), '10000'],
            'admin de groupe sans groupe' => [ConnectedUser::token('GADM'), '00000'],
            'admin de collectivité membre du groupe' => [ConnectedUser::token('ADM', ConnectedUser::OWN_GROUP), '00000'],
            'utilisateur membre du groupe' => [ConnectedUser::token('USER', ConnectedUser::OWN_GROUP), '00000'],
            'archiviste membre du groupe' => [ConnectedUser::token('ARCH', ConnectedUser::OWN_GROUP), '00000'],
            'personne de connecté' => [ConnectedUser::anonymous(), '00000'],
        ];
        foreach ($expectations as $role => [$token, $votes]) {
            $index = 0;
            foreach ($subjects as $label => $subject) {
                $expectedVote = $votes[$index++] === '1' ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;
                yield "$role, $label" => [$token, $subject, $expectedVote];
            }
        }
    }

    public function testDeniesTheAdministrationOfAModuleWithoutModulesOfAGroup(): void
    {
        $vote = (new GroupVoter())->vote(ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP), ConnectedUser::OWN_GROUP, [GroupAttribute::AdministerModule]);

        static::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    public function testAbstainsOnAnotherAttribute(): void
    {
        $vote = (new GroupVoter())->vote(ConnectedUser::token('SADM'), ConnectedUser::OWN_GROUP, ['ROLE_SADM']);

        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $vote);
    }
}
