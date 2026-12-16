<?php

namespace S2lowLegacy\Controller;

use DOMDocument;
use Exception;
use S2low\Enum\HeliosStatus;
use S2low\Security\Voter\ModuleAttribute;
use S2low\Services\CloudFileStorageInterface;
use S2low\Services\Helios\HeliosAnalyseFichierAEnvoyerWorker;
use S2low\Services\LocalFileResolver;
use S2lowLegacy\Class\helios\HeliosStorePESAllerWorker;
use S2lowLegacy\Class\Helpers;
use S2lowLegacy\Class\Log;
use S2lowLegacy\Class\Module;
use S2lowLegacy\Class\RgsConnexion;
use S2lowLegacy\Class\User;
use S2lowLegacy\Class\WorkerScript;
use S2lowLegacy\Lib\ObjectInstancier;
use S2lowLegacy\Model\AuthoritySiretSQL;
use S2lowLegacy\Model\AuthoritySQL;
use S2lowLegacy\Model\HeliosRetourSQL;
use S2lowLegacy\Model\HeliosTransactionsSQL;
use S2lowLegacy\Model\ModuleSQL;
use S2lowLegacy\Model\UserSQL;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class HeliosController extends Controller
{
    private const MODULE_NAME = 'helios';

    private $helios_max_upload_size;

    public function __construct(
        #[Autowire(service: 'app.localFileResolver.pes_aller')]
        private readonly LocalFileResolver $pesAllerResolver,
        #[Autowire(service: 'app.store.file.pes_aller')]
        private readonly CloudFileStorageInterface $cloudPesAllerStorage,
        private readonly HeliosRetourSQL $heliosRetourSQL,
        ObjectInstancier $objectInstancier,
        private readonly HeliosTransactionsSQL $heliosTransactionsSQL,
        private readonly UserSQL $userSQL,
        private readonly AuthoritySQL $authoritySQL,
        private readonly ModuleSQL $moduleSQL,
        private readonly AuthoritySiretSQL $authoritySiretSQL,
        #[Autowire('%app.website_ssl_url%')]
        private readonly string $websiteSslUrl,
        #[Autowire('%app.helios_file_root%')]
        private readonly string $heliosFilesRoot,
        #[Autowire('%app.log_issuer_name%')]
        private readonly string $logIssuerName,
        #[Autowire('%app.helios_max_upload_size%')]
        int $heliosMaxUploadSizeBytes,
    ) {
        parent::__construct($objectInstancier);
        $this->setHeliosMaxUploadSize($heliosMaxUploadSizeBytes);
    }

    public function setHeliosMaxUploadSize($helios_max_upload_size)
    {
        $this->helios_max_upload_size = $helios_max_upload_size;
    }

    public function importAction()
    {
        $module = new Module();
        if (!$module->initByName(self::MODULE_NAME)) {
            $this->redirectSSL($this->websiteSslUrl, "Erreur d'initialisation du module");
        }

        $me = new User();
        if (!$me->authenticate()) {
            $this->redirectSSL(Helpers::getLink("connexion-status"), "Échec de l'authentification");
        }

        $userId = $me->getId();

        if (! $this->isGranted(ModuleAttribute::Create, $me->getModuleRights(self::MODULE_NAME))) {
            $this->redirectSSL($this->websiteSslUrl, "Accès refusé");
        }

        $id_transaction = false;

        try {
            $id_transaction = $this->import($userId);
        } catch (Exception $e) {
            Helpers :: returnAndExit(1, $e->getMessage(), Helpers::getLink("/modules/helios/helios_fichier_import.php"));
        }




        $msg = "Création de la transation n°" . $id_transaction . ". Résultat ok.";
        Helpers :: returnAndExit(0, $msg, Helpers::getLink("/modules/helios/helios_transac_show.php?id=") . $id_transaction);
    }

    public function import($user_id)
    {
        $rgsConnexion = $this->getObjectInstancier()->get(RgsConnexion::class);
        if (! $rgsConnexion->isRgsConnexion()) {
            throw new Exception("Votre certificat n'est pas RGS et ne vous permet donc pas de télétransmettre");
        }

        if (empty($_FILES['enveloppe'])) {
            throw new Exception("Aucune enveloppe trouvée : la taille de l'enveloppe dépasse probablement la taille maximum");
        }

        if ($_FILES['enveloppe']['error'] != UPLOAD_ERR_OK) {
            throw new Exception(
                "Erreur lors du téléchargement du fichier : code {$_FILES['enveloppe']['error']}"
            );
        }


        $file_size = $_FILES['enveloppe']['size'];

        if ($file_size > $this->helios_max_upload_size) {
            $message = "Taille de fichier supérieure à la limite autorisée (" .
                ($this->helios_max_upload_size / 1024 / 1024) . " Mo maximum).";
            throw new Exception($message);
        }

        if ($file_size == 0) {
            $message = "Le fichier présenté est vide (0 octet)";
            throw new Exception($message);
        }

        $heliosTransactionSQL = $this->heliosTransactionsSQL;
        try {
            $SHA1 = sha1_file($_FILES['enveloppe']['tmp_name']);
        } catch (Exception $e) {
            throw new Exception("Échec lors du téléchargement du fichier");
        }

        if ($heliosTransactionSQL->isDuplicate($SHA1)) {
            throw new Exception("doublon détecté. Ce fichier a déjà été posté.");
        }

        $pes_aller_destination = $this->pesAllerResolver->getFullPathFromFilePath($SHA1);

        try {
            $pes_aller_original_name = $_FILES['enveloppe']['name'];
            if (!move_uploaded_file_wrapper($_FILES['enveloppe']['tmp_name'], $pes_aller_destination)) {
                throw new Exception("Échec lors du téléchargement du fichier");
            }
        } catch (Exception $e) {
            throw new Exception("Échec lors du téléchargement du fichier");
        }
        return $this->importFile($user_id, $pes_aller_destination, $pes_aller_original_name);
    }

    public function importFile($user_id, $filepath, $original_filename)
    {
        $heliosTransactionSQL = $this->heliosTransactionsSQL;

        $userSQL = $this->userSQL;
        $user_info = $userSQL->getInfo($user_id);

        $authoritySQL = $this->authoritySQL;
        $authority_info = $authoritySQL->getInfo($user_info['authority_id']);

        $moduleSQL = $this->moduleSQL;
        $module_info = $moduleSQL->getInfoByName(self::MODULE_NAME);

        $siren = $authority_info['siren'];

        $filesize = filesize($filepath);
        $sha1 = sha1_file($filepath);
        $id_transaction = $heliosTransactionSQL->create($original_filename, $sha1, $user_id, $user_info['authority_id'], $filesize, $siren);

        if (! $moduleSQL->hasDroit($module_info['id'], $user_id, 'TT')) {
            $state = HeliosStatus::ATTENTE_POSTEE->value;
            $message = "Fichier en attente d'être télétransmis";
        } else {
            $state = HeliosStatus::POSTE->value;
            $message = "Fichier bien reçu par la plate-forme S2low";
        }
        $heliosTransactionSQL->updateStatus($id_transaction, $state, $message);

        $msg = "Création de la transation n°" . $id_transaction . ". Résultat ok.";
        Log :: newEntry($this->logIssuerName, $msg, 1, false, 'USER', self::MODULE_NAME, false, $user_id);

        $workerScript = $this->getObjectInstancier()->get(WorkerScript::class);
        $workerScript->putJobByClassName(HeliosStorePESAllerWorker::class, $id_transaction);
        if ($state == HeliosStatus::POSTE->value) {
            //TODO : Quickfix pour permettre d'utiliser un Worker utilisant des composants Symfony
            $workerScript->putJobByQueueName(HeliosAnalyseFichierAEnvoyerWorker::QUEUE_NAME, $id_transaction);
        }
        return $id_transaction;
    }

    public function importAPIAction()
    {
        $module = new Module();
        if (!$module->initByName(self::MODULE_NAME)) {
            echo "KO\nErreur d'initialisation du module";
            exit();
        }

        $me = new User();
        if (! $me->authenticate()) {
            echo "KO\nÉchec de l'authentification";
            exit();
        }

        $userId = $me->getId();

        if (! $this->isGranted(ModuleAttribute::Create, $me->getModuleRights(self::MODULE_NAME))) {
            echo "KO\nAccès refusé";
            exit_wrapper();
        }


        $doc = new DOMDocument("1.0", "UTF-8");
        $doc->formatOutput = true;
        $doc->preserveWhiteSpace = false;
        $root = $doc->createElement("import");
        $doc->appendChild($root);
        $idElement = $doc->createElement("id");
        $resultatElement = $doc->createElement("resultat");
        $messageElement = $doc->createElement("message");

        $root->appendChild($idElement);
        $root->appendChild($resultatElement);
        $root->appendChild($messageElement);

        try {
            $id_transaction = $this->import($userId);
            $msg = "Téléchargement du fichier réussi.";
            $idElement->appendChild($doc->createTextNode($id_transaction));
            $resultatElement->appendChild($doc->createTextNode("OK"));
            $messageElement->appendChild($doc->createTextNode($msg));
        } catch (Exception $e) {
            $resultatElement->appendChild($doc->createTextNode("KO"));
            $messageElement->appendChild($doc->createTextNode($e->getMessage()));
        }

        $xmlFile = $this->heliosFilesRoot . "/temp/import-" . date('YmdHis') . mt_rand(0, mt_getrandmax()) . ".xml";


        $doc->save($xmlFile);

        if (!Helpers::sendFileToBrowser($xmlFile, "import.xml", "text/xml")) {
            echo "KO\nimpossible d'envoyer le fichier XML";
        }
        unlink($xmlFile);
        $this->controller_exit();
    }

    public function updateSiretFromPESAller($min_id = 0)
    {
        $authoritySiretSQL = $this->authoritySiretSQL;
        $heliosTransactionSQL = $this->heliosTransactionsSQL;
        $id_list = $heliosTransactionSQL->getAllId($min_id);
        foreach ($id_list as $transaction_id) {
            $info = $heliosTransactionSQL->getInfo($transaction_id);

            $pes_aller_path = $this->pesAllerResolver->getFullPath($info['id']);
            $this->cloudPesAllerStorage->downloadFileFromCloud($transaction_id);

            if (! file_exists($pes_aller_path)) {
                echo "Transaction $transaction_id : le fichier PES ALLER n'est pas disponible\n";
                continue;
            }

            $xml = simplexml_load_file($pes_aller_path, "SimpleXMLElement", LIBXML_PARSEHUGE);
            if (is_null($xml->EnTetePES->IdColl)) {       //Quickfix migration php8
                echo "Transaction $transaction_id : le fichier PES ALLER ne contient pas de SIRET !\n";
                continue;
            }
            $siret = strval($xml->EnTetePES->IdColl['V']);
            if (! $siret) {
                echo "Transaction $transaction_id : le fichier PES ALLER ne contient pas de SIRET !\n";
                continue;
            }
            $authoritySiretSQL->add($info['authority_id'], $siret);
            echo "Transaction $transaction_id : siret $siret ajouté à la collectivite {$info['authority_id']}\n";
        }
    }

    public function getPESRetourListAction()
    {
        $msg = "";
        try {
            $doc = new DOMDocument();
            $doc->formatOutput = true;
            $doc->preserveWhiteSpace = false;
            $root = $doc->createElement("liste");
            $doc->appendChild($root);

            $module = new Module();
            if (!$module->initByName("helios")) {
                $msg = "Erreur d'initialisation du module";
                throw new Exception('KO');
            }
            $me = new User();

            if (! $me->authenticate()) {
                $msg = "Échec de l'authentification";
                throw new Exception('KO');
            }

            if (! $this->isGranted(ModuleAttribute::Access, $me->getModuleRights('helios'))) {
                $msg = "Accès refusé";
                throw new Exception('KO');
            }

            $envelops = $this->heliosRetourSQL->getList($me->get("authority_id"));

            $idCollElement = $doc->createElement("idColl", $me->get('authority_id'));
            $resultatElement = $doc->createElement("resultat");
            $messageElement = $doc->createElement("message");
            $dateDemandeElement = $doc->createElement("dateDemande", date("Y-m-d h:i:s"));
            $root->appendChild($idCollElement);
            $root->appendChild($resultatElement);
            $root->appendChild($messageElement);
            $root->appendChild($dateDemandeElement);


            foreach ($envelops as $envelope) {
                $pes_retourElement = $doc->createElement("pes_retour");
                $pes_retourElement->appendChild($doc->createElement("id", $envelope['id']));
                $pes_retourElement->appendChild($doc->createElement("nom", $envelope["filename"]));
                $pes_retourElement->appendChild($doc->createElement("date", $envelope["date"]));
                $root->appendChild($pes_retourElement);
            }
            $msg = "liste réussi";
        } catch (Exception $e) {
            if (! isset($resultatElement)) {
                $resultatElement = $doc->createElement("resultat");
                $root->appendChild($resultatElement);
            }
            $resultatElement->appendChild($doc->createTextNode("KO"));
        }
        if (! isset($messageElement)) {
            $messageElement = $doc->createElement("message");
            $root->appendChild($messageElement);
        }
        $messageElement->appendChild($doc->createTextNode($msg));

        header_wrapper("Content-type: text/xml");
        echo $doc->saveXML();

        $this->controller_exit();
    }
}
