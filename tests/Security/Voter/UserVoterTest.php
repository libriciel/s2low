<?php

declare(strict_types=1);

namespace S2low\Tests\Security\Voter;

use PHPUnit\Framework\TestCase;
use S2low\DTO\AdministeringGroups;
use S2low\Enum\AdministeredModule;
use S2low\Security\Voter\ManagedUser;
use S2low\Security\Voter\UserAttribute;
use S2low\Security\Voter\UserVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class UserVoterTest extends TestCase
{
    /**
     * @dataProvider editorsFacingUsers
     */
    public function testGrantsTheEditionOfAUserAccordingToItsRoleAndAuthority(
        TokenInterface $token,
        ?ManagedUser $user,
        int $expectedVote,
    ): void {
        $vote = (new UserVoter())->vote($token, $user, [UserAttribute::Edit]);

        static::assertSame($expectedVote, $vote);
    }

    public static function editorsFacingUsers(): iterable
    {
        $granted = VoterInterface::ACCESS_GRANTED;
        $denied = VoterInterface::ACCESS_DENIED;
        $ownAuthorityGroups = AdministeringGroups::none()->designate(AdministeredModule::ACTES, ConnectedUser::OWN_GROUP);
        $users = [
            'un utilisateur de sa collectivité' => new ManagedUser('USER', ConnectedUser::OWN_AUTHORITY, $ownAuthorityGroups),
            'un admin de sa collectivité' => new ManagedUser('ADM', ConnectedUser::OWN_AUTHORITY, $ownAuthorityGroups),
            'un archiviste de sa collectivité' => new ManagedUser('ARCH', ConnectedUser::OWN_AUTHORITY, $ownAuthorityGroups),
            'un admin de groupe de sa collectivité' => new ManagedUser('GADM', ConnectedUser::OWN_AUTHORITY, $ownAuthorityGroups),
            'un super admin de sa collectivité' => new ManagedUser('SADM', ConnectedUser::OWN_AUTHORITY, $ownAuthorityGroups),
            'un utilisateur au rôle inconnu de sa collectivité' => new ManagedUser('INCONNU', ConnectedUser::OWN_AUTHORITY, $ownAuthorityGroups),
            'un utilisateur de sa collectivité, sans groupe' => new ManagedUser('USER', ConnectedUser::OWN_AUTHORITY, AdministeringGroups::none()),
            'un utilisateur d\'une collectivité dont son groupe administre Helios' => new ManagedUser(
                'USER',
                2,
                AdministeringGroups::none()->designate(AdministeredModule::HELIOS, ConnectedUser::OWN_GROUP)
            ),
            'un utilisateur d\'une collectivité d\'un autre groupe' => new ManagedUser(
                'USER',
                3,
                AdministeringGroups::none()->designate(AdministeredModule::ACTES, ConnectedUser::OTHER_GROUP)
            ),
            'un utilisateur inexistant' => null,
        ];
        $expectations = [
            'super admin' => [ConnectedUser::token('SADM'), [1, 1, 1, 1, 1, 1, 1, 1, 1, 0]],
            'admin de groupe' => [ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP), [1, 1, 1, 1, 0, 1, 0, 1, 0, 0]],
            'admin de groupe sans groupe' => [ConnectedUser::token('GADM'), [0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
            'admin de collectivité' => [ConnectedUser::token('ADM'), [1, 1, 1, 0, 0, 1, 1, 0, 0, 0]],
            'utilisateur' => [ConnectedUser::token('USER'), [0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
            'archiviste' => [ConnectedUser::token('ARCH'), [0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
            'rôle inconnu' => [ConnectedUser::token('INCONNU'), [0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
            'personne de connecté' => [ConnectedUser::anonymous(), [0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ];
        foreach ($expectations as $editor => [$token, $grantedByUser]) {
            foreach (array_keys($users) as $index => $label) {
                yield "$editor, $label" => [$token, $users[$label], $grantedByUser[$index] === 1 ? $granted : $denied];
            }
        }
    }

    public function testAbstainsOnAnotherAttribute(): void
    {
        $user = new ManagedUser('USER', ConnectedUser::OWN_AUTHORITY, AdministeringGroups::none());

        $vote = (new UserVoter())->vote(ConnectedUser::token('SADM'), $user, ['ROLE_SADM']);

        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $vote);
    }
}
