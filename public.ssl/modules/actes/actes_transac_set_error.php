<?php

use S2low\Security\Voter\AdministrationAttribute;
use S2lowLegacy\Class\actes\ActesScriptHelper;
use S2lowLegacy\Class\actes\ActesStatusSQL;
use S2lowLegacy\Class\Initialisation;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Lib\Recuperateur;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/** @var Initialisation $initialisation */
/** @var ActesScriptHelper $actesScriptHelper */

[$initialisation,$actesScriptHelper] = LegacyObjectsManager::getLegacyObjectInstancier()
    ->getArray([Initialisation::class, ActesScriptHelper::class]);

$initData = $initialisation->doInit();
$initialisation->initModule($initData, Initialisation::MODULENAMEACTES);

if (! LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted(AdministrationAttribute::SuperAdmin)) {
    header('Location: index.php');
    exit;
}
$recuperateur = new Recuperateur($_POST);

$id = $recuperateur->get('id');
$userMessage = $recuperateur->get('message');

$message = 'Transaction passée manuellement en erreur';
if ($userMessage !== false) {
    $message .= ' - ' . $userMessage;
}

$actesScriptHelper->updateStatusAndLog(
    [$id],
    ActesStatusSQL::STATUS_EN_ERREUR,
    $message
);



$_SESSION['error'] = "La transaction $id a été passée en erreur.";
header_wrapper("Location: actes_transac_show.php?id=$id");
exit_wrapper();
