<?php

use S2low\Security\Voter\AdministrationAttribute;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Initialisation;
use S2lowLegacy\Lib\Recuperateur;
use S2lowLegacy\Lib\SirenFactory;
use S2lowLegacy\Lib\SQLQuery;
use S2lowLegacy\Model\AuthorityGroupSirenSQL;
use S2lowLegacy\Model\GroupSQL;

/** @var  SirenFactory $sirenFactory */
/** @var Initialisation $initialisation */
/** @var SQLQuery $sqlQuery */
[$sirenFactory,$initialisation,$sqlQuery ] = LegacyObjectsManager::getLegacyObjectInstancier()
    ->getArray([SirenFactory::class,Initialisation::class, SQLQuery::class]);

$initData = $initialisation->doInit();

if (! LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted(AdministrationAttribute::SuperAdmin)) {
    header('Location: index.php');
    exit;
}


$recuperateur = new Recuperateur($_POST);

$id = $recuperateur->get('id');
$siren = $sirenFactory->get($recuperateur->get('siren'));

$authorityGroup = LegacyObjectsManager::getObject(GroupSQL::class);

if (!(is_numeric($id) && floatval($id) == intval(floatval($id)))) {
    $_SESSION['error'] = "L'id $id fournie n'est pas un entier.";
    header('Location: ' . WEBSITE_SSL);
    exit;
}

if (empty($authorityGroup->getInfo($id))) {
    $_SESSION['error'] = "Le groupe $id n'existe pas.";
    header('Location: ' . WEBSITE_SSL);
    exit;
}

if (!$siren->isValid()) {
    $_SESSION['error'] = 'Le siren ' . $siren->getValue() . ' ne semble  pas valide.';
    header('Location: ' . \S2lowLegacy\Class\LegacyObjectsManager::getLegacyObjectInstancier()->get(\S2low\Helpers\RequeteHelper::class)->getLink("/admin/groups/admin_group_edit.php?id=$id"));
    exit;
}

$authorityGroupSirenSQL = LegacyObjectsManager::getObject(AuthorityGroupSirenSQL::class);

if ($authorityGroupSirenSQL->exist($id, $siren->getValue())) {
    $_SESSION['error'] = 'Le siren existe déjà dans ce groupe';
    header('Location: ' . \S2lowLegacy\Class\LegacyObjectsManager::getLegacyObjectInstancier()->get(\S2low\Helpers\RequeteHelper::class)->getLink("/admin/groups/admin_group_edit.php?id=$id"));
    exit;
}

$authorityGroupSirenSQL->add($id, $siren->getValue());
$_SESSION['error'] = 'Le siren a été ajouté';
header('Location: ' . \S2lowLegacy\Class\LegacyObjectsManager::getLegacyObjectInstancier()->get(\S2low\Helpers\RequeteHelper::class)->getLink("/admin/groups/admin_group_edit.php?id=$id"));
exit;
