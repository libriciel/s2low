<?php

declare(strict_types=1);

namespace S2low\Exceptions;

use UnexpectedValueException;

final class UnknownUserRoleException extends UnexpectedValueException
{
    public static function of(int $userId, string $role): self
    {
        return new self("Rôle $role inconnu (utilisateur $userId)");
    }
}
