<?php

declare(strict_types=1);

namespace S2low\Exceptions;

use RuntimeException;

final class UnknownUserException extends RuntimeException
{
    public static function of(int $userId): self
    {
        return new self("Utilisateur $userId introuvable");
    }
}
