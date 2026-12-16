<?php

use S2low\Enum\ActesStatus;

require_once(__DIR__ . "/../../init/init.php");
require_once __DIR__ . "/../PHPUnit/class/actes/ActesCreator.php";
$actesCreator = \S2lowLegacy\Class\LegacyObjectsManager::getLegacyObjectInstancier()->get(ActesCreator::class);

$transaction_id = $actesCreator->createTransaction(
    ActesStatus::POSTE->value,
    __DIR__ . "/../PHPUnit/class/actes/fixtures/abc-TACT--000000000--20170803-16.tar.gz",
    ACTES_FILES_UPLOAD_ROOT
);
