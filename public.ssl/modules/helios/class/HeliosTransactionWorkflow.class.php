<?php

use S2lowLegacy\Class\LegacyObjectsManager;
use S2lowLegacy\Class\Database;
use S2lowLegacy\Class\DataObject;

class HeliosTransactionWorkflow extends DataObject
{
    protected $objectName = "helios_transactions_workflow";

  //des variables qui corresp. aux champs de la BD "helios_transactions_workflow"
    protected $id; // id de workflow
    protected $transaction_id; //id de la transactions
    protected $status_id; //status de la transaction
    protected $date; //le timestamp de la transaction
    protected $message; //message concernant la transaction

  //d'ici variables apparement non-utilisées ....................................
    public $files = array ();
    private $fileNameSerial;

    protected $related_transaction;

    protected $last_classification_date;

    protected $xmlFileName;
    protected $xmlFilesize;
    protected $xmlObj;


    protected $destDir;

  //..............................................................................

    protected $dbFields = array (
      // "id" => array( "descr" => "Identifiant dans le table de workflow", "type" => "isInt", "mandatory" => true),
    "transaction_id" => array (
      "descr" => "Identifiant de la transaction",
      "type" => "isInt",
      "mandatory" => true
    ),
    "status_id" => array (
      "descr" => "status du fichier",
      "type" => "isInt",
      "mandatory" => true
    ),
    "date" => array (
      "descr" => "le timestamp de la transaction ",
      "type" => "isDate",
      "mandatory" => true
    ),
    "message" => array (
      "descr" => "un message concernant la transaction",
      "type" => "isString",
      "mansatory" => true
    )
    );

  /**
   * \brief Constructeur d'une transaction
   * \param id integer Numéro d'identifiant d'une transaction existante avec laquelle initialiser l'objet
   */
    public function __construct($id = false)
    {
        parent :: __construct($id);

        $this->fileNameSerial = 1;
    }

  /**
   * \brief Méthode initialisant l'entité avec l'identifiant courant
   * \return true si succé, false sinon
  */
    public function init()
    {
        if (!parent :: init()) {
            return false;
        }

        return true;
    }

  /**
   * \brief Méhode permettant de fixer la valeur d'un attribut
   * \param $name  : Nom de l'attribut
   * \param $val : valeur de l'attribut
  */

    public function set($name, $val)
    {
        parent :: set($name, $val);
    }

  /*
   * Methodes statiques
   *
   */

  /**
    * \brief Méhode permettant de recuperer la date à la quelle le fichier a ete posté
    *
    * \param $transaction_id
    * \return la date
   */
    public static function getDatePoste($transaction_id)
    {
        $sql = "SELECT date from helios_transactions_workflow where status_id=1 AND transaction_id=" . $transaction_id;
        $db = LegacyObjectsManager::getObject(Database::class);
        $result = $db->select($sql);

        if (!$result->isError() && $result->num_row() == 1) {
            $row = $result->get_next_row();
            return $row["date"];
        }

        return false;
    }

    public static function getCurrentStatusId($transaction_id)
    {
        $db = LegacyObjectsManager::getObject(Database::class);

        $sql = "SELECT status_id FROM helios_transactions_workflow atw WHERE date = ( SELECT MAX(date) FROM helios_transactions_workflow atw2 WHERE atw2.transaction_id = atw.transaction_id) AND transaction_id = ? ORDER BY atw.id DESC LIMIT 1";

        $result = $db->select($sql, [$transaction_id]);

        if (!$result->isError() && $result->num_row() == 1) {
            $row = $result->get_next_row();
            return $row["status_id"];
        }

        return false;
    }

    public static function getCurrentStatus($transaction_id)
    {
        $db = LegacyObjectsManager::getObject(Database::class);

        $sql = "SELECT message FROM helios_transactions_workflow atw WHERE date = ( SELECT MAX(date) FROM helios_transactions_workflow atw2 WHERE atw2.transaction_id = atw.transaction_id) AND transaction_id = ? ORDER BY atw.id DESC LIMIT 1";

        $result = $db->select($sql, [$transaction_id]);

        if (!$result->isError() && $result->num_row() == 1) {
            $row = $result->get_next_row();
            return $row["message"];
        }

        return false;
    }
    public static function getCurrentDate($transaction_id)
    {
        $db = LegacyObjectsManager::getObject(Database::class);
        $sql = "SELECT submission_date FROM helios_transactions WHERE id=" . $transaction_id;

        $result = $db->select($sql);

        if (!$result->isError() && $result->num_row() == 1) {
            $row = $result->get_next_row();
            return $row["submission_date"];
        }

        return false;
    }
}
