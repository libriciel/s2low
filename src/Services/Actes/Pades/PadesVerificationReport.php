<?php

declare(strict_types=1);

namespace S2low\Services\Actes\Pades;

use InvalidArgumentException;

final class PadesVerificationReport
{
    public readonly array $invalidPdfs;

    public function __construct(public readonly int $pdfCount, InvalidPdf ...$invalidPdfs)
    {
        if (count($invalidPdfs) > $pdfCount) {
            throw new InvalidArgumentException(
                sprintf('%d PDF en erreur pour seulement %d PDF vérifiés', count($invalidPdfs), $pdfCount)
            );
        }
        $this->invalidPdfs = array_values($invalidPdfs);
    }

    public function hasInvalidPdf(): bool
    {
        return $this->invalidPdfs !== [];
    }

    public function describe(): string
    {
        $lines = [sprintf('%d PDF sur %d en erreur', count($this->invalidPdfs), $this->pdfCount)];
        foreach ($this->invalidPdfs as $invalidPdf) {
            $lines[] = '- ' . $invalidPdf->describe();
        }
        return implode("\n", $lines);
    }
}
