<?php

declare(strict_types=1);

namespace S2low\Tests\Security\Voter;

use PHPUnit\Framework\TestCase;
use S2low\Security\Voter\AdministrationAttribute;
use S2low\Security\Voter\AdministrationVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class AdministrationVoterTest extends TestCase
{
    /**
     * @dataProvider rolesFacingAdministration
     */
    public function testGrantsAdministrationAccordingToTheRole(
        TokenInterface $token,
        AdministrationAttribute $attribute,
        int $expectedVote,
    ): void {
        $vote = (new AdministrationVoter())->vote($token, null, [$attribute]);

        static::assertSame($expectedVote, $vote);
    }

    public static function rolesFacingAdministration(): iterable
    {
        $granted = VoterInterface::ACCESS_GRANTED;
        $denied = VoterInterface::ACCESS_DENIED;
        $roles = [
            'super admin' => [ConnectedUser::token('SADM'), $granted, $granted, $granted, $denied, $denied],
            'admin de groupe' => [ConnectedUser::token('GADM', ConnectedUser::OWN_GROUP), $granted, $denied, $granted, $denied, $denied],
            'admin de groupe sans groupe' => [ConnectedUser::token('GADM'), $granted, $denied, $granted, $denied, $denied],
            'admin de collectivité' => [ConnectedUser::token('ADM'), $granted, $denied, $denied, $granted, $denied],
            'utilisateur' => [ConnectedUser::token('USER'), $denied, $denied, $denied, $denied, $denied],
            'archiviste' => [ConnectedUser::token('ARCH'), $denied, $denied, $denied, $denied, $granted],
            'rôle inconnu' => [ConnectedUser::token('INCONNU'), $denied, $denied, $denied, $denied, $denied],
            'rôle vide' => [ConnectedUser::token(''), $denied, $denied, $denied, $denied, $denied],
            'personne de connecté' => [ConnectedUser::anonymous(), $denied, $denied, $denied, $denied, $denied],
        ];
        foreach ($roles as $label => [$token, $anyAdmin, $superAdmin, $groupOrSuperAdmin, $authorityAdmin, $archivist]) {
            yield "$label, un administrateur" => [$token, AdministrationAttribute::AnyAdmin, $anyAdmin];
            yield "$label, super admin" => [$token, AdministrationAttribute::SuperAdmin, $superAdmin];
            yield "$label, admin de groupe ou super admin" => [$token, AdministrationAttribute::GroupOrSuperAdmin, $groupOrSuperAdmin];
            yield "$label, admin de collectivité" => [$token, AdministrationAttribute::AuthorityAdmin, $authorityAdmin];
            yield "$label, archiviste" => [$token, AdministrationAttribute::Archivist, $archivist];
        }
    }

    public function testAbstainsOnAnotherAttribute(): void
    {
        $vote = (new AdministrationVoter())->vote(ConnectedUser::token('SADM'), null, ['ROLE_SADM']);

        static::assertSame(VoterInterface::ACCESS_ABSTAIN, $vote);
    }
}
