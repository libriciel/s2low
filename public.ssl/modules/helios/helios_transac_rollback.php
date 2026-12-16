<?php

use S2low\Enum\HeliosStatus;
use S2low\Security\Voter\AdministrationAttribute;
use S2low\Services\Helios\HeliosAnalyseFichierAEnvoyerWorker;
use S2lowLegacy\Class\Initialisation;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\WorkerScript;
use S2lowLegacy\Lib\Recuperateur;
use S2lowLegacy\Model\HeliosTransactionsSQL;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/** @var Initialisation $initialisation */
/** @var HeliosTransactionsSQL $transactionSQL */
/** @var WorkerScript $workerScript */

[$initialisation,$transactionSQL,$workerScript] = LegacyObjectsManager::getLegacyObjectInstancier()
    ->getArray([Initialisation::class,HeliosTransactionsSQL::class,WorkerScript::class]);

$initData = $initialisation->doInit();
$initialisation->initModule($initData, Initialisation::MODULENAMEHELIOS);

if (! LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class)->isGranted(AdministrationAttribute::SuperAdmin)) {
    $_SESSION['error'] = "Réservé au super admin";
    header('Location: index.php');
    exit_wrapper();
}
$recuperateur = new Recuperateur($_POST);

$id = $recuperateur->getInt('id');
$transactionInfo = $transactionSQL->getInfo($id);

$message = "La transaction $id est de nouveau à l'état posté.";

$transactionSQL->updateStatus($id, HeliosStatus::POSTE->value, $message);
$transactionSQL->setInfoFromPESAller($id, [
    'nom_fic' => null,
    'cod_col' => null,
    'cod_bud' => null,
    'id_post' => null
]);

$workerScript->putJobByQueueName(HeliosAnalyseFichierAEnvoyerWorker::QUEUE_NAME, $id);


$_SESSION['error'] = $message;
header_wrapper("Location: helios_transac_show.php?id=$id");
exit_wrapper();
