<?php

use S2low\Security\Voter\ModuleAttribute;
use S2low\Security\Voter\TransactionAttribute;
use S2low\Security\Voter\TransactionScope;
use S2lowLegacy\Class\actes\ActesStatusSQL;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\Initialisation;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Module;
use S2lowLegacy\Class\User;
use S2lowLegacy\Lib\Recuperateur;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/** @var Initialisation $initialisation */
/** @var ActesTransactionsSQL $actesTransactionSQL */

[$initialisation, $actesTransactionSQL] = LegacyObjectsManager::getLegacyObjectInstancier()
    ->getArray([Initialisation::class, ActesTransactionsSQL::class]);

$initData = $initialisation->doInit();
$initialisation->initModule($initData, Initialisation::MODULENAMEACTES);

$recuperateur = new Recuperateur($_GET);

$id = $recuperateur->getInt('id');


$module = new Module();
if (!$module->initByName('actes')) {
    Helpers::returnAndExit(1, "Erreur d'initialisation du module", WEBSITE_SSL);
}

$me = new User();

if (!$me->authenticate()) {
    Helpers::returnAndExit(1, "Échec de l'authentification", Helpers::getLink('connexion-status'));
}

// TODO : vérifier si ce n'est pas redondant avec ce qui se passe dans doInit
$authorizationChecker = LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class);
$moduleRights = $me->getModuleRights('actes');
if (! $authorizationChecker->isGranted(ModuleAttribute::Access, $moduleRights)) {
    Helpers::returnAndExit(1, 'Accès refusé', WEBSITE_SSL);
}

$trans = new ActesTransaction();
$trans->setId($id);
if (!$trans->init()) {
    Helpers::returnAndExit(
        1,
        "Erreur d'initialisation de la transaction.",
        Helpers::getLink('/modules/actes/index.php')
    );
}

$envelope = new ActesEnvelope($trans->get('envelope_id'));
$envelope->init();

$owner = new User($envelope->get('user_id'));
$owner->init();

$transaction = new TransactionScope($owner->getId(), $owner->get('authority_id'), $moduleRights);
if (! $authorizationChecker->isGranted(TransactionAttribute::View, $transaction)) {
    Helpers::returnAndExit(1, 'Accès refusé', Helpers::getLink('/modules/actes/index.php'));
}

$info = $actesTransactionSQL->getStatusInfoWithFluxRetour($id, ActesStatusSQL::STATUS_ACQUITTEMENT_RECU);

if (!$info) {
    Helpers::returnAndExit(1, "Cette transaction n'existe pas", 'index.php');
}

header_wrapper('Content-type: application/xml');
echo $info['flux_retour'];
