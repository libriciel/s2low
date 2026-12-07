<?php

declare(strict_types=1);

namespace PHPUnit\class;

use DateTime;
use Exception;
use PHPUnit\Framework\MockObject\MockObject;
use S2low\Enum\PadesFailureReason;
use S2low\Exceptions\PadesFailureException;
use S2low\Services\Actes\Pades\PadesFailure;
use S2lowLegacy\Class\RecoverableException;
use S2lowLegacy\Class\VerifyPadesSignature;
use S2lowLegacy\Class\VerifyPemCertificate;
use S2lowLegacy\Class\VerifyPemCertificateFactory;
use S2lowLegacy\Lib\PemCertificate;
use S2lowLegacy\Lib\PemCertificateFactory;
use S2lowTestCase;
use stdClass;

class VerifyPadesSignatureTest extends S2lowTestCase
{
    private MockObject|VerifyPemCertificate $verifyPemCertificateMock;
    private VerifyPadesSignature $verifyPadesSignatureWithMock;
    private VerifyPadesSignature $verifyPadesSignature;
    private MockObject|PemCertificate $pemCertificateMock;

    private function getSignature(
        bool $valid = true,
        string $signingCert = 'certificat',
        string $signatureDate = '1502268600000'
    ): stdClass|MockObject {
        $signature = $this->getMockBuilder(stdClass::class)
            ->disableOriginalConstructor()
            ->getMock();

        $signature->valid = $valid;
        $signature->signingCert = $signingCert;
        $signature->signatureDate = $signatureDate;

        return $signature;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->verifyPemCertificateMock = $this->getMockBuilder(VerifyPemCertificate::class)
            ->disableOriginalConstructor()
            ->getMock();

        $verifyPemCertificateFactoryMock = $this->getMockBuilder(VerifyPemCertificateFactory::class)
            ->disableOriginalConstructor()
            ->getMock();

        $verifyPemCertificateFactoryMock->method('get')->willReturn($this->verifyPemCertificateMock);

        $this->pemCertificateMock = $this->getMockBuilder(PemCertificate::class)
            ->disableOriginalConstructor()
            ->getMock();

        $pemCertificateFactoryMock = $this->getMockBuilder(PemCertificateFactory::class)
            ->disableOriginalConstructor()
            ->getMock();

        $pemCertificateFactoryMock->method('getFromMinimalString')
            ->willReturn($this->pemCertificateMock);

        $this->verifyPadesSignatureWithMock = new VerifyPadesSignature(
            'pathToValidCA',
            $verifyPemCertificateFactoryMock,
            $pemCertificateFactoryMock
        );

        $verifyPemCertificateFactory = new VerifyPemCertificateFactory();

        $this->verifyPadesSignature = new VerifyPadesSignature(
            __DIR__ . '/../lib/fixtures/validca/',
            $verifyPemCertificateFactory,
            new PemCertificateFactory()
        );
    }

    /**
     * @throws Exception
     */
    public function testValidateSigned()
    {
        $signature = json_decode(
            file_get_contents(__DIR__ . '/fixtures/signature-pades/return-courrier-signe.json')
        )->signatures[0];

        $this->expectNotToPerformAssertions();
        $this->verifyPadesSignature->validateSignature($signature);
    }

    /**
     * @throws Exception
     */
    public function testNotValidateSigned()
    {
        $signature = json_decode(
            file_get_contents(__DIR__ . '/fixtures/signature-pades/return-courrier-alter.json')
        )->signatures[0];
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('signature non valide');
        $this->verifyPadesSignature->validateSignature($signature);
    }

    /**
     * @throws Exception
     */
    public function testNotValidateAlteredSignature()
    {
        $signature = json_decode(
            file_get_contents(__DIR__ . '/fixtures/signature-pades/return-courrier-alter.json')
        )->signatures[0];
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('signature non valide');
        $this->verifyPadesSignature->validateSignature($signature);
    }

    //Unit tests
    // checkNecessaryFields

    /**
     * @dataProvider missingNecessaryFieldsProvider
     */

    public function testMissingNecessaryFields($signature, $exceptionMessage)
    {

        $this->expectException(Exception::class);
        $this->expectExceptionMessage($exceptionMessage);
        $this->verifyPadesSignatureWithMock->validateSignature($signature);
    }

    public function missingNecessaryFieldsProvider(): array
    {
        return [
            [
                $this->getSignature(false, '', ''),
                'signature non valide'
            ],
            [
                $this->getSignature(true, '', ''),
                'certificat du signataire absent de la signature'
            ],
            [
                $this->getSignature(true, 'certificat', ''),
                'date de signature absente'
            ]
        ];
    }

    // checkCertificateWasValidAtSignatureTime

    /**
     * @throws \Exception
     */
    public function testCertificateWasValidOnSignature()
    {
        $this->expectNotToPerformAssertions();
        $this->verifyPadesSignatureWithMock->validateSignature($this->getSignature());
    }

    /**
     * @throws Exception
     */
    public function testCertificateWasInvalidOnSignature()
    {
        $date = new DateTime();
        $date->setTimestamp(1502268600);
        $this->pemCertificateMock
            ->expects(static::once())
            ->method('checkCertificateIsValidAtDate')
            ->with($date);

        $this->verifyPadesSignatureWithMock->validateSignature($this->getSignature());
    }

