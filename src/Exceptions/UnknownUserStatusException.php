<?php

declare(strict_types=1);

namespace S2low\Exceptions;

use UnexpectedValueException;

final class UnknownUserStatusException extends UnexpectedValueException
{
    public static function of(int $userId, ?int $status): self
    {
        $value = $status === null ? 'absent' : (string) $status . ' inconnu';

        return new self("Utilisateur $userId : état $value (users.status)");
    }
}
