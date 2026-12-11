#! /bin/bash
set -e

# Utiliser pour creer un fichier de settings en fonction des variables d'environnement (envoye par Docker)
#TODO : integrer les variables WEB_HTTP_PORT et WEB_HTTPS_PORT

cat <<EOF
<?php

define("WEBSITE","http://${APP_HOST}${HTTP_PORT/$HTTP_PORT/:}${HTTP_PORT:-}/");
define("WEBSITE_SSL","https://${APP_HOST}${HTTPS_PORT/$HTTPS_PORT/:}${HTTPS_PORT:-}/");
define("WEBSITE_MAIL","https://${MAILSEC_HOST}${HTTPS_PORT/$HTTPS_PORT/:}${HTTPS_PORT:-}/");
define("OPERATEUR_DE_TELETRANSMISSION","${OPERATEUR_DE_TELETRANSMISSION:-Libriciel SCOP}");

define('ONLY_USE_VALIDCARGS', ${ONLY_USE_VALIDCARGS:-false});

define("TDT_FROM_EMAIL","${TDT_FROM_EMAIL:-Tiers de télétransmission <s2low@s2low.docker.libriciel.fr>}");

define('ACTES_TDT_MAIL_ADDRESS', "${ACTES_TDT_MAIL_ADDRESS:-s2low@s2low.docker.libriciel.fr}");

define('ACTES_APPLI_NAME', "${ACTES_APPLI_NAME:-TACT}");
define('ACTES_APPLI_TRIGRAMME', "${ACTES_APPLI_TRIGRAMME:-abc}");
define('ACTES_APPLI_QUADRIGRAMME', "${ACTES_APPLI_QUADRIGRAMME:-TACT}");
define('ACTES_MAIL_BACKUP', "${ACTES_MAIL_BACKUP:-}");
define('ACTES_COMMON_BROADCAST_EMAILS', "${ACTES_COMMON_BROADCAST_EMAILS:-}");

define('HELIOS_OCRE_FILE_PATH','/data/tdt-workspace/helios/ocre/');
define('EXPORT_LOGS_DIRECTORY','/data/tdt-workspace/logs-export/');

define('EMAIL_ADMIN_TECHNIQUE',"${EMAIL_ADMIN_TECHNIQUE:-noreply@locahost}");

define('ACTES_ALWAYS_CAN_VALIDATE',${ACTES_ALWAYS_CAN_VALIDATE:-false});

define('WEBMASTER',"${WEBMASTER:-mailto:webmaster@s2low.docker.libriciel.fr}");
EOF
