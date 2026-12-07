<?php

declare(strict_types=1);

namespace S2low\Services\Actes\Pades;

use RuntimeException;

final class PdfRewriteDetector
{
    private const BYTE_RANGE_PATTERN = '/\/ByteRange\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*\]/';

    public function isRewrittenAfterSigning(string $pdfPath): bool
    {
        $content = $this->read($pdfPath);
        if (preg_match_all(self::BYTE_RANGE_PATTERN, $content, $byteRanges, PREG_SET_ORDER) === false) {
            throw new RuntimeException("Recherche des signatures impossible dans $pdfPath : " . preg_last_error_msg());
        }
        foreach ($byteRanges as $byteRange) {
            $contentsStart = (int)$byteRange[1] + (int)$byteRange[2];
            $contentsEnd = (int)$byteRange[3];
            if ($this->isContentsMissingAt($content, $contentsStart, $contentsEnd)) {
                return true;
            }
        }
        return false;
    }

    private function read(string $pdfPath): string
    {
        if (!is_file($pdfPath) || !is_readable($pdfPath)) {
            throw new RuntimeException("PDF illisible : $pdfPath");
        }
        $content = file_get_contents($pdfPath);
        if ($content === false) {
            throw new RuntimeException("PDF illisible : $pdfPath");
        }
        return $content;
    }

    private function isContentsMissingAt(string $content, int $start, int $end): bool
    {
        if ($start >= $end || $end > strlen($content)) {
            return false;
        }
        return $content[$start] !== '<' || $content[$end - 1] !== '>';
    }
}
