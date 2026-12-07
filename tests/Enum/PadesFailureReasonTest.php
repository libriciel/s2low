<?php

declare(strict_types=1);

namespace S2low\Tests\Enum;

use PHPUnit\Framework\TestCase;
use S2low\Enum\PadesFailureReason;

class PadesFailureReasonTest extends TestCase
{
    /**
     * @dataProvider padesValidSignatures
     */
    public function testResolvesTheReasonGivenByPadesValid(
        object $signature,
        PadesFailureReason $expectedReason
    ): void {
        $this->assertSame($expectedReason, PadesFailureReason::fromPadesValidSignature($signature));
    }

    public function padesValidSignatures(): iterable
    {
        yield 'contenu modifié' => [
            (object)['invalidityReason' => 'Signed content does not match signature', 'signingCert' => 'MIIC'],
            PadesFailureReason::DocumentModified,
        ];
        yield 'vérification impossible, sans certificat' => [
            (object)['invalidityReason' => 'Signed content does not match signature', 'signingCert' => ''],
            PadesFailureReason::UnverifiableSignature,
        ];
        yield 'signature endommagée' => [
            (object)['invalidityReason' => 'Signature data has been tampered with', 'signingCert' => 'MIIC'],
            PadesFailureReason::DamagedSignature,
        ];
        yield 'structure illisible' => [
            (object)['invalidityReason' => 'Invalid signature data structure', 'signingCert' => null],
            PadesFailureReason::UnreadableSignature,
        ];
        yield 'raison absente' => [
            (object)['signingCert' => 'MIIC'],
            PadesFailureReason::InvalidSignature,
        ];
        yield 'raison inconnue' => [
            (object)['invalidityReason' => 'Some new reason', 'signingCert' => 'MIIC'],
            PadesFailureReason::Unknown,
        ];
    }

    /**
     * @dataProvider certificateErrors
     */
    public function testResolvesTheReasonOfACertificateError(string $error, PadesFailureReason $expectedReason): void
    {
        $this->assertSame($expectedReason, PadesFailureReason::fromCertificateError($error));
    }

    public function certificateErrors(): iterable
    {
        yield 'openssl expiré' => [' certificate has expired', PadesFailureReason::CertificateOutsideValidityPeriod];
        yield 'openssl pas encore valide' => [
            ' certificate is not yet valid',
            PadesFailureReason::CertificateOutsideValidityPeriod,
        ];
        yield 'openssl révoqué' => [' certificate revoked', PadesFailureReason::CertificateRevoked];
        yield 'liste de révocation S2low' => ['Certificat révoqué', PadesFailureReason::CertificateRevoked];
        yield 'autre erreur openssl' => [' unsupported certificate purpose', PadesFailureReason::Unknown];
    }

    public function testExplainsAKnownReasonWithoutTheTechnicalReason(): void
    {
        $this->assertSame(
            'document modifié après sa signature',
            PadesFailureReason::DocumentModified->explanation('Signed content does not match signature')
        );
    }

    public function testExplainsAnUnknownReasonWithTheTechnicalReason(): void
    {
        $this->assertSame('Some new reason', PadesFailureReason::Unknown->explanation('Some new reason'));
    }

    public function testExplainsAnUnknownReasonWithoutTechnicalReason(): void
    {
        $this->assertSame('erreur non précisée', PadesFailureReason::Unknown->explanation(''));
    }

    public function testExplanationsSurviveTheIso88591ConversionOfTheStatusApi(): void
    {
        foreach (PadesFailureReason::cases() as $reason) {
            $explanation = $reason->explanation('raison technique');
            $latin1 = mb_convert_encoding($explanation, 'ISO-8859-1', 'UTF-8');
            $roundTrip = mb_convert_encoding($latin1, 'UTF-8', 'ISO-8859-1');

            $this->assertSame($explanation, $roundTrip, $reason->name);
        }
    }
}
