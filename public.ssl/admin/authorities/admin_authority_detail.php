<?php

use S2low\Security\Voter\AuthorityAttribute;
use S2low\Security\Voter\AuthorityScope;
use S2low\Security\Voter\AdministrationAttribute;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2low\Security\Authorization\ModuleAdministration;
use S2lowLegacy\Class\Authority;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\Module;
use S2lowLegacy\Class\User;
use S2lowLegacy\Lib\JSONoutput;
use S2lowLegacy\Model\AuthoritySQL;

list($jsonOutput, $authoritySQL, $moduleAdministration) = \S2lowLegacy\Class\LegacyObjectsManager::getLegacyObjectInstancier()
    ->getArray([JSONoutput::class, AuthoritySQL::class, ModuleAdministration::class]);

$me = new User();

if (! $me->authenticate()) {
    $jsonOutput->displayErrorAndExit("Échec de l'authentification");
}

if (! LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted(AdministrationAttribute::AnyAdmin)) {
    $jsonOutput->displayErrorAndExit("Accès refusé");
}

$id = \S2lowLegacy\Class\LegacyObjectsManager::getLegacyObjectInstancier()->get(\S2low\Helpers\RequeteHelper::class)->getVarFromGet("id");

if (! ctype_digit((string)$id)) {
    $jsonOutput->displayErrorAndExit("L'identifiant de collectivité « $id » n'est pas un nombre");
}

$authority = new Authority();
$authority->setId($id);
$authority->init();

// Vérification permission sur la collectivité
$authorityScope = AuthorityScope::existing((int)$authority->getId(), $authority->getAdministeringGroups());
if (! LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted(AuthorityAttribute::AdministerWithoutGrouplessRestriction, $authorityScope)) {
    $jsonOutput->displayErrorAndExit("Accès refusé pour la consultation de cette collectivité");
}

$info_to_display = array("id","name","siren","authority_type_id","status","email","default_broadcast_email","broadcast_email",
                            "address","postal_code","city","department","district","telephone","fax","email_mail_securise");
$saePropertiesWithoutPassword = array_diff(array_keys(AuthoritySQL::getSAEProperties()), ['pastell_password']);
$info_to_display = array_merge($info_to_display, $saePropertiesWithoutPassword);


if ($me->isGroupAdminOrSuper()) {
    $info_to_display[] = "authority_group_id";
}

if ($moduleAdministration->isHeliosAdmin((int)$id)) {
    $info_to_display[] = "helios_ftp_dest";
}

$info = $authoritySQL->getInfo($id);

foreach ($info_to_display as $i) {
    $result[$i] = $info[$i];
}

if ($me->isGroupAdminOrSuper()) {
    $modules = Module::getActiveModulesList();
    foreach ($modules as $module) {
        if ($moduleAdministration->isModuleReservedToAnotherGroup((int)$module["id"], (int)$id)) {
            continue;
        }
        $result['module'][$module["id"]] =  $authority->getModulePerm($module["id"]);
    }
}


echo $jsonOutput->display($result);
