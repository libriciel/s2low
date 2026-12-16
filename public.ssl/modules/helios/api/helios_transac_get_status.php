<?php

use S2low\Enum\HeliosStatus;
use S2low\Security\Voter\ModuleAttribute;
use S2low\Security\Voter\TransactionAttribute;
use S2low\Security\Voter\TransactionScope;
use S2lowLegacy\Class\helios\ApiHeliosStatusResolver;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Module;
use S2lowLegacy\Class\User;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

$transId = (int)Helpers::getVarFromGet("transaction");

$transaction['id'] = $transId;
$transaction['resultat'] = "KO";
$transaction['message'] = "";
$transaction['status'] = "";

$heliosAPIResponse = new HeliosAPIResponse();

if (!$transId) {
    $transaction['message'] = "Pas de numéro de transaction.";
    $heliosAPIResponse->displayAndExit($transaction, "transaction");
}

$module = new Module();
if (!$module->initByName("helios")) {
    $transaction['message'] = "Erreur d'initialisation du module";
    $heliosAPIResponse->displayAndExit($transaction, "transaction");
}

$me = new User();
if (!$me->authenticate()) {
    $transaction['message'] = "Échec de l'authentification";
    $heliosAPIResponse->displayAndExit($transaction, "transaction");
}

$authorizationChecker = LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class);
$moduleRights = $me->getModuleRights('helios');
if (! $authorizationChecker->isGranted(ModuleAttribute::AgentEdit, $moduleRights)) {
    $transaction['message'] = "Accès refusé";
    $heliosAPIResponse->displayAndExit($transaction, "transaction");
}

$zeTrans = new HeliosTransaction();
$zeTrans->setId($transId);

if (!$zeTrans->init()) {
    $transaction['message'] = "Numéro de transaction invalide";
    $heliosAPIResponse->displayAndExit($transaction, "transaction");
}

$owner = new User($zeTrans->get("user_id"));
$owner->init();
$ownerTransaction = new TransactionScope($owner->getId(), $owner->get('authority_id'), $moduleRights);
if (! $authorizationChecker->isGranted(TransactionAttribute::ViewStatusOfOwnAuthority, $ownerTransaction)) {
    $transaction['message'] = "Accès refusé";
    $heliosAPIResponse->displayAndExit($transaction, "transaction");
}

$transaction['status'] = $zeTrans->getCurrentStatus();

if (!$transaction['status']) {
    $transaction['message'] = "Erreur consultation statut";
    $heliosAPIResponse->displayAndExit($transaction, "transaction");
}

$transaction['resultat'] = "OK";

$objectInstancier = LegacyObjectsManager::getLegacyObjectInstancier();
$storePesAcquit = $objectInstancier->get('app.store.file.pes_acquit');
$pesAcquitResolver = $objectInstancier->get('app.localFileResolver.pes_acquit');

$storePesAcquit->downloadFileFromCloud($transaction['id']);
$PESAcquitExist = file_exists($pesAcquitResolver->getFullPath($transaction['id']));
$transactionStatus = HeliosStatus::fromStatusApi($transaction['status']);

$transactionStatus = ApiHeliosStatusResolver::getStatus(
    $PESAcquitExist,
    $transactionStatus
);

$transaction['status'] = $transactionStatus->value;

if (!$transaction['message']) {
    $transaction['message'] = HeliosTransactionWorkflow::getCurrentStatus($transId);
}

$heliosAPIResponse->displayAndExit($transaction, "transaction");
