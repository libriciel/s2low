<?php

declare(strict_types=1);

namespace S2low\Tests\Services\Actes\Pades;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use S2low\Services\Actes\Pades\PdfRewriteDetector;

class PdfRewriteDetectorTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../../../test/PHPUnit/class/fixtures/signature-pades/';

    private PdfRewriteDetector $detector;
    private string $temporaryPdf = '';

    protected function setUp(): void
    {
        $this->detector = new PdfRewriteDetector();
    }

    protected function tearDown(): void
    {
        if ($this->temporaryPdf !== '' && file_exists($this->temporaryPdf)) {
            unlink($this->temporaryPdf);
        }
    }

    public function testDetectsASignatureMovedByARewriteOfThePdf(): void
    {
        $this->assertTrue($this->detector->isRewrittenAfterSigning(self::FIXTURES . 'Courrier_signe_reecrit.pdf'));
    }

    public function testAcceptsAnIntactSignedPdf(): void
    {
        $this->assertFalse($this->detector->isRewrittenAfterSigning(self::FIXTURES . 'Courrier_signe.pdf'));
    }

    public function testAcceptsAPdfModifiedByAnIncrementalUpdateAfterSigning(): void
    {
        $this->assertFalse($this->detector->isRewrittenAfterSigning(self::FIXTURES . 'Courrier_alter.pdf'));
    }

    public function testAcceptsALineBreakInsideTheSignature(): void
    {
        $this->assertFalse(
            $this->detector->isRewrittenAfterSigning(self::FIXTURES . 'Courrier_signe_retour_ligne_hex.pdf')
        );
    }

    public function testIgnoresAnUnsignedPdf(): void
    {
        $this->assertFalse($this->detector->isRewrittenAfterSigning(self::FIXTURES . 'Courrier.pdf'));
    }

    public function testIgnoresAByteRangePointingBeyondTheEndOfTheFile(): void
    {
        $this->temporaryPdf = $this->writeTemporaryPdf("%PDF-1.4\n/ByteRange [0 10 99999 5]\n%%EOF\n");

        $this->assertFalse($this->detector->isRewrittenAfterSigning($this->temporaryPdf));
    }

    public function testFailsWhenThePdfCannotBeRead(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('/chemin/inexistant.pdf');

        $this->detector->isRewrittenAfterSigning('/chemin/inexistant.pdf');
    }

    private function writeTemporaryPdf(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf_rewrite_detector_');
        $this->assertNotFalse($path);
        $this->assertNotFalse(file_put_contents($path, $content));
        return $path;
    }
}
