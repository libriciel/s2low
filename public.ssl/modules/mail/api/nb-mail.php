<?php

use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Database;
use S2lowLegacy\Class\MailInit;
use S2lowLegacy\Mail\MailList;

list($module, $me, $myAuthority) = MailInit::getIdentificationParameters();

$db = LegacyObjectsManager::getObject(Database::class);
$mailList = new MailList($db, $me->getId());

echo $mailList->getNb();
