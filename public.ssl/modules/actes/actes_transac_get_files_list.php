<?php

// Instanciation du module courant
use S2low\Enum\ActesStatus;
use S2low\Security\Voter\AdministrationAttribute;
use S2low\Security\Voter\ModuleAttribute;
use S2low\Security\Voter\TransactionAttribute;
use S2low\Security\Voter\TransactionScope;
use S2lowLegacy\Class\Authority;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Module;
use S2lowLegacy\Class\User;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

$module = new Module();
if (! $module->initByName('actes')) {
    echo "KO\nErreur d'initialisation du module";
    exit_wrapper();
}
$me = new User();

if (! $me->authenticate()) {
    echo "KO\nÉchec de l'authentification";
    exit_wrapper();
}

$authorizationChecker = LegacyObjectsManager::getObject(AuthorizationCheckerInterface::class);
$moduleRights = $me->getModuleRights('actes');
if (! $authorizationChecker->isGranted(ModuleAttribute::AgentAccess, $moduleRights)) {
    echo "KO\nAccès refusé";
    exit_wrapper();
}

$myAuthority = new Authority($me->get('authority_id'));

// Recuperation des variables du GET
$transId = intval(Helpers::getVarFromGet('transaction'));
$transUniqueId = intval(Helpers::getVarFromGet('unique_id'));

if (! empty($transUniqueId)) {
    $transId = ActesTransaction::getTransactionFromUniqueId($transUniqueId);
}


if (! empty($transId)) {
    $zeTrans = new ActesTransaction();
    $zeTrans->setId($transId);
} else {
    echo "KO\nNuméro de transaction invalide.";
    exit_wrapper();
}

if ($zeTrans->init()) {
    $owner = new User($zeTrans->get('user_id'));
    $owner->init();
} else {
    echo "KO\nNuméro de transaction invalide.";
    exit_wrapper();
}

$zeEnv = new ActesEnvelope($zeTrans->get('envelope_id'));
if (! $zeEnv->init()) {
    echo "KO\nEnveloppe invalide.";
    exit_wrapper();
}

// Vérification des permissions spécifiques à la transaction
if (! $authorizationChecker->isGranted(AdministrationAttribute::SuperAdmin)) {
    $transaction = new TransactionScope($zeEnv->get('user_id'), $owner->get('authority_id'), $moduleRights);
    if (! $authorizationChecker->isGranted(TransactionAttribute::ViewAsAuthorOrAuthorityStaff, $transaction)) {
        echo "KO\nAccès refusé";
        exit_wrapper();
    }
}

$workflow = $zeTrans->fetchWorkflow();


$has_file = false;
foreach ($workflow as $stage) {
    if (! in_array($stage['status_id'], [ActesStatus::POSTE->value, ActesStatus::EN_ATTENTE_DE_TRANSMISSION->value, ActesStatus::TRANSMIS->value])) {
        $has_file = true;
    }
}
if (! $has_file) {
    echo "KO\nPas d'acquittement recu";
    exit_wrapper();
}


$files = $zeTrans->fetchFilesList();

echo json_encode($files);
