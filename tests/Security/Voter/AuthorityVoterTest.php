<?php

declare(strict_types=1);

namespace S2low\Tests\Security\Voter;

use PHPUnit\Framework\TestCase;
use S2low\DTO\AdministeringGroups;
use S2low\Enum\AdministeredModule;
use S2low\Security\Voter\AuthorityAttribute;
use S2low\Security\Voter\AuthorityScope;
use S2low\Security\Voter\AuthorityVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class AuthorityVoterTest extends TestCase
{
    /**
     * @dataProvider rolesFacingAuthorities
     */
    public function testGrantsTheAdministrationOfAnAuthorityAccordingToItsScope(
        TokenInterface $token,
        ?AuthorityScope $authority,
        int $expectedVote,
    ): void {
        $vote = (new AuthorityVoter())->vote($token, $authority, [AuthorityAttribute::Administer]);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingAuthorities(): iterable
    {
        $granted = VoterInterface::ACCESS_GRANTED;
        $denied = VoterInterface::ACCESS_DENIED;
        $authorities = [
            'sa collectivité, administrée par son groupe' => self::authority(ConnectedUser::OWN_AUTHORITY, AdministeredModule::ACTES, ConnectedUser::OWN_GROUP),
            'sa collectivité, sans groupe' => AuthorityScope::existing(ConnectedUser::OWN_AUTHORITY, AdministeringGroups::none()),
            'une autre collectivité dont son groupe administre Helios' => self::authority(2, AdministeredModule::HELIOS, ConnectedUser::OWN_GROUP),
            'une autre collectivité administrée par un autre groupe' => self::authority(3, AdministeredModule::ACTES, ConnectedUser::OTHER_GROUP),
            'une autre collectivité sans groupe' => AuthorityScope::existing(4, AdministeringGroups::none()),
            'une collectivité inexistante' => AuthorityScope::unknown(),
            'aucune collectivité' => null,
        ];
        $expectations = [
            'super admin' => [ConnectedUser::token('SADM'), [1, 1, 1, 1, 1, 1, 0]],
            'admin de groupe' => [ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP), [1, 0, 1, 0, 0, 0, 0]],
            'admin de groupe sans groupe' => [ConnectedUser::token('GADM'), [1, 1, 0, 0, 0, 0, 0]],
            'admin de collectivité' => [ConnectedUser::token('ADM'), [1, 1, 0, 0, 0, 0, 0]],
            'utilisateur' => [ConnectedUser::token('USER'), [0, 0, 0, 0, 0, 0, 0]],
            'archiviste' => [ConnectedUser::token('ARCH'), [0, 0, 0, 0, 0, 0, 0]],
            'rôle inconnu' => [ConnectedUser::token('INCONNU'), [0, 0, 0, 0, 0, 0, 0]],
            'personne de connecté' => [ConnectedUser::anonymous(), [0, 0, 0, 0, 0, 0, 0]],
        ];
        foreach ($expectations as $role => [$token, $grantedByAuthority]) {
            foreach (array_keys($authorities) as $index => $label) {
                yield "$role, $label" => [$token, $authorities[$label], $grantedByAuthority[$index] === 1 ? $granted : $denied];
            }
        }
    }

    /**
     * @dataProvider rolesFacingHeliosOfAuthorities
     */
    public function testGrantsHeliosOfAnAuthorityAccordingToItsHeliosGroup(
        TokenInterface $token,
        ?AuthorityScope $authority,
        int $expectedVote,
    ): void {
        $vote = (new AuthorityVoter())->vote($token, $authority, [AuthorityAttribute::AccessHelios]);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingHeliosOfAuthorities(): iterable
    {
        $authorities = [
            'sa collectivité, sans groupe' => AuthorityScope::existing(ConnectedUser::OWN_AUTHORITY, AdministeringGroups::none()),
            'une autre collectivité dont son groupe administre Helios' => self::authority(2, AdministeredModule::HELIOS, ConnectedUser::OWN_GROUP),
            'une autre collectivité dont son groupe administre Actes seulement' => self::authority(3, AdministeredModule::ACTES, ConnectedUser::OWN_GROUP),
            'une autre collectivité dont un autre groupe administre Helios' => self::authority(4, AdministeredModule::HELIOS, ConnectedUser::OTHER_GROUP),
            'une collectivité inexistante' => AuthorityScope::unknown(),
            'aucune collectivité' => null,
        ];
        $expectations = [
            'super admin' => [ConnectedUser::token('SADM'), [1, 1, 1, 1, 1, 0]],
            'admin de groupe' => [ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP), [1, 1, 0, 0, 0, 0]],
            'admin de groupe sans groupe' => [ConnectedUser::token('GADM'), [1, 0, 0, 0, 0, 0]],
            'admin de collectivité' => [ConnectedUser::token('ADM', ConnectedUser::OWN_GROUP), [1, 0, 0, 0, 0, 0]],
            'utilisateur' => [ConnectedUser::token('USER'), [1, 0, 0, 0, 0, 0]],
            'archiviste' => [ConnectedUser::token('ARCH'), [1, 0, 0, 0, 0, 0]],
            'rôle inconnu' => [ConnectedUser::token('INCONNU'), [1, 0, 0, 0, 0, 0]],
            'personne de connecté' => [ConnectedUser::anonymous(), [0, 0, 0, 0, 0, 0]],
        ];

        return self::votesByAuthority($authorities, $expectations);
    }

    /**
     * @dataProvider rolesFacingTheirOwnAuthority
     */
    public function testGrantsOnlyTheAuthorityOfTheConnectedUser(
        TokenInterface $token,
        ?AuthorityScope $authority,
        int $expectedVote,
    ): void {
        $vote = (new AuthorityVoter())->vote($token, $authority, [AuthorityAttribute::Own]);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingTheirOwnAuthority(): iterable
    {
        $authorities = [
            'sa collectivité' => AuthorityScope::existing(ConnectedUser::OWN_AUTHORITY, AdministeringGroups::none()),
            'une autre collectivité administrée par son groupe' => self::authority(2, AdministeredModule::HELIOS, ConnectedUser::OWN_GROUP),
            'une collectivité inexistante' => AuthorityScope::unknown(),
            'aucune collectivité' => null,
        ];
        $expectations = [
            'super admin' => [ConnectedUser::token('SADM'), [1, 0, 0, 0]],
            'admin de groupe' => [ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP), [1, 0, 0, 0]],
            'admin de collectivité' => [ConnectedUser::token('ADM'), [1, 0, 0, 0]],
            'utilisateur' => [ConnectedUser::token('USER'), [1, 0, 0, 0]],
            'archiviste' => [ConnectedUser::token('ARCH'), [1, 0, 0, 0]],
            'rôle inconnu' => [ConnectedUser::token('INCONNU'), [1, 0, 0, 0]],
            'personne de connecté' => [ConnectedUser::anonymous(), [0, 0, 0, 0]],
        ];

        return self::votesByAuthority($authorities, $expectations);
    }

    /**
     * @dataProvider rolesFacingAuthoritiesWithoutGrouplessRestriction
     */
    public function testGrantsTheAdministrationOfAnAuthorityWithoutRestrictingAGrouplessGroupAdmin(
        TokenInterface $token,
        ?AuthorityScope $authority,
        int $expectedVote,
    ): void {
        $vote = (new AuthorityVoter())->vote($token, $authority, [AuthorityAttribute::AdministerWithoutGrouplessRestriction]);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingAuthoritiesWithoutGrouplessRestriction(): iterable
    {
        $authorities = [
            'sa collectivité, administrée par son groupe' => self::authority(ConnectedUser::OWN_AUTHORITY, AdministeredModule::ACTES, ConnectedUser::OWN_GROUP),
            'sa collectivité, sans groupe' => AuthorityScope::existing(ConnectedUser::OWN_AUTHORITY, AdministeringGroups::none()),
            'une autre collectivité dont son groupe administre Helios' => self::authority(2, AdministeredModule::HELIOS, ConnectedUser::OWN_GROUP),
            'une autre collectivité administrée par un autre groupe' => self::authority(3, AdministeredModule::ACTES, ConnectedUser::OTHER_GROUP),
            'une autre collectivité sans groupe' => AuthorityScope::existing(4, AdministeringGroups::none()),
            'une collectivité en création' => AuthorityScope::unknown(),
            'aucune collectivité' => null,
        ];
        $expectations = [
            'super admin' => [ConnectedUser::token('SADM'), [1, 1, 1, 1, 1, 1, 0]],
            'admin de groupe' => [ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP), [1, 0, 1, 0, 0, 1, 0]],
            'admin de groupe sans groupe' => [ConnectedUser::token('GADM'), [1, 1, 1, 1, 1, 1, 0]],
            'admin de collectivité' => [ConnectedUser::token('ADM', ConnectedUser::OWN_GROUP), [1, 1, 0, 0, 0, 0, 0]],
            'utilisateur' => [ConnectedUser::token('USER'), [0, 0, 0, 0, 0, 0, 0]],
            'archiviste' => [ConnectedUser::token('ARCH'), [0, 0, 0, 0, 0, 0, 0]],
            'rôle inconnu' => [ConnectedUser::token('INCONNU'), [0, 0, 0, 0, 0, 0, 0]],
            'personne de connecté' => [ConnectedUser::anonymous(), [0, 0, 0, 0, 0, 0, 0]],
        ];

        return self::votesByAuthority($authorities, $expectations);
    }

    /**
     * @dataProvider rolesFacingActesOfAuthorities
     */
    public function testGrantsActesOfAnAuthorityAccordingToItsActesGroup(
        TokenInterface $token,
        ?AuthorityScope $authority,
        int $expectedVote,
    ): void {
        $vote = (new AuthorityVoter())->vote($token, $authority, [AuthorityAttribute::AdministerActes]);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingActesOfAuthorities(): iterable
    {
        $authorities = [
            'une collectivité dont son groupe administre Actes' => self::authority(2, AdministeredModule::ACTES, ConnectedUser::OWN_GROUP),
            'sa collectivité dont son groupe administre Helios seulement' => self::authority(ConnectedUser::OWN_AUTHORITY, AdministeredModule::HELIOS, ConnectedUser::OWN_GROUP),
            'une collectivité dont un autre groupe administre Actes' => self::authority(3, AdministeredModule::ACTES, ConnectedUser::OTHER_GROUP),
            'une collectivité sans groupe' => AuthorityScope::existing(4, AdministeringGroups::none()),
            'une collectivité inexistante' => AuthorityScope::unknown(),
            'aucune collectivité' => null,
        ];
        $expectations = [
            'super admin' => [ConnectedUser::token('SADM'), [1, 1, 1, 1, 1, 0]],
            'admin de groupe' => [ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP), [1, 0, 0, 0, 0, 0]],
            'admin de groupe sans groupe' => [ConnectedUser::token('GADM'), [0, 0, 0, 0, 0, 0]],
            'admin de collectivité' => [ConnectedUser::token('ADM', ConnectedUser::OWN_GROUP), [0, 0, 0, 0, 0, 0]],
            'utilisateur' => [ConnectedUser::token('USER', ConnectedUser::OWN_GROUP), [0, 0, 0, 0, 0, 0]],
            'archiviste' => [ConnectedUser::token('ARCH'), [0, 0, 0, 0, 0, 0]],
            'rôle inconnu' => [ConnectedUser::token('INCONNU'), [0, 0, 0, 0, 0, 0]],
            'personne de connecté' => [ConnectedUser::anonymous(), [0, 0, 0, 0, 0, 0]],
        ];

        return self::votesByAuthority($authorities, $expectations);
    }

    public function testAbstainsOnAnotherAttribute(): void
    {
        $vote = (new AuthorityVoter())->vote(ConnectedUser::token('SADM'), AuthorityScope::unknown(), ['ROLE_SADM']);

        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $vote);
    }

    private static function authority(int $id, AdministeredModule $module, int $groupId): AuthorityScope
    {
        return AuthorityScope::existing($id, AdministeringGroups::none()->designate($module, $groupId));
    }

    private static function votesByAuthority(array $authorities, array $expectations): iterable
    {
        foreach ($expectations as $role => [$token, $grantedByAuthority]) {
            foreach (array_keys($authorities) as $index => $label) {
                $vote = $grantedByAuthority[$index] === 1 ? VoterInterface::ACCESS_GRANTED : VoterInterface::ACCESS_DENIED;
                yield "$role, $label" => [$token, $authorities[$label], $vote];
            }
        }
    }
}
