<?php

// Configuration
use S2low\Services\CloudFileStorageInterface;
use S2low\Services\LocalFileResolver;
use S2low\Security\Voter\ModuleAttribute;
use S2low\Security\Voter\TransactionAttribute;
use S2low\Security\Voter\TransactionScope;
use S2lowLegacy\Class\Authority;
use S2lowLegacy\Class\helios\PESAcquitCloudStorage;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Module;
use S2lowLegacy\Class\User;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/** @var CloudFileStorageInterface $storePesAllerService */
/** @var LocalFileResolver $localPesAllerResolver */
$storePesAllerService = LegacyObjectsManager::getLegacyObjectInstancier()->get('app.store.file.pes_acquit');
$localPesAllerResolver = LegacyObjectsManager::getLegacyObjectInstancier()->get('app.localFileResolver.pes_acquit');
$pesAcquitCloudStorage = \S2lowLegacy\Class\LegacyObjectsManager::getLegacyObjectInstancier()->get(PESAcquitCloudStorage::class);

// Instanciation du module courant
$module = new Module();
if (!$module->initByName("helios")) {
    $_SESSION["error"] = "Erreur d'initialisation du module";
    header_wrapper("Location: " . WEBSITE_SSL);
    exit_wrapper();
}

$me = new User();

if (!$me->authenticate()) {
    $_SESSION["error"] = "Échec de l'authentification";
    header_wrapper("Location: " . Helpers::getLink("connexion-status"));
    exit_wrapper();
}

$authorizationChecker = LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class);
$moduleRights = $me->getModuleRights('helios');
if (! $authorizationChecker->isGranted(ModuleAttribute::Access, $moduleRights)) {
    $_SESSION["error"] = "Accès refusé";
    header_wrapper("Location: " . WEBSITE_SSL);
    exit_wrapper();
}

try {
    $transaction_id = Helpers :: getIntFromGet("id", true);
} catch (Exception $e) {
    $_SESSION["error"] = $e->getMessage();
    header_wrapper("Location: " . WEBSITE_SSL);
    exit_wrapper();
}


if (! $transaction_id) {
    $_SESSION["error"] = "Id non trouvé";
    header_wrapper("Location: " . WEBSITE_SSL);
    exit_wrapper();
}


$trans = new HeliosTransaction();

if (isset($transaction_id) && ! empty($transaction_id)) {
    $trans->setId($transaction_id);
    if ($trans->init()) {//obtine inregistrarea ce corespunde
        $owner = new User($trans->get("user_id")); //!!!!! din HeliosTransaction
        $owner->init();
    } else {
        $_SESSION["error"] = "Erreur d'initialisation de la transaction.";
        header_wrapper("Location: " . Helpers::getLink("/modules/helios/index.php"));
        exit_wrapper();
    }
} else {
    $_SESSION["error"] = "Pas d'identifiant de transaction spécifié";
    header_wrapper("Location: " . Helpers::getLink("/modules/helios/index.php"));
    exit_wrapper();
}

$transaction = new TransactionScope(
    $owner->getId() === null ? null : (int)$owner->getId(),
    $owner->get("authority_id") === null ? null : (int)$owner->get("authority_id"),
    $moduleRights
);
if (! $authorizationChecker->isGranted(TransactionAttribute::View, $transaction)) {
    $_SESSION["error"] = "Accès refusé";
    header_wrapper("Location: " . Helpers::getLink("/modules/helios/index.php"));
    exit_wrapper();
}




$myAuthority = new Authority($me->get("authority_id"));

$entity = new HeliosTransaction($transaction_id);
$filename = $entity->getAcquitFilenameForId($transaction_id);

$ownerId = $entity->getUserForId($transaction_id);
$owner = new User($ownerId);
$owner->init();

try {
    $storePesAllerService->downloadFileFromCloud($transaction_id);
    $filepath = $localPesAllerResolver->getFullPath($transaction_id);
    $filename = basename($filepath);
} catch (Exception $e) {
    $_SESSION["error"] = "Erreur d'envoi du fichier " . $filename . " : " . $e->getMessage();
    header_wrapper("Location: " . Helpers::getLink("/modules/helios/index.php"));
    exit_wrapper();
}

if (!$entity->sendAcquit(trim($filename))) {
    $_SESSION["error"] = "Erreur d'envoi du fichier " . $filename . " : " . $entity->getErrorMsg();
    exit_wrapper();
}
