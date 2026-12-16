<?php

use S2low\Security\Voter\AdministrationAttribute;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Authority;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\Module;
use S2lowLegacy\Class\User;
use S2lowLegacy\Lib\JSONoutput;
use S2lowLegacy\Lib\X509Certificate;

$jsonOutput = \S2lowLegacy\Class\LegacyObjectsManager::getLegacyObjectInstancier()->get(JSONoutput::class);

$x509Certificate = new X509Certificate();

$me = new User();

if (! $me->authenticate()) {
    $jsonOutput->displayErrorAndExit("Échec de l'authentification");
}

if (! LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted(AdministrationAttribute::AnyAdmin)) {
    $jsonOutput->displayErrorAndExit("Accés refusé");
}

$id = \S2lowLegacy\Class\LegacyObjectsManager::getLegacyObjectInstancier()->get(\S2low\Helpers\RequeteHelper::class)->getVarFromGet("id");

$myAuthority = new Authority($me->get("authority_id"));

$him = new User();
$him->setId($id);
$him->init();

if (! LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted(AdministrationAttribute::SuperAdmin) && ! $me->canEditUser($id)) {
    $jsonOutput->displayErrorAndExit("Impossible de d'accéder à cet utilisateur. Accés refusé.");
}

foreach (array('name','givenname','login','email','telephone','status','authority_id','authority_group_id','role','certificate') as $key) {
    $result[$key] = $him->get($key);
}

$modules = Module::getActiveModulesList();
foreach ($modules as $module) {
    $result['module'][$module['id']] = $him->getPerm($module["name"]);
}
$result['other_id'] = $him->getIdFromCertData($him->get("certificate_hash"));


$jsonOutput->display($result);
