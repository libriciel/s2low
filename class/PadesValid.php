<?php

namespace S2lowLegacy\Class;

use Exception;
use S2low\Enum\PadesFailureReason;
use S2low\Exceptions\PadesFailureException;
use S2low\Services\Actes\Pades\PadesFailure;
use S2low\Services\Actes\Pades\PdfRewriteDetector;

class PadesValid
{
    private $pades_valid_url;


    /** @var  VerifyPadesSignature */
    private $verifyPadesSignature;

    private $last_result;

    /** @var CurlWrapperFactory */
    private $curlWrapperFactory;

    public function __construct(
        $pades_valid_url,
        CurlWrapperFactory $curlWrapperFactory,
        VerifyPadesSignature $verifyPadesSignature,
        private readonly PdfRewriteDetector $pdfRewriteDetector
    ) {
        $this->pades_valid_url = $pades_valid_url;
        $this->curlWrapperFactory = $curlWrapperFactory;
        $this->verifyPadesSignature = $verifyPadesSignature;
    }

    public function getLastResult()
    {
        return $this->last_result;
    }

    /**
     * @param $filepath
     * @param bool $certificateChecking
     * @return bool
     * @throws RecoverableException
     * @throws PadesFailureException
     * @throws \Exception
     */
    public function validate(string $filepath): bool
    {
        $result = $this->getPadesValidResult($filepath);
        if ($result === false) {
            return false;
        }
        $failures = [];
        foreach ($result->signatures as $signature) {
            try {
                $this->verifyPadesSignature->validateSignature($signature);
            } catch (PadesFailureException $e) {
                array_push($failures, ...$e->getFailures());
            }
        }
        if ($failures !== []) {
            throw new PadesFailureException($this->diagnoseFile($filepath, $failures));
        }
        return true;
    }

    private function diagnoseFile(string $filepath, array $failures): array
    {
        foreach ($failures as $failure) {
            if ($failure->reason === PadesFailureReason::DamagedSignature) {
                return $this->pdfRewriteDetector->isRewrittenAfterSigning($filepath)
                    ? [new PadesFailure(PadesFailureReason::RewrittenAfterSigning, $failure->technicalReason)]
                    : $failures;
            }
        }
        return $failures;
    }

    /**
     * @param $filepath
     * @return bool|mixed
     * @throws Exception
     * @throws RecoverableException
     */
    private function getPadesValidResult($filepath)
    {
        $curlWrapper = $this->curlWrapperFactory->getNewInstance();

        $curlWrapper->addPostFile('file', $filepath);
        $result = $curlWrapper->get($this->pades_valid_url);
        $this->last_result = $result;
        if (!$result) {
            if ($curlWrapper->getLastHttpCode()) {
                throw new Exception($curlWrapper->getLastError() . " " . $curlWrapper->getLastOutput());
            }

            throw new RecoverableException($curlWrapper->getLastError() . " " . $curlWrapper->getLastOutput());
        }
        $result = json_decode($result);
        if (! $result) {
            throw new Exception("Impossible de décoder le message de pades-valid : " . $curlWrapper->getLastOutput());
        }
        if (! isset($result->signed)) {
            throw new Exception("Impossible de determiner si le fichier est signé");
        }

        if ($result->signed == false) {
            //Le fichier n'est pas signée
            return false;
        }
        if (empty($result->signatures)) {
            throw new Exception("Impossible de determiner si le fichier est signé");
        }
        return $result;
    }
}
