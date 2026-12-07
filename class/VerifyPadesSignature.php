<?php

namespace S2lowLegacy\Class;

use DateTime;
use DateTimeImmutable;
use Exception;
use S2low\Enum\PadesFailureReason;
use S2low\Exceptions\PadesFailureException;
use S2low\Services\Actes\Pades\PadesFailure;
use S2low\Services\Actes\Pades\SignatureIdentity;
use S2lowLegacy\Lib\PemCertificate;
use S2lowLegacy\Lib\PemCertificateFactory;

class VerifyPadesSignature
{
    /** @var VerifyPemCertificate  */
    private $verifyPemCertificate;
    /** @var PemCertificateFactory  */
    private $pemCertificateFactory;

    public function __construct(
        $rgs_validca_path,
        VerifyPemCertificateFactory $verifyPemCertificateFactory,
        PemCertificateFactory $pemCertificateFactory
    ) {
        $this->verifyPemCertificate = $verifyPemCertificateFactory->get($rgs_validca_path);
        $this->pemCertificateFactory = $pemCertificateFactory;
    }

    /**
     * @param $signature
     * @throws PadesFailureException
     */
    public function validateSignatureWithoutCertificateChecking($signature): PemCertificate
    {
        $this->checkNecessaryFields($signature);
        $pemCertificate = $this->getPemCertificate($signature);
        try {
            $pemCertificate->checkCertificateIsValidAtDate(
                $this->getDateTimeFromSignature($signature)
            );
        } catch (Exception $e) {
            throw $this->failureCausedBy($e, $signature, PadesFailureReason::CertificateOutsideValidityPeriod);
        }
        return $pemCertificate;
    }

    /**
     * @param $signature
     * @throws PadesFailureException
     * @throws RecoverableException
     */
    public function validateSignature($signature): void
    {
        $pemCertificate = $this->validateSignatureWithoutCertificateChecking($signature);
        try {
            $this->validateCertificateFomSignature(
                $pemCertificate->getContent(),
                $this->getTimestampFromSignature($signature)
            );
        } catch (RecoverableException $e) {
            throw $e;
        } catch (Exception $e) {
            throw $this->failureCausedBy($e, $signature, PadesFailureReason::fromCertificateError($e->getMessage()));
        }
    }

    /**
     * @param $signature
     * @return bool
     * @throws Exception
     */
    private function validateCertificateFomSignature($certificateContent, $signatureTimestamp)
    {
        $certificate_path = sys_get_temp_dir() . "/s2low_valid_certifcate_" . time() . mt_rand(0, mt_getrandmax());
        file_put_contents($certificate_path, $certificateContent);
        try {
            $this->verifyPemCertificate->checkCertificateWithOpenSSL(
                $certificate_path,
                VerifyPemCertificate::CERTIFICATE_CHAIN_ERRORS,
                $signatureTimestamp
            );
        } catch (Exception $e) {
            unlink($certificate_path);
            throw $e;
        }
        unlink($certificate_path);
        return true;
    }

    private function checkNecessaryFields(object $signature): void
    {
        if (empty($signature->valid)) {
            $invalidityReason = (string)($signature->invalidityReason ?? '');
            $this->fail($signature, PadesFailureReason::fromPadesValidSignature($signature), $invalidityReason);
        }
        if (empty($signature->signingCert)) {
            $this->fail(
                $signature,
                PadesFailureReason::MissingCertificate,
                'Impossible de récupérer le certificat de signature'
            );
        }
        if (empty($signature->signatureDate)) {
            $this->fail(
                $signature,
                PadesFailureReason::MissingSignatureDate,
                'Impossible de determiner la date de la signature'
            );
        }
    }

    private function fail(object $signature, PadesFailureReason $reason, string $technicalReason): never
    {
        throw new PadesFailureException([$this->describeFailure($signature, $reason, $technicalReason)]);
    }

    private function failureCausedBy(
        Exception $cause,
        object $signature,
        PadesFailureReason $reason
    ): PadesFailureException {
        return new PadesFailureException(
            [$this->describeFailure($signature, $reason, $cause->getMessage())],
            $cause
        );
    }

    private function getPemCertificate(object $signature): PemCertificate
    {
        try {
            return $this->pemCertificateFactory->getFromMinimalString($signature->signingCert);
        } catch (Exception $e) {
            throw $this->failureCausedBy($e, $signature, PadesFailureReason::UnreadableCertificate);
        }
    }

    private function describeFailure(
        object $signature,
        PadesFailureReason $reason,
        string $technicalReason
    ): PadesFailure {
        return new PadesFailure($reason, $technicalReason, $this->identify($signature));
    }

    private function identify(object $signature): SignatureIdentity
    {
        $signer = $signature->signedBy ?? null;
        return new SignatureIdentity(
            is_string($signer) ? $signer : null,
            empty($signature->signatureDate)
                ? null
                : DateTimeImmutable::createFromMutable($this->getDateTimeFromSignature($signature))
        );
    }

    /**
     * @param $signature
     * @return \DateTime
     */
    private function getDateTimeFromSignature($signature): DateTime
    {
        $date = new DateTime();
        $date->setTimestamp($this->getTimestampFromSignature($signature));
        return $date;
    }

    /**
     * @param $signature
     * @return false|float
     */
    private function getTimestampFromSignature($signature)
    {
        return floor($signature->signatureDate / 1000);
    }
}
