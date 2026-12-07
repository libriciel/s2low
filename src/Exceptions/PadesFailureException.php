<?php

declare(strict_types=1);

namespace S2low\Exceptions;

use Exception;
use InvalidArgumentException;
use S2low\Services\Actes\Pades\PadesFailure;
use Throwable;

final class PadesFailureException extends Exception
{
    private readonly array $failures;

    public function __construct(array $failures, ?Throwable $previous = null)
    {
        if ($failures === []) {
            throw new InvalidArgumentException('Une PadesFailureException porte au moins une erreur');
        }
        $this->failures = array_values($failures);
        parent::__construct(
            implode(' ; ', array_map(
                static fn(PadesFailure $failure): string => $failure->explanation(),
                $this->failures
            )),
            0,
            $previous
        );
    }

    public function getFailures(): array
    {
        return $this->failures;
    }
}
