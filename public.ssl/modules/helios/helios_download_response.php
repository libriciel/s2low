<?php

// Configuration
use S2low\Services\CloudFileStorageInterface;
use S2low\Services\LocalFileResolver;
use S2low\Security\Voter\AuthorityAttribute;
use S2low\Security\Voter\AuthorityScope;
use S2low\Security\Voter\ModuleAttribute;
use S2lowLegacy\Class\Authority;
use S2lowLegacy\Class\helios\PESRetourCloudStorage;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\Module;
use S2lowLegacy\Class\User;
use S2lowLegacy\Model\HeliosRetourSQL;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/** @var CloudFileStorageInterface $storePesRetourService */
/** @var LocalFileResolver $pesAllerPathResolver */
list($heliosRetourSQL,$storePesRetourService, $pesAllerPathResolver) = \S2lowLegacy\Class\LegacyObjectsManager::getLegacyObjectInstancier()
    ->getArray(
        [HeliosRetourSQL::class, 'app.store.file.pes_retour', 'app.localFileResolver.pes_retour']
    );

// Instanciation du module courant
$module = new Module();
if (!$module->initByName("helios")) {
    $_SESSION["error"] = "Erreur d'initialisation du module";
    header("Location: " . WEBSITE_SSL);
    exit();
}

$me = new User();

if (!$me->authenticate()) {
    $_SESSION["error"] = "Échec de l'authentification";
    header("Location: " . Helpers::getLink("connexion-status"));
    exit();
}

$authorizationChecker = \S2lowLegacy\Class\LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class);
$moduleRights = $me->getModuleRights('helios');
if (! $authorizationChecker->isGranted(ModuleAttribute::Access, $moduleRights)) {
    $_SESSION["error"] = "Accès refusé";
    header("Location: " . WEBSITE_SSL);
    exit();
}

$retourId = Helpers :: getVarFromGet("id");

// Vérification des permissions
$info = $heliosRetourSQL->getInfo($retourId);


$retourAuthorityId = (int)$info['authority_id'];
$retourAuthority = AuthorityScope::existing($retourAuthorityId, (new Authority($retourAuthorityId))->getAdministeringGroups());
if (! $authorizationChecker->isGranted(AuthorityAttribute::AccessHelios, $retourAuthority)) {
    echo "KO\nAccès refusé";
    exit_wrapper();
}


$entity = new HeliosRetour($retourId);
$entity->init();


$filename = $entity->get("filename");

try {
    $storePesRetourService->downloadFileFromCloud($retourId);
    $filepath = $pesAllerPathResolver->getFullPath($retourId);
} catch (Exception $e) {
    $_SESSION["error"] = "Erreur lors de la r?cup?ration du fichier : " . $e->getMessage();
    header("Location: " . Helpers::getLink("/modules/helios/helios_retour.php"));
    exit();
}

Helpers::sendFileToBrowser($filepath, $filename, "text/xml");
