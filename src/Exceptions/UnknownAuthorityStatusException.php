<?php

declare(strict_types=1);

namespace S2low\Exceptions;

use UnexpectedValueException;

final class UnknownAuthorityStatusException extends UnexpectedValueException
{
    public static function of(int $authorityId, ?int $status): self
    {
        $value = $status === null ? 'absent' : (string) $status . ' inconnu';

        return new self("Collectivité $authorityId : état $value (authorities.status)");
    }
}
