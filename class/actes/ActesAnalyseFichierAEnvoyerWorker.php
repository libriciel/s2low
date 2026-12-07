<?php

namespace S2lowLegacy\Class\actes;

use Error;
use Psr\Log\LoggerInterface;
use S2lowLegacy\Class\IWorker;
use S2lowLegacy\Class\PadesValid;
use S2lowLegacy\Class\RecoverableException;
use S2lowLegacy\Class\TmpFolder;
use S2lowLegacy\Class\WorkerScript;
use Exception;
use Libriciel\LibActes\ArchiveData;
use Libriciel\LibActes\ArchiveValidator;
use S2low\Enum\PadesFailureReason;
use S2low\Exceptions\PadesFailureException;
use S2low\Services\Actes\Pades\InvalidPdf;
use S2low\Services\Actes\Pades\PadesFailure;
use S2low\Services\Actes\Pades\PadesVerificationReport;
use S2low\Services\PdfValidator;
use UnexpectedValueException;

class ActesAnalyseFichierAEnvoyerWorker implements IWorker
{
    public const QUEUE_NAME = "actes-analyze-fichier-a-envoyer";
    public const PHEANSTALK_TTR = 360;

    private $actes_appli_trigramme;
    private $actes_appli_quadrigramme;
    private $actesTransactionsSQL;
    private $logger;
    private $actesScriptHelper;
    private $padesValid;
    private $workerScript;
    private $actesTypePJSQL;
    /** @var \S2low\Services\PdfValidator  */
    private $pdfValidator;
    /**
     * @var \S2lowLegacy\Class\actes\ArchiveValidatorFactory
     */
    private ArchiveValidatorFactory $archiveValidatorFactory;

    public function __construct(
        LoggerInterface $logger,
        ActesTransactionsSQL $actesTransactionsSQL,
        $actes_appli_trigramme,
        $actes_appli_quadrigramme,
        ActesScriptHelper $actesScriptHelper,
        PadesValid $padesValid,
        WorkerScript $workerScript,
        ActesTypePJSQL $actesTypePJSQL,
        PdfValidator $pdfValidator,
        ArchiveValidatorFactory $archiveValidatorFactory
    ) {
        $this->actes_appli_trigramme = $actes_appli_trigramme;
        $this->actes_appli_quadrigramme = $actes_appli_quadrigramme;
        $this->logger = $logger;
        $this->actesTransactionsSQL = $actesTransactionsSQL;
        $this->actesScriptHelper = $actesScriptHelper;
        $this->padesValid = $padesValid;
        $this->workerScript = $workerScript;
        $this->actesTypePJSQL = $actesTypePJSQL;
        $this->pdfValidator = $pdfValidator;
        $this->archiveValidatorFactory = $archiveValidatorFactory;
    }

    public function getQueueName(): string
    {
        return self::QUEUE_NAME;
    }

    public function getData($id): mixed
    {
        return $id;
    }

    public function getAllId(): array
    {
        return $this->actesTransactionsSQL->getEnveloppeIdByTransactionsStatus(ActesStatusSQL::STATUS_POSTE);
    }

    /**
     * @param $data - envl
     * @return bool
     * @throws Exception
     */
    public function work($data)
    {
        $enveloppe_id = $data;
        $transaction_ids = $this->actesTransactionsSQL->getIdByEnvelopeId($enveloppe_id);


        $envelope_libelle = "enveloppe $enveloppe_id (transactions " . implode(",", $transaction_ids) . ")";

        $this->logger->info("[$envelope_libelle] Analyse");

        $archive_path =  $this->actesScriptHelper->getArchivePath($enveloppe_id);

        if (!$archive_path) {
            $this->logger->error("[$envelope_libelle] Non trouvée en local ou sur le cloud");
            throw new RecoverableException("[$envelope_libelle] Non trouvée en local ou sur le cloud");
        }

        $this->logger->debug("[$envelope_libelle] Emplacement de l'archive :  $archive_path");

        $this->logger->debug("id_tdt : {$this->actes_appli_trigramme}, id_appli : {$this->actes_appli_quadrigramme}");

        $archive = $this->archiveValidatorFactory->get(
            $this->actes_appli_trigramme,
            $this->actes_appli_quadrigramme,
            true
        );
        $tmpFolder = new TmpFolder();
        $tmp_dir = $tmpFolder->create();


        $all_type_pj = $this->actesTypePJSQL->getCodeList();

        try {
            try {
                $archive->setValidationTypologieByNature($this->actesTypePJSQL->getListByNature());
                $archive->validate(
                    $archive_path,
                    [1, 2, 3, 4, 5, 6],
                    $all_type_pj
                );
            } catch (Exception $e) {
                throw new Exception($e->getMessage(), $e->getCode(), $e);
            } catch (Error $error) {
                throw new Exception($error->getMessage(), $error->getCode(), $error);
            }
            $this->validatePades($archive_path, $tmp_dir, $transaction_ids);
        } catch (RecoverableException $e) {
            $tmpFolder->delete($tmp_dir);
            $this->logger->error("[$envelope_libelle] : erreur lors de l'analyse PADES VALID : " . $e->getMessage());
            throw $e;
        } catch (Exception $e) {
            $tmpFolder->delete($tmp_dir);
            $message = $e->getMessage();
            $this->logger->notice("[$envelope_libelle] L'archive n'est valide : $message");
            $this->actesScriptHelper->updateStatusAndLog($transaction_ids, ActesStatusSQL::STATUS_EN_ERREUR, "Enveloppe invalide : $message");
            return false;
        }

        $tmpFolder->delete($tmp_dir);
        $this->logger->info("[$envelope_libelle] L'archive est valide !");

        $this->actesScriptHelper->updateStatusAndLog(
            $transaction_ids,
            ActesStatusSQL::STATUS_EN_ATTENTE_DE_TRANSMISSION,
            "Accepté par le TdT : validation OK"
        );

        $this->workerScript->putJobByQueueName(
            ActesEnvoiFichierWorker::QUEUE_NAME,
            $enveloppe_id,
            ActesEnvoiFichierWorker::PHEANSTALK_TTR
        );
        return true;
    }

