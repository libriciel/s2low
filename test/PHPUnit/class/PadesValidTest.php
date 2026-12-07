<?php

declare(strict_types=1);

namespace PHPUnit\class;

use Exception;
use S2low\Enum\PadesFailureReason;
use S2low\Exceptions\PadesFailureException;
use S2low\Services\Actes\Pades\PadesFailure;
use S2low\Services\Actes\Pades\PdfRewriteDetector;
use S2low\Services\Actes\Pades\SignatureIdentity;
use S2lowLegacy\Class\CurlWrapper;
use S2lowLegacy\Class\CurlWrapperFactory;
use S2lowLegacy\Class\PadesValid;
use S2lowLegacy\Class\RecoverableException;
use S2lowLegacy\Class\VerifyPadesSignature;
use S2lowTestCase;

class PadesValidTest extends S2lowTestCase
{
    /**
     * @param string $returnString
     * @param string $lastHttpCode
     * @param string $lastError
     * @param string $lastOutput
     * @return PadesValid
     */

    private function createPadesValidForExceptions(string $returnString, string $lastHttpCode, string $lastError, string $lastOutput): PadesValid
    {
        $curlWrapperMock = $this->getMockBuilder(CurlWrapper::class)
            ->disableOriginalConstructor()
            ->getMock();

        $curlWrapperMock->method('get')
            ->willReturn($returnString);
        $curlWrapperMock->method('getLastHttpCode')
            ->willReturn($lastHttpCode);
        $curlWrapperMock->method('getLastError')
            ->willReturn($lastError);
        $curlWrapperMock->method('getLastOutput')
            ->willReturn($lastOutput);

        $curlWrapperFactoryMock = $this->getMockBuilder(CurlWrapperFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $curlWrapperFactoryMock->method('getNewInstance')
            ->willReturn($curlWrapperMock);

        $verifyPadesSignatureMock = $this->getMockBuilder(VerifyPadesSignature::class)
            ->disableOriginalConstructor()
            ->getMock();

        return new PadesValid('bli', $curlWrapperFactoryMock, $verifyPadesSignatureMock, new PdfRewriteDetector());
    }

    private function createPadesValidForValidation(
        ?string $exceptionMessage = null,
    ): PadesValid {
        $returnString = '{"signatures":["une signature"],"signed":true}';

        $curlWrapperMock = $this->getMockBuilder(CurlWrapper::class)
            ->disableOriginalConstructor()
            ->getMock();

        $curlWrapperMock->method('get')
            ->willReturn($returnString);

        $curlWrapperFactoryMock = $this->getMockBuilder(CurlWrapperFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $curlWrapperFactoryMock->method('getNewInstance')
            ->willReturn($curlWrapperMock);

        $verifyPadesSignatureMock = $this->getMockBuilder(VerifyPadesSignature::class)
            ->disableOriginalConstructor()
            ->getMock();

        if (! is_null($exceptionMessage)) {
            $verifyPadesSignatureMock->expects(
                static::exactly(1)
            )->method('validateSignature')->willThrowException(
                new Exception($exceptionMessage)
            )->with('une signature');
        } else {
            $verifyPadesSignatureMock->expects(
                static::exactly(1)
            )->method('validateSignature')
                ->with('une signature');
        }

        return new PadesValid('bli', $curlWrapperFactoryMock, $verifyPadesSignatureMock, new PdfRewriteDetector());
    }

    /**
     * @throws Exception
     */
    public function testValidateNotSigned()
    {

        $returnString = '{"signatures":[],"signed":false}';

        $lastError = '';
        $lastOutput = '';
        $lastHttpCode = '';

        $padesValid = $this->createPadesValidForExceptions($returnString, $lastHttpCode, $lastError, $lastOutput);

        static::assertFalse(
            $padesValid->validate(__DIR__ . '/fixtures/signature-pades/Courrier.pdf')
        );
    }

    /**
     * @dataProvider provider
     * @throws RecoverableException
     */
    public function testgetPadesValidResultExceptions(
        $returnString,
        $lastError,
        $lastOutput,
        $lastHttpCode,
        $exceptionClass,
        $exceptionMessage
    ) {

        $padesValid = $this->createPadesValidForExceptions(
            $returnString,
            $lastHttpCode,
            $lastError,
            $lastOutput
        );

        $this->expectException($exceptionClass);
        $this->expectExceptionMessage($exceptionMessage);
        $padesValid->validate(__DIR__ . '/fixtures/signature-pades/Courrier.pdf');
    }

    public function provider(): array
    {
        return[
            ['{"signatures":[],"signed":true}', '', '', '',Exception::class, 'Impossible de determiner si le fichier est signé'],
            ['{"signatures":[]}', '', '', '',Exception::class, 'Impossible de determiner si le fichier est signé'],
            ['', 'last error', 'last output', '404',Exception::class, 'last error last output'],
            ['', 'last error', 'last output', '',RecoverableException::class, 'last error last output'],
            ['uzye', '', '', '',Exception::class, 'Impossible de décoder le message de pades-valid : '],


        ];
    }

    /**
     * @throws RecoverableException
     */
    public function testvalidate()
    {
        $padesValid = $this->createPadesValidForValidation();

        static::assertTrue(
            $padesValid->validate('/vers/un/fichier')
        );
    }

    /**
     * @throws \S2lowLegacy\Class\RecoverableException
     */
    public function testValidateCertificateChecking()
    {
        $padesValid = $this->createPadesValidForValidation();

        static::assertTrue(
            $padesValid->validate('/vers/un/fichier')
        );
    }

    /**
     * @throws \S2lowLegacy\Class\RecoverableException
     */
    public function testWithoutCertificateChecking()
    {
        $padesValid = $this->createPadesValidForValidation();

        static::assertTrue(
            $padesValid->validate('/vers/un/fichier')
        );
    }

    /**
     * @throws \S2lowLegacy\Class\RecoverableException
     */
    public function testExceptionThrowGetsThrough()
    {
        $padesValid = $this->createPadesValidForValidation(
            'Une Exception'
        );

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Une Exception');

        $padesValid->validate('/vers/un/fichier');
    }

    public function testReportsTheFailuresOfAllSignatures(): void
    {
        $firstFailure = new PadesFailure(
            PadesFailureReason::DocumentModified,
            'Signed content does not match signature'
        );
        $secondFailure = new PadesFailure(PadesFailureReason::CertificateRevoked, 'Certificat révoqué');
        $padesValid = $this->createPadesValidWithTwoSignatures(
            new PadesFailureException([$firstFailure]),
            new PadesFailureException([$secondFailure])
        );

        try {
            $padesValid->validate('/vers/un/fichier');
            $this->fail('Une PadesFailureException était attendue');
        } catch (PadesFailureException $e) {
            $this->assertSame([$firstFailure, $secondFailure], $e->getFailures());
        }
    }

    public function testStopsOnRecoverableExceptionAfterAnInvalidSignature(): void
    {
        $padesValid = $this->createPadesValidWithTwoSignatures(
            new PadesFailureException([new PadesFailure(PadesFailureReason::InvalidSignature, '')]),
            new RecoverableException('openssl interrompu')
        );

        $this->expectException(RecoverableException::class);
        $this->expectExceptionMessage('openssl interrompu');
        $padesValid->validate('/vers/un/fichier');
    }

    public function testReportsAPdfRewrittenAfterSigningOnceForTheWholeFile(): void
    {
        $padesValid = $this->createPadesValidWithTwoSignatures(
            new PadesFailureException([$this->damagedSignature('Signataire A')]),
            new PadesFailureException([$this->damagedSignature('Signataire B')])
        );

        $failures = $this->collectFailures(
            $padesValid,
            __DIR__ . '/fixtures/signature-pades/Courrier_signe_reecrit.pdf'
        );

        $this->assertCount(1, $failures);
        $this->assertSame(PadesFailureReason::RewrittenAfterSigning, $failures[0]->reason);
        $this->assertFalse($failures[0]->signature->isKnown());
    }

    public function testKeepsTheDamagedSignaturesWhenThePdfIsNotRewritten(): void
    {
        $firstFailure = $this->damagedSignature('Signataire A');
        $secondFailure = $this->damagedSignature('Signataire B');
        $padesValid = $this->createPadesValidWithTwoSignatures(
            new PadesFailureException([$firstFailure]),
            new PadesFailureException([$secondFailure])
        );

        $failures = $this->collectFailures(
            $padesValid,
            __DIR__ . '/fixtures/signature-pades/Courrier_signe_retour_ligne_hex.pdf'
        );

        $this->assertSame([$firstFailure, $secondFailure], $failures);
    }

    private function damagedSignature(string $signer): PadesFailure
    {
        return new PadesFailure(
            PadesFailureReason::DamagedSignature,
            'Signature data has been tampered with',
            new SignatureIdentity($signer)
        );
    }

    private function collectFailures(PadesValid $padesValid, string $filepath): array
    {
        try {
            $padesValid->validate($filepath);
        } catch (PadesFailureException $e) {
            return $e->getFailures();
        }
        $this->fail('Une PadesFailureException était attendue');
    }

    private function createPadesValidWithTwoSignatures(Exception $first, Exception $second): PadesValid
    {
        $curlWrapperMock = $this->createMock(CurlWrapper::class);
        $curlWrapperMock->method('get')->willReturn('{"signatures":["A","B"],"signed":true}');
        $curlWrapperFactoryMock = $this->createMock(CurlWrapperFactory::class);
        $curlWrapperFactoryMock->method('getNewInstance')->willReturn($curlWrapperMock);

        $verifyPadesSignatureMock = $this->createMock(VerifyPadesSignature::class);
        $verifyPadesSignatureMock->method('validateSignature')->willReturnOnConsecutiveCalls(
            $this->throwException($first),
            $this->throwException($second)
        );

        return new PadesValid('bli', $curlWrapperFactoryMock, $verifyPadesSignatureMock, new PdfRewriteDetector());
    }
}
