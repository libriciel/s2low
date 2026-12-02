<?php

declare(strict_types=1);

namespace S2lowLegacy\Class;

use InvalidArgumentException;

final class FilePartition
{
    public function __construct(
        private readonly int $index,
        private readonly int $partitionCount
    ) {
        if ($partitionCount < 1) {
            throw new InvalidArgumentException("Le nombre de partitions doit être au moins 1, $partitionCount reçu");
        }
        if ($index < 0 || $index >= $partitionCount) {
            throw new InvalidArgumentException(
                sprintf("L'index de partition doit être compris entre 0 et %d, %d reçu", $partitionCount - 1, $index)
            );
        }
    }

    public function contains(string $filename): bool
    {
        return $this->partitionIndexOf($filename) === $this->index;
    }

    private function partitionIndexOf(string $filename): int
    {
        $filenameFingerprint = crc32($filename);

        return $filenameFingerprint % $this->partitionCount;
    }
}
