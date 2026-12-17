<?php

namespace S2lowLegacy\Class\actes;

use S2low\Enum\ActesStatus;
use S2low\Repository\ActesTransactionRepository;
use Psr\Log\LoggerInterface;
use S2low\Enum\UserRole;
use S2low\Security\Voter\ArchiveRequester;
use S2low\Security\Voter\ArchiveSendingRule;
use S2low\Security\Voter\TransactionToArchive;
use S2lowLegacy\Class\User;
use S2lowLegacy\Class\WorkerScript;
use Exception;
use S2lowLegacy\Lib\UnrecoverableException;
use S2lowLegacy\Model\AuthoritySQL;
use S2lowLegacy\Model\UserSQL;

class ActesPrepareEnvoiSAE
{
    private const array ARCHIVABLE_STATUSES = [
        ActesStatus::ACQUITTEMENT_RECU,
        ActesStatus::VALIDE,
        ActesStatus::ERREUR_LORS_DE_L_ARCHIVAGE,
        ActesStatus::ERREUR_LORS_DE_L_ENVOI_SAE,
    ];

    private $actesTransactionsSQL;
    private $logger;
    private $authoritySQL;
    private $workerScript;
    private $userSQL;

    private $lastError;

    public function __construct(
        ActesTransactionsSQL $actesTransactionsSQL,
        LoggerInterface $logger,
        AuthoritySQL $authoritySQL,
        WorkerScript $workerScript,
        UserSQL $userSQL,
        private readonly ArchiveSendingRule $archiveSendingRule,
        private readonly ActesTransactionRepository $repository,
    ) {
        $this->actesTransactionsSQL = $actesTransactionsSQL;
        $this->logger = $logger;
        $this->authoritySQL = $authoritySQL;
        $this->workerScript = $workerScript;
        $this->userSQL = $userSQL;
    }

    public function getLastError()
    {
        return $this->lastError;
    }

    /**
     * @param $user_id
     * @param $transaction_id
     * @param bool $put_in_job_queue
     * @return array|bool|mixed
     */
    public function setArchiveEnAttenteEnvoiSEA($user_id, $transaction_id, $put_in_job_queue = true)
    {
        try {
            $transactionsInfo = $this->actesTransactionsSQL->getInfo($transaction_id);
            $this->logger->info("Préparation de l'envoie au SAE pour l'actes $transaction_id - {$transactionsInfo['unique_id']} : en cours");

            $user = new User($user_id);
            $user->init();
            $this->isAllowToSendArchive($user_id, $transactionsInfo);

            $currentStatus = $this->repository->currentStatus($transaction_id);
            if (!in_array($currentStatus, self::ARCHIVABLE_STATUSES, true) || $transactionsInfo['type'] != 1) {
                throw new UnrecoverableException("Impossible d'archiver une transaction qui n'est pas en état « Acquittement reçu » ou « Validé ».");
            }
            $this->authoritySQL->verifHasPastell($transactionsInfo[ActesTransactionsSQL::AUTHORITY_ID]);
        } catch (Exception $e) {
            $this->logger->error($e->getMessage());
            $this->lastError = $e->getMessage();
            return false;
        }
        $actes_transaction_workflow_id = $this->actesTransactionsSQL->updateStatus(
            $transaction_id,
            ActesStatus::EN_ATTENTE_DE_TRANSMISSION_SAE->value,
            "En attente de l'envoi au SAE"
        );

        if ($put_in_job_queue) {
            $this->workerScript->putJobByClassName(
                ActesEnvoiSaeWorker::class,
                $transaction_id
            );
        }
        $this->logger->info("Préparation de l'envoi SAE pour l'actes $transaction_id - {$transactionsInfo['unique_id']} : OK");
        return $actes_transaction_workflow_id;
    }

    /**
     * @param $user_id
     * @param $transactionsInfo
     * @return bool
     * @throws UnrecoverableException
     */
    private function isAllowToSendArchive($user_id, $transactionsInfo)
    {
        if (! $transactionsInfo) {
            throw new UnrecoverableException("Impossible de d'envoyer la transaction");
        }
        $transaction = new TransactionToArchive(
            isset($transactionsInfo['user_id']) ? (int)$transactionsInfo['user_id'] : null,
            isset($transactionsInfo[ActesTransactionsSQL::AUTHORITY_ID]) ? (int)$transactionsInfo[ActesTransactionsSQL::AUTHORITY_ID] : null
        );
        if ($transaction->isAuthoredBy((int)$user_id)) {
            return true;
        }
        $user_info = $this->userSQL->getInfo($user_id);
        $requester = new ArchiveRequester(
            (int)$user_id,
            UserRole::fromRole($user_info['role'] ?? null),
            isset($user_info[UserSQL::AUTHORITY_ID]) ? (int)$user_info[UserSQL::AUTHORITY_ID] : null
        );
        if ($this->archiveSendingRule->allows($requester, $transaction)) {
            return true;
        }

        throw new UnrecoverableException("Accès interdit");
    }
}
