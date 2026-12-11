<?php

/* Quel bordel, des fois on appel config.php, des fois init.php. Je rajoute ca la a cause de Monolog */

use S2lowLegacy\Class\Helpers;

require_once __DIR__ . "/../vendor/autoload.php";

require_once(__DIR__ . "/LoadLocalSettings.php");


ini_set("error_reporting", E_ALL);

date_default_timezone_set("Europe/Paris");

//Attention, changement de la locale LC_TIME : ne pas la redéfinir dans le fichier LocalSettings !!!
//Cette locale est cohérente avec le code de S2low
setlocale(LC_TIME, "fr_FR.UTF-8");

if (! defined("OPERATEUR_DE_TELETRANSMISSION")) {
    define("OPERATEUR_DE_TELETRANSMISSION", "Libriciel SCOP");
}


if (!defined("EMAIL_ADMIN")) {
        define("EMAIL_ADMIN", "noreply@s2low.docker.libriciel.fr");
}

// Adresse email sur laquelle seront reçu les alertes critiques du système nécessitant une intervention immédiate
// Possibilité de mettre plusieurs emails séparés par des virgules
if (!defined("EMAIL_ADMIN_TECHNIQUE")) {
    define("EMAIL_ADMIN_TECHNIQUE", "noreply@libriciel.net");
}

if (!defined("WEBSITE_TITLE")) {
        define('WEBSITE_TITLE', "Tiers de téléransmission multiprotocoles");
}

if (!defined('WEBSITE')) {
        define('WEBSITE', "http://s2low.docker.libriciel.fr/");
}

if (!defined('WEBSITE_SSL')) {
        define('WEBSITE_SSL', "https://s2low.docker.libriciel.fr/");
}

if (!defined('WEBSITE_MAIL')) {
    define('WEBSITE_MAIL', "https://mail.s2low.docker.libriciel.fr/");
}

if (!defined('WEBMASTER')) {
        define('WEBMASTER', "mailto:webmaster@s2low.docker.libriciel.fr");
}

// Adresse du From des emails émis
if (!defined('TDT_FROM_EMAIL')) {
        define('TDT_FROM_EMAIL', "Tiers de télétransmission <s2low@s2low.docker.libriciel.fr>");
}

// Constantes générales
if (!defined('TRACE_FILE_PATH')) {
    //TODO supprimer la classe Trace et utiliser le Logger principal
    define('TRACE_FILE_PATH', '/data/log/slow.log');
}


// Nombre d'élément affichés par défaut par page dans les listes
if (!defined('DEFAULT_ITEMS_PER_PAGE')) {
        define('DEFAULT_ITEMS_PER_PAGE', 10);
}

//Chemin vers openssl version > 1.0.0a
if (!defined("OPENSSL_PATH")) {
        define("OPENSSL_PATH", "/usr/bin/openssl");
}


//Paramètre outils de signature XML
if (!defined("XMLSEC1_PATH")) {
    define("XMLSEC1_PATH", "/usr/bin/xmlsec1");
}

if (! defined("ONLY_USE_VALIDCARGS")) {
    define("ONLY_USE_VALIDCARGS", false);
}

//Emplacement d'un répertoire contenant le "hasher" des autorités de certification RGS
//voir "man c_rehash" pour le "hasher"
//Ce répertoire ne doit contenir que des certificats RGS et sert à signer et télétransmettre des flux Actes
if (! defined("RGS_VALIDCA_PATH")) {
    $pathToRgsValidca = "/data/certificates/_validca/validca/";
    if (ONLY_USE_VALIDCARGS) {
        $pathToRgsValidca = "/data/certificates/_validca/validcargs/";
    }
    define("RGS_VALIDCA_PATH", $pathToRgsValidca);
}

//Emplacement des certificats permettant la connexion à la plateforme ainsi que la signature et la télétransmission
//des flux PES
if (! defined("EXTENDED_VALIDCA_PATH")) {
    $pathToRgsValidca = "/data/certificates/_validca/validca/";
    if (ONLY_USE_VALIDCARGS) {
        $pathToRgsValidca = "/data/certificates/_validca/validcargs/";
    }
    define("EXTENDED_VALIDCA_PATH", $pathToRgsValidca);
}

//Permet de définir le nombre de mois pendant lequelle un enregistrement est gardé dans la table logs avant
//d'être déposé dans la table logs_historique
if (! defined("KEEP_NB_MONTHS_IN_LOGS")) {
    define("KEEP_NB_MONTHS_IN_LOGS", 6);
}

if (!defined("WORKSPACE_DIRECTORY")) {
    define("WORKSPACE_DIRECTORY", "/data/tdt-workspace/");
}
if (!defined("EXPORT_LOGS_DIRECTORY")) {
    define("EXPORT_LOGS_DIRECTORY", WORKSPACE_DIRECTORY . "logs-export/");
}


///////////////////////////////////
///// Paramètres module Actes /////
///////////////////////////////////

// Nom de l'application vis à vis du MIAT
if (!defined('ACTES_APPLI_NAME')) {
        define('ACTES_APPLI_NAME', 'TACT');
}

// Trigramme de l'application pour la génération des noms d'archive .tar.gz
if (!defined('ACTES_APPLI_TRIGRAMME')) {
        define('ACTES_APPLI_TRIGRAMME', 'abc');
}

if (!defined('ACTES_APPLI_QUADRIGRAMME')) {
    define('ACTES_APPLI_QUADRIGRAMME', 'TACT');
}


