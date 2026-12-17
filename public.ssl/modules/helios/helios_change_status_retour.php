<?php

// Instanciation du module courant
use S2low\DTO\AdministeringGroups;
use S2low\Security\Voter\AuthorityAttribute;
use S2low\Security\Voter\AuthorityScope;
use S2low\Security\Voter\ModuleAttribute;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Module;
use S2lowLegacy\Class\User;
use S2lowLegacy\Model\HeliosRetourSQL;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

$module = new Module();
if (!$module->initByName("helios")) {
    $_SESSION["error"] = "Erreur d'initialisation du module";
    header("Location: " . WEBSITE_SSL);
    exit();
}

$hr = new HeliosRetour();
$me = new User();
//l'utilisateur'

if (!$me->authenticate()) {
    $_SESSION["error"] = "Ehec de l'authentification";
    header("Location: " . Helpers::getLink("connexion-status"));
    exit();
}

$nomUSer = $me->get("name");
$userId = $me->getId();

$moduleRights = $me->getModuleRights('helios');
if (! LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted(ModuleAttribute::AgentAccess, $moduleRights)) {
    $_SESSION["error"] = "Accès refusé";
    header("Location: " . WEBSITE_SSL);
    echo $_SESSION["error"];
    exit();
}


try {
    $retour_id = Helpers :: getIntFromGet("id");
} catch (Exception $e) {
    Helpers :: returnAndExit(1, $e->getMessage(), Helpers::getLink("/modules/helios/helios_retour.php"));
}
if (isset($retour_id) && !empty($retour_id)) {
    $retourInfo = LegacyObjectsManager::getObject(HeliosRetourSQL::class)->getInfo($retour_id);
    $retourAuthority = empty($retourInfo['authority_id'])
        ? AuthorityScope::unknown()
        : AuthorityScope::existing((int)$retourInfo['authority_id'], AdministeringGroups::none());
    if (! LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted(AuthorityAttribute::Own, $retourAuthority)) {
        Helpers :: returnAndExit(1, "Accès refusé", Helpers::getLink("/modules/helios/helios_retour.php"));
    }
    if ($hr->changeStatus($retour_id, 1)) {
        Helpers :: returnAndExit(0, "Changement d'état effectué avec succès", Helpers::getLink("/modules/helios/helios_retour.php"));
    } else {
        Helpers :: returnAndExit(1, "Erreur lors du changement d'état", Helpers::getLink("/modules/helios/helios_retour.php"));
    }
} else {
    Helpers :: returnAndExit(1, "Pas de réponse sélectionnée pour le changement d'état", Helpers::getLink("/modules/helios/helios_retour.php"));
}
