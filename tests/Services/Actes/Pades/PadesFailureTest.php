<?php

declare(strict_types=1);

namespace S2low\Tests\Services\Actes\Pades;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use S2low\Enum\PadesFailureReason;
use S2low\Exceptions\PadesFailureException;
use S2low\Services\Actes\Pades\PadesFailure;

class PadesFailureTest extends TestCase
{
    public function testExplainsAnUnknownFailureWithItsTechnicalReason(): void
    {
        $failure = new PadesFailure(PadesFailureReason::Unknown, ' unsupported certificate purpose');

        $this->assertSame('unsupported certificate purpose', $failure->explanation());
    }

    public function testExceptionMessageListsEveryFailure(): void
    {
        $exception = new PadesFailureException([
            new PadesFailure(PadesFailureReason::DocumentModified, 'Signed content does not match signature'),
            new PadesFailure(PadesFailureReason::CertificateRevoked, 'Certificat révoqué'),
        ]);

        $this->assertSame(
            'document modifié après sa signature ; certificat révoqué à la date de signature',
            $exception->getMessage()
        );
    }

    public function testRefusesAnExceptionWithoutFailure(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PadesFailureException([]);
    }
}
