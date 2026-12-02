<?php

declare(strict_types=1);

namespace S2lowLegacy\Class;

use InvalidArgumentException;

final class FilePartition
{
    public function __construct(
        private readonly int $index,
        private readonly int $count
    ) {
        if ($count < 1) {
            throw new InvalidArgumentException("Le nombre de partitions doit être au moins 1, $count reçu");
        }
        if ($index < 0 || $index >= $count) {
            throw new InvalidArgumentException(
                sprintf("L'index de partition doit être compris entre 0 et %d, %d reçu", $count - 1, $index)
            );
        }
    }

    public function contains(string $filename): bool
    {
        return crc32($filename) % $this->count === $this->index;
    }
}