    /**
     * @throws RecoverableException
     */
    private function validatePades(string $archive_filepath, string $tmp_dir, array $transaction_ids): void
    {
        $archive = new \Libriciel\LibActes\Archive();

        $archiveData = $archive->getArchiveDataFromTarball($archive_filepath, $tmp_dir);

        $postedFilenames = $this->getPostedFilenames($transaction_ids);
        $pdfCount = 0;
        $invalidPdfs = [];
        foreach ($this->getFilePaths($archiveData) as $filepath) {
            if (!$this->isPdf($filepath)) {
                continue;
            }
            $pdfCount++;
            $failures = $this->verifyPdf($filepath);
            if ($failures !== []) {
                $filename = basename($filepath);
                $invalidPdfs[] = new InvalidPdf($postedFilenames[$filename] ?? $filename, ...$failures);
            }
        }

        $report = new PadesVerificationReport($pdfCount, ...$invalidPdfs);
        if ($report->hasInvalidPdf()) {
            throw new Exception($report->describe());
        }
    }

    private function getFilePaths(ArchiveData $archiveData): array
    {
        $filePaths = [];
        foreach ($archiveData->fichierXML as $fichierXML) {
            foreach ($fichierXML->getFileList() as $filekey) {
                if (is_array($fichierXML->$filekey)) {
                    foreach ($fichierXML->$filekey as $filepath) {
                        $filePaths[] = $filepath;
                    }
                } else {
                    $filePaths[] = $fichierXML->$filekey;
                }
            }
        }
        return $filePaths;
    }

    private function getPostedFilenames(array $transaction_ids): array
    {
        $postedFilenames = [];
        foreach ($transaction_ids as $transaction_id) {
            foreach ($this->actesTransactionsSQL->getAllFile($transaction_id) as $file) {
                if (!empty($file['posted_filename'])) {
                    $postedFilenames[$file['filename']] = $file['posted_filename'];
                }
            }
        }
        return $postedFilenames;
    }

    private function isPdf(string $filepath): bool
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $filepath);
        finfo_close($finfo);
        return $mime_type === 'application/pdf';
    }

    /**
     * @throws RecoverableException
     */
    private function verifyPdf(string $filepath): array
    {
        try {
            $this->pdfValidator->check($filepath);
        } catch (UnexpectedValueException $e) {
            return [new PadesFailure(PadesFailureReason::UnreadablePdf, $e->getMessage())];
        }

        try {
            $this->padesValid->validate($filepath);
        } catch (PadesFailureException $e) {
            return $e->getFailures();
        } catch (RecoverableException $e) {
            throw $e;
        } catch (Exception $e) {
            return [new PadesFailure(PadesFailureReason::Unknown, $e->getMessage())];
        }
        return [];
    }

    public function getMutexName($data): string
    {
        return sprintf("actes-transaction-%s", $data);
    }

    public function isDataValid($data): bool
    {
        $enveloppe_id = $data;
        $result = false;
        $transaction_ids = $this->actesTransactionsSQL->getIdByEnvelopeId($enveloppe_id);
        foreach ($transaction_ids as $transaction_id) {
            $transaction_info = $this->actesTransactionsSQL->getInfo($transaction_id);
            /* bof... */
            $result = $result || ($transaction_info['last_status_id'] == ActesStatusSQL::STATUS_POSTE);
        }
        return $result;
    }

    /**
     * @return void
     */
    public function start(): void
    {
        // TODO: Implement start() method.
    }

    /**
     * @return void
     */
    public function end(): void
    {
        // TODO: Implement end() method.
    }
}
