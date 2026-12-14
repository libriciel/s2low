<?php

declare(strict_types=1);

// Configuration
use S2low\Services\CloudFileStorageInterface;
use S2low\Services\LocalFileResolver;
use S2low\Security\Voter\ModuleAttribute;
use S2low\Security\Voter\TransactionAttribute;
use S2low\Security\Voter\TransactionScope;
use S2lowLegacy\Class\Authority;
use S2lowLegacy\Class\helios\PesAllerRetriever;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Module;
use S2lowLegacy\Class\User;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/** @var CloudFileStorageInterface $storePesAllerService */
/** @var LocalFileResolver $localPesAllerResolver */
$storePesAllerService = LegacyObjectsManager::getLegacyObjectInstancier()->get('app.store.file.pes_aller');
$localPesAllerResolver = LegacyObjectsManager::getLegacyObjectInstancier()->get('app.localFileResolver.pes_aller');

// Instanciation du module courant
$module = new Module();
if (!$module->initByName('helios')) {
    $_SESSION['error'] = "Erreur d'initialisation du module";
    header('Location: ' . WEBSITE_SSL);
    exit();
}

$me = new User();

if (!$me->authenticate()) {
    $_SESSION['error'] = "Échec de l'authentification";
    header('Location: ' . Helpers::getLink('connexion-status'));
    exit();
}

$authorizationChecker = LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class);
$moduleRights = $me->getModuleRights('helios');
if (! $authorizationChecker->isGranted(ModuleAttribute::Access, $moduleRights)) {
    $_SESSION['error'] = 'Accès refusé';
    header('Location: ' . WEBSITE_SSL);
    exit();
}

$transaction_id = Helpers :: getVarFromGet('id');


$trans = new HeliosTransaction();

if (isset($transaction_id) && ! empty($transaction_id)) {
    $trans->setId($transaction_id);
    if ($trans->init()) {//obtine inregistrarea ce corespunde
        $owner = new User($trans->get('user_id')); //!!!!! din HeliosTransaction
        $owner->init();
    } else {
        $_SESSION['error'] = "Erreur d'initialisation de la transaction.";
        header('Location: ' . Helpers::getLink('/modules/helios/index.php'));
        exit();
    }
} else {
    $_SESSION['error'] = "Pas d'identifiant de transaction spécifié";
    header('Location: ' . Helpers::getLink('/modules/helios/index.php'));
    exit();
}

$transaction = new TransactionScope(
    $owner->getId() === null ? null : (int)$owner->getId(),
    $owner->get('authority_id') === null ? null : (int)$owner->get('authority_id'),
    $moduleRights
);
if (! $authorizationChecker->isGranted(TransactionAttribute::View, $transaction)) {
    $_SESSION['error'] = 'Accès refusé';
    header('Location: ' . Helpers::getLink('/modules/helios/index.php'));
    exit();
}



$myAuthority = new Authority($me->get('authority_id'));

$entity = new HeliosTransaction($transaction_id);
$filename = $entity->getFilenameForId($transaction_id);
$sha1 = $entity->getSha1ForId($transaction_id);

$ownerId = $entity->getUserForId($transaction_id);
$owner = new User($ownerId);
$owner->init();

try {
    $storePesAllerService->downloadFileFromCloud($transaction_id);
    $filepath = $localPesAllerResolver->getFullPath($transaction_id);
} catch (Exception $e) {
    $_SESSION['error'] = 'Erreur lors de la récupération du fichier : ' . $e->getMessage();
    header('Location: ' . Helpers::getLink("/modules/helios/helios_transac_show.php?id=$transaction_id"));
    exit();
}

if (!$filepath) {
    $_SESSION['error'] = 'Erreur lors de la récupération du fichier ';
    header('Location: ' . Helpers::getLink("/modules/helios/helios_transac_show.php?id=$transaction_id"));
    exit();
}

Helpers::sendFileToBrowser($filepath, $filename, 'text/xml');
