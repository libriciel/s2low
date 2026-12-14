<?php

/**
 * \file actes_batch_delete.php
 * \brief Page de suppression d'un lot de fichier transaction Actes
 * \author Jérôme Schell <j.schell@alternancesoft.com>
 * \date 14.02.2007
 *
 *
 * Ce scipt permet de supprimer un lot ainsi que tous les fichiers associés
 *
 * Modifications :
 * Auteur   Date       Commentaire
 *
 */

// Instanciation du module courant
use S2low\Security\Voter\BatchAttribute;
use S2low\Security\Voter\BatchScope;
use S2low\Security\Voter\ModuleAttribute;
use S2lowLegacy\Class\Authority;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\Log;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Module;
use S2lowLegacy\Class\User;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

$module = new Module();
if (! $module->initByName("actes")) {
    Helpers::returnAndExit(1, "Erreur d'initialisation du module", WEBSITE_SSL);
}

$me = new User();

if (! $me->authenticate()) {
    Helpers::returnAndExit(1, "Échec de l'authentification", Helpers::getLink("connexion-status"));
}

$authorizationChecker = LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class);
$moduleRights = $me->getModuleRights('actes');
if (! $authorizationChecker->isGranted(ModuleAttribute::AgentAccess, $moduleRights)) {
    Helpers::returnAndExit(1, "Accès refusé", WEBSITE_SSL);
}

try {
    $id = Helpers::getIntFromPost("id");
} catch (Exception $e) {
    Helpers::returnAndExit(1, $e->getMessage(), Helpers::getLink("/modules/actes/actes_batch_handle.php"));
}

$myAuthority = new Authority($me->get("authority_id"));

$zeBatch = new ActesBatch();

if (isset($id) && ! empty($id)) {
    $zeBatch->setId($id);
    if ($zeBatch->init()) {
        $owner = new User($zeBatch->get("user_id"));
        $owner->init();
    } else {
        Helpers::returnAndExit(1, "Erreur d'initialisation du lot.", Helpers::getLink("/modules/actes/actes_batch_handle.php"));
    }
} else {
    Helpers::returnAndExit(1, "Pas d'identifiant de lot spécifié", Helpers::getLink("/modules/actes/actes_batch_handle.php"));
}

// Vérification des permissions
if (! $authorizationChecker->isGranted(BatchAttribute::Manage, new BatchScope($owner->getId(), $owner->get("authority_id")))) {
    Helpers::returnAndExit(1, "Accès refusé", Helpers::getLink("/modules/actes/actes_batch_handle.php"));
}

if (! $zeBatch->delete()) {
    $msg = "Erreur lors de la suppression du lot :\n" . $zeBatch->getErrorMsg();

    if (! Log::newEntry(LOG_ISSUER_NAME, $msg, 3, false, 'USER', $module->get("name"), $me)) {
        $msg .= "\nErreur de journalisation.";
    }

    Helpers::returnAndExit(1, $msg, Helpers::getLink("/modules/actes/actes_batch_handle.php"));
} else {
    $msg = "Suppression du lot n°" . $zeBatch->getId() . ". Résultat ok.";

    if (! Log::newEntry(LOG_ISSUER_NAME, $msg, 1, false, 'USER', $module->get("name"), $me)) {
        $msg .= "\nErreur de journalisation.";
    }

    Helpers::returnAndExit(0, $msg, Helpers::getLink("/modules/actes/actes_batch_handle.php"));
}
