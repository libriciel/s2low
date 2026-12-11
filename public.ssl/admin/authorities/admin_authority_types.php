<?php

use S2low\Security\Voter\AdministrationAttribute;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use S2lowLegacy\Class\Authority;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\User;
use S2lowLegacy\Lib\JSONoutput;

$jsonOutput = LegacyObjectsManager::getLegacyObjectInstancier()->get(JSONoutput::class);

$me = new User();

if (! $me->authenticate()) {
    $jsonOutput->displayErrorAndExit("Échec de l'authentification");
}

if (! LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted(AdministrationAttribute::GroupOrSuperAdmin)) {
    $jsonOutput->displayErrorAndExit('Accès refusé');
}

$jsonOutput->display(Authority::getAuthorityTypesIdName());
