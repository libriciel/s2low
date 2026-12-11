<?php

use S2low\Security\Voter\AdministrationAttribute;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Database;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\ServiceUser;
use S2lowLegacy\Class\User;

$me = new User();

if (!$me->authenticate()) {
    $_SESSION["error"] = "Échec de l'authentification";
    header("Location: " . Helpers::getLink("connexion-status"));
    exit();
}

if (! LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted(AdministrationAttribute::AnyAdmin)) {
    $_SESSION["error"] = "Accès refusé";
    header("Location: " . WEBSITE_SSL);
    exit();
}


$serviceUser = new ServiceUser(LegacyObjectsManager::getObject(Database::class));
