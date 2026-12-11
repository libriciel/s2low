<?php

declare(strict_types=1);

namespace S2low\Tests\Security\Voter;

use S2low\Security\SecurityUser;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final readonly class ConnectedUser
{
    public const int OWN_AUTHORITY = 1;
    public const int OWN_GROUP = 1;
    public const int OTHER_GROUP = 2;

    public static function token(string $role, ?int $groupId = null, int $authorityId = self::OWN_AUTHORITY): TokenInterface
    {
        $user = new SecurityUser([
            'id' => 13,
            'role' => $role,
            'authority_id' => $authorityId,
            'authority_group_id' => $groupId,
            'login' => '',
            'password' => '',
        ]);

        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    public static function anonymous(): TokenInterface
    {
        return new NullToken();
    }
}
