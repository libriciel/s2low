<?php

declare(strict_types=1);

namespace S2low\Tests\Services\Actes\Pades;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use S2low\Services\Actes\Pades\SignatureIdentity;

class SignatureIdentityTest extends TestCase
{
    public function testDescribesASignatureWithItsSignerAndDate(): void
    {
        $signature = new SignatureIdentity(
            'LOPES_Celine',
            new DateTimeImmutable('2017-08-09 10:50', new DateTimeZone('Europe/Paris'))
        );

        $this->assertTrue($signature->isKnown());
        $this->assertSame('signature de LOPES_Celine du 09/08/2017', $signature->describe());
    }

    public function testDescribesASignatureKnownOnlyByItsDate(): void
    {
        $signature = new SignatureIdentity(null, new DateTimeImmutable('2026-12-07 10:00'));

        $this->assertTrue($signature->isKnown());
        $this->assertSame('signature du 07/12/2026', $signature->describe());
    }

    public function testTreatsABlankSignerAsUnknown(): void
    {
        $signature = new SignatureIdentity('  ');

        $this->assertNull($signature->signer);
        $this->assertFalse($signature->isKnown());
    }
}