// Taille maximum autorisée des archives (en octets)
if (!defined('ACTES_ARCHIVE_MAX_SIZE')) {
        define('ACTES_ARCHIVE_MAX_SIZE', 150 * 1024 * 1024);
}

// Taille maximum pour les envois de fichiers par lot
if (!defined('ACTES_MAX_BATCH_UPLOAD_SIZE')) {
        define('ACTES_MAX_BATCH_UPLOAD_SIZE', 150 * 1024 * 1024);
}

// Adresse életronique du TdT pour le retour des messages du MIAT
if (!defined('ACTES_TDT_MAIL_ADDRESS')) {
        define('ACTES_TDT_MAIL_ADDRESS', 's2low@s2low.docker.libriciel.fr');
}

// Répertoire de stockage des fichiers envoyés par les utilisateurs (archives .tar.gz)
if (!defined('ACTES_FILES_UPLOAD_ROOT')) {
        define('ACTES_FILES_UPLOAD_ROOT', WORKSPACE_DIRECTORY . 'actes/uploads');
}

// Répertoire de stockage des fichiers constituant les lots
if (!defined('ACTES_BATCHES_UPLOAD_ROOT')) {
        define('ACTES_BATCHES_UPLOAD_ROOT', WORKSPACE_DIRECTORY . 'actes/batchs');
}


// Liste des adresses de destinataires des notification commune écoutes les collectivités de l'instance
if (!defined('ACTES_COMMON_BROADCAST_EMAILS')) {
    define('ACTES_COMMON_BROADCAST_EMAILS', 'defaut@s2low.docker.libriciel.fr');
}

// Restreindre ou non plusieurs demandes de classification par jour par collectivité (1 par jour si restreint)
if (!defined('ACTES_RESTRICT_CLASSIF_REQUEST_FREQUENCY')) {
    define('ACTES_RESTRICT_CLASSIF_REQUEST_FREQUENCY', false);
}


//Permet sur un site de formation ou de démonstration de ne pas attendre la durée légale de deux mois avant de valider une transaction ACTE.
if (!defined('ACTES_ALWAYS_CAN_VALIDATE')) {
    define('ACTES_ALWAYS_CAN_VALIDATE', false);
}


////////////////////////////////////
///// Paramètres module Helios /////
////////////////////////////////////
if (!defined('HELIOS_FILES_ROOT')) {
    define('HELIOS_FILES_ROOT', WORKSPACE_DIRECTORY . 'helios/');
}

// Répertoire de stockage des fichiers envoyés par les utilisateurs
if (!defined('HELIOS_FILES_UPLOAD_ROOT')) {
    define('HELIOS_FILES_UPLOAD_ROOT', HELIOS_FILES_ROOT . 'sending/');
}
// Repertoire de stockage des reponses
if (!defined('HELIOS_RESPONSES_ROOT')) {
    define('HELIOS_RESPONSES_ROOT', HELIOS_FILES_ROOT . 'response/');
}

// Repertoire de stockage des reponses en erreur
if (!defined('HELIOS_RESPONSES_ERROR_PATH')) {
    define('HELIOS_RESPONSES_ERROR_PATH', HELIOS_FILES_ROOT . 'response_error/');
}


// Repertoire de stockage des fichiers temporaires à envoyer au FTP
if (!defined('HELIOS_FILES_UPLOAD_TMP')) {
    define('HELIOS_FILES_UPLOAD_TMP', HELIOS_FILES_ROOT . 'sending-tmp/');
}

if (!defined("HELIOS_ZIP_BEFORE_SEND")) {
    define("HELIOS_ZIP_BEFORE_SEND", false);
}

if (!defined('HELIOS_FTP_RESPONSE_TMP_LOCAL_PATH')) {
    define('HELIOS_FTP_RESPONSE_TMP_LOCAL_PATH', HELIOS_FILES_ROOT . 'response_tmp/');
}

if (!defined('HELIOS_MAX_UPLOAD_SIZE')) {
    define('HELIOS_MAX_UPLOAD_SIZE', 128 * 1024 * 1024);
}

if (!defined("HELIOS_OCRE_FILE_PATH")) {
    define("HELIOS_OCRE_FILE_PATH", HELIOS_FILES_ROOT . "ocre/");
}

if (!defined("HELIOS_OCRE_EXPORT_URL")) {
    define("HELIOS_OCRE_EXPORT_URL", "http://localhost/phpstorm/pastell-ocre/script/receive-ocre.php");
}

if (!defined("HELIOS_OCRE_PASSWORD")) {
    define("HELIOS_OCRE_PASSWORD", "changme");
}

if (! defined("HELIOS_DO_NOT_VERIFY_NOM_FIC_UNICITY")) {
    //Permet de faire sauter la vérication de l'unicité du NomFic dans les PES_Aller
    //Il faut mettre cette constante à faux et explicitement coché une case sur l'autorité sur la console
    define("HELIOS_DO_NOT_VERIFY_NOM_FIC_UNICITY", false);
}

///////////////////////////////////
///// Paramètres module Mail  /////
///////////////////////////////////
// Répertoire de stockage des fichiers envoyés par les utilisateurs
if (!defined('MAIL_FILES_UPLOAD_ROOT')) {
    define('MAIL_FILES_UPLOAD_ROOT', WORKSPACE_DIRECTORY . 'mail/');
}

if (! defined("TESTING_ENVIRONNEMENT")) {
    define("TESTING_ENVIRONNEMENT", false);
}

//Ceci doit toujours etre la fin du fichier
require_once('config-static.php');