    /**
     * @throws Exception
     */
    public function testCertificateDateInvalidGoesThrough()
    {
        $this->pemCertificateMock
            ->method('checkCertificateIsValidAtDate')
            ->willThrowException(new Exception('CkSugdE3ETSh9xhQ'));

        $failure = $this->getFailure($this->verifyPadesSignatureWithMock, $this->getSignature());

        $this->assertSame(PadesFailureReason::CertificateOutsideValidityPeriod, $failure->reason);
        $this->assertSame('CkSugdE3ETSh9xhQ', $failure->technicalReason);
    }

    /**
     * @throws \Exception
     */
    public function testcheckCertificatecheckCertificateWithOpenSSLIsCalled()
    {
        $this->verifyPemCertificateMock
            ->expects(static::once())
            ->method('checkCertificateWithOpenSSL')
            ->with(
                static::stringContains(
                    '/s2low_valid_certifcate_'
                ),
                static::equalTo(VerifyPemCertificate::CERTIFICATE_CHAIN_ERRORS)
            );

        $this->verifyPadesSignatureWithMock->validateSignature($this->getSignature());
    }

    public function testcheckCertificateWithOpenSSLExceptionGoesThrough()
    {
        $this->verifyPemCertificateMock
            ->method('checkCertificateWithOpenSSL')
            ->willThrowException(new Exception('Exception de test LahgnjCM'));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Exception de test LahgnjCM');
        $this->verifyPadesSignatureWithMock->validateSignature($this->getSignature());
    }

    public function testReportsSignerAndDateOfADocumentModifiedAfterSignature(): void
    {
        $failure = $this->getFailure(
            $this->verifyPadesSignature,
            $this->getPadesValidSignature('pades-valid-1.4.10-courrier-alter.json')
        );

        $this->assertSame(PadesFailureReason::DocumentModified, $failure->reason);
        $this->assertSame('Signed content does not match signature', $failure->technicalReason);
        $this->assertSame('LOPES_Celine', $failure->signature->signer);
        $this->assertSame('09/08/2017 10:50', $failure->signature->signedAt?->format('d/m/Y H:i'));
    }

    public function testReportsAnUnreadableSignatureWithoutSignerNorDate(): void
    {
        $failure = $this->getFailure(
            $this->verifyPadesSignature,
            $this->getPadesValidSignature('pades-valid-1.4.10-rsa-pss.json')
        );

        $this->assertSame(PadesFailureReason::UnreadableSignature, $failure->reason);
        $this->assertNull($failure->signature->signer);
        $this->assertNull($failure->signature->signedAt);
    }

    public function testReportsADamagedSignature(): void
    {
        $failure = $this->getFailure(
            $this->verifyPadesSignature,
            $this->getPadesValidSignature('pades-valid-1.4.10-hex-retour-ligne.json')
        );

        $this->assertSame(PadesFailureReason::DamagedSignature, $failure->reason);
        $this->assertSame('Test SHA256withRSA', $failure->signature->signer);
    }

    public function testReportsARevokedCertificate(): void
    {
        $this->verifyPemCertificateMock
            ->method('checkCertificateWithOpenSSL')
            ->willThrowException(new Exception('Certificat révoqué'));

        $failure = $this->getFailure($this->verifyPadesSignatureWithMock, $this->getSignature());

        $this->assertSame(PadesFailureReason::CertificateRevoked, $failure->reason);
    }

    public function testKeepsTheRawOpensslErrorWhenItIsNotRecognized(): void
    {
        $this->verifyPemCertificateMock
            ->method('checkCertificateWithOpenSSL')
            ->willThrowException(new Exception(' unsupported certificate purpose'));

        $failure = $this->getFailure($this->verifyPadesSignatureWithMock, $this->getSignature());

        $this->assertSame(PadesFailureReason::Unknown, $failure->reason);
        $this->assertSame('unsupported certificate purpose', $failure->explanation());
    }

    public function testReportsAnUnreadableCertificate(): void
    {
        $verifyPadesSignature = new VerifyPadesSignature(
            __DIR__ . '/../lib/fixtures/validca/',
            new VerifyPemCertificateFactory(),
            new PemCertificateFactory()
        );

        $failure = $this->getFailure($verifyPadesSignature, $this->getSignature(true, 'pas un certificat'));

        $this->assertSame(PadesFailureReason::UnreadableCertificate, $failure->reason);
    }

    public function testDoesNotTurnARecoverableExceptionIntoAFailure(): void
    {
        $this->verifyPemCertificateMock
            ->method('checkCertificateWithOpenSSL')
            ->willThrowException(new RecoverableException('openssl interrompu'));

        $this->expectException(RecoverableException::class);
        $this->expectExceptionMessage('openssl interrompu');
        $this->verifyPadesSignatureWithMock->validateSignature($this->getSignature());
    }

    private function getPadesValidSignature(string $fixture): stdClass
    {
        return json_decode(
            file_get_contents(__DIR__ . '/fixtures/signature-pades/' . $fixture),
            flags: JSON_THROW_ON_ERROR
        )->signatures[0];
    }

    private function getFailure(VerifyPadesSignature $verifyPadesSignature, object $signature): PadesFailure
    {
        try {
            $verifyPadesSignature->validateSignature($signature);
        } catch (PadesFailureException $e) {
            $this->assertCount(1, $e->getFailures());
            return $e->getFailures()[0];
        }
        $this->fail('Une PadesFailureException était attendue');
    }
}
