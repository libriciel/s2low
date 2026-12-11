<?php

/////////////////////////////////////////////
// En principe ne pas modifier ci-dessous  //
/////////////////////////////////////////////

define('SITEROOT', __DIR__ . "/../");


// Emplacement des templates HTML
define('HTML_TEMPLATE_PATH', SITEROOT . '/public/custom/templates');
// Template par défaut
define('DEFAULT_HTML_TEMPLATE', 'generic.tpl.php');

// Nom de l'application lors de la génération d'entrée de journal
define('LOG_ISSUER_NAME', 'Interface Web');

//Emplacement du schéma des PES V2
define('HELIOS_XSD_PATH', __DIR__ . '/../xsd/schemas_pes_v5.30/');
