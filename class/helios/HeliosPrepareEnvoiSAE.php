<?php

namespace S2lowLegacy\Class\helios;

use Exception;
use Psr\Log\LoggerInterface;
use S2low\Enum\HeliosStatus;
use S2low\Enum\UserRole;
use S2low\Repository\HeliosTransactionRepository;
use S2low\Security\Voter\ArchiveRequester;
use S2low\Security\Voter\ArchiveSendingRule;
use S2low\Security\Voter\TransactionToArchive;
use S2lowLegacy\Lib\UnrecoverableException;
use S2lowLegacy\Model\AuthoritySQL;
use S2lowLegacy\Model\HeliosTransactionsSQL;
use S2lowLegacy\Model\UserSQL;

class HeliosPrepareEnvoiSAE
{
    private $lastError;

    private $heliosTransactionsSQL;
    private $pesAllerRetriever;
    private $userSQL;
    private $authoritySQL;
    private LoggerInterface $logger;

    public function __construct(
        PesAllerRetriever $pesAllerRetriever,
        LoggerInterface $logger,
        UserSQL $userSQL,
        AuthoritySQL $authoritySQL,
        HeliosTransactionsSQL $heliosTransactionsSQL,
        private readonly ArchiveSendingRule $archiveSendingRule,
        private readonly HeliosTransactionRepository $heliosTransactionRepository,
    ) {

        $this->heliosTransactionsSQL = $heliosTransactionsSQL;
        $this->authoritySQL = $authoritySQL;
        $this->pesAllerRetriever = $pesAllerRetriever;
        $this->logger = $logger;
        $this->userSQL = $userSQL;
    }

    public function getLastError()
    {
        return $this->lastError;
    }

    public function setArchiveEnAttenteEnvoiSEA(int $user_id, int $transaction_id): bool
    {
        try {
            $transaction_info = $this->getTransactionInfo($transaction_id);

            $this->isAllowToSendArchive($user_id, $transaction_info);

            $currentStatus = $this->heliosTransactionRepository->currentStatus($transaction_id);
            if ($currentStatus?->isArchivableBySaeWorker() !== true) {
                throw new UnrecoverableException(
                    "Impossible d'archiver une transaction qui n'est pas en état « Information disponible », « acquitté » ou « refusé »."
                );
            }
            $this->authoritySQL->verifHasPastell($transaction_info[HeliosTransactionsSQL::AUTHORITY_ID]);
        } catch (Exception $e) {
            $this->logger->error($e->getMessage());
            $this->lastError = $e->getMessage();
            return false;
        }

        $this->heliosTransactionsSQL->updateStatus(
            $transaction_id,
            HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
            "En attente de l'envoi au SAE"
        );
        $this->logger->info("La transaction $transaction_id passe en attente de transmission au SAE");
        return true;
    }

    /**
     * @param $transaction_id
     * @return array
     * @throws UnrecoverableException
     */
    private function getTransactionInfo($transaction_id): array
    {
        $transaction_info = $this->heliosTransactionsSQL->getInfo($transaction_id);
        if (!$transaction_info) {
            throw new UnrecoverableException("La transaction $transaction_id n'existe pas");
        }
        return $transaction_info;
    }

    /**
     * @param $user_id
     * @param $transactionsInfo
     * @return bool
     * @throws Exception
     */
    private function isAllowToSendArchive($user_id, $transactionsInfo)
    {
        $transaction = new TransactionToArchive(
            isset($transactionsInfo['user_id']) ? (int)$transactionsInfo['user_id'] : null,
            isset($transactionsInfo[HeliosTransactionsSQL::AUTHORITY_ID]) ? (int)$transactionsInfo[HeliosTransactionsSQL::AUTHORITY_ID] : null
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

    public function setArchiveEnAttenteEnvoiSEAManuellement(
        int $authority_id,
        $nb_days = HeliosPrepareSaeWorker::NB_DAYS_ARCHIVE_AFTER
    ) {
        $this->logger->info("Début du script");
        $transaction_id_list = $this->heliosTransactionsSQL->getTransactionToPrepareToSAE(
            $nb_days,
            $authority_id,
            false,
            [
                HeliosStatus::INFORMATION_DISPONIBLE->value,
                HeliosStatus::ERREUR_LORS_DE_L_ENVOI_SAE->value
            ]
        );

        $this->logger->info(sprintf(
            "%d transaction(s) vont être traité(s)",
            count($transaction_id_list)
        ));

        foreach ($transaction_id_list as $transaction_id) {
            $transaction_info = $this->heliosTransactionsSQL->getInfo($transaction_id);
            $this->logger->info("Traitement de $transaction_id - {$transaction_info['id']}");
            $this->setArchiveEnAttenteEnvoiSEA($transaction_info['user_id'], $transaction_id);
        }
        $this->logger->info("Fin du script");
    }
}
