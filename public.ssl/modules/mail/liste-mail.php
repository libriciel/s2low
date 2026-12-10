<?php

use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Database;
use S2lowLegacy\Class\MailInit;
use S2lowLegacy\Mail\Annuaire;

if (empty($_GET['term'])) {
    return;
}

list($module, $me, $myAuthority) = MailInit::getIdentificationParameters();
$debut = urldecode($_GET['term']);

$bd = LegacyObjectsManager::getObject(Database::class);

$annuaire = new Annuaire($bd, $me->get('authority_id'));

$result = array();

foreach ($annuaire->getListeMailAndGroupe($debut) as $line) {
    $result[] = $line;
}

echo json_encode($result);
