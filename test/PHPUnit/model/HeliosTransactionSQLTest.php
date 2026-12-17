<?php

declare(strict_types=1);

use S2low\Enum\HeliosStatus;
use S2low\Repository\HeliosTransactionRepository;
use S2low\Services\Helios\HeliosStatusChange;
use S2lowLegacy\Model\HeliosTransactionsSQL;

class HeliosTransactionSQLTest extends S2lowTestCase
{
    use HeliosUtilitiesTestTrait;
    use PastellConfigurationTestTrait;

    private const FILENAME = "pes_aller.xml";

    /**
     * @var HeliosTransactionsSQL
     */
    private $heliosTransactionSQL;

    private $transaction_id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->heliosTransactionSQL = new HeliosTransactionsSQL(
            $this->getSQLQuery(),
            new HeliosStatusChange($this->getSQLQuery()->getConnection()),
            new HeliosTransactionRepository($this->getSQLQuery()->getConnection())
        );
        $this->transaction_id = $this->heliosTransactionSQL->create(self::FILENAME, "aaa", 13, 1, 42, 123456789);
        $this->heliosTransactionSQL->updateStatus($this->transaction_id, HeliosStatus::POSTE->value, "test");
    }

    public function getHeliosTransactionsSQL(): HeliosTransactionsSQL
    {
        return $this->heliosTransactionSQL;
    }

    public function testGetInfo()
    {
        $info = $this->heliosTransactionSQL->getInfo($this->transaction_id);
        $this->assertEquals(self::FILENAME, $info['filename']);
    }

    public function testUpdateStatus()
    {
        $this->heliosTransactionSQL->updateStatus($this->transaction_id, HeliosStatus::ANNULE->value, "Test");
        $info = $this->heliosTransactionSQL->getInfo($this->transaction_id);
        $this->assertEquals(HeliosStatus::ANNULE->value, $info['last_status_id']);
    }

    public function testGetLastestStatusId()
    {
        $status_id = $this->heliosTransactionSQL->getLatestStatusId($this->transaction_id);
        $this->assertEquals(HeliosStatus::POSTE->value, $status_id);
    }

    public function testSAETransferIdentifier()
    {
        $this->heliosTransactionSQL->setSAETransferIdentifier($this->transaction_id, "azerty");
        $info = $this->heliosTransactionSQL->getInfo($this->transaction_id);
        $this->assertEquals("azerty", $info['sae_transfer_identifier']);
    }

    public function testGetArchiveFormStatusWithSAE()
    {
        $date = "2017-01-01";
        $this->assertEmpty($this->heliosTransactionSQL->getArchiveFromStatusWithSAE(HeliosStatus::EN_TRAITEMENT->value, $date));
    }

    public function testSetArchiveURL()
    {
        $this->heliosTransactionSQL->setArchiveURL($this->transaction_id, "http://www.google.fr");
        $info = $this->heliosTransactionSQL->getInfo($this->transaction_id);
        $this->assertEquals("http://www.google.fr", $info['archive_url']);
    }

    public function testGetTransationToDelete()
    {
        $this->heliosTransactionSQL->updateStatus($this->transaction_id, HeliosStatus::ACCEPTE_PAR_SAE->value, "test");
        $transaction_list = $this->heliosTransactionSQL->getTransactionToDelete();
        $this->assertEquals($this->transaction_id, $transaction_list[0]['id']);
    }

    public function testGetTransationsADetruireAjd()   // Les transactions crées aujourd'hui ne peuvent pas être détruites ajd
    {
        $this->heliosTransactionSQL->updateStatus($this->transaction_id, HeliosStatus::INFORMATION_DISPONIBLE->value, "test");
        $transaction_list = $this->heliosTransactionSQL->getTransactionsADetruire(
            (new DateTime())->format("Y-m-d")
        );
        $this->assertEmpty($transaction_list);
    }

    public function testGetTransationsADetruireDemain() // Les transactions créés aujourd'hui seront à détruire demain
    {
        $this->heliosTransactionSQL->updateStatus($this->transaction_id, HeliosStatus::INFORMATION_DISPONIBLE->value, "test");
        $transaction_list = $this->heliosTransactionSQL->getTransactionsADetruire(
            (new DateTime())->modify("+1 day")->format("Y-m-d")
        );
        $this->assertEquals($this->transaction_id, $transaction_list[0]);
    }

    public function testGetTransationsMauvaisEtat() //Les transactions dans un état autre que Erreur ou Info Disponible ne
    {
                                               // doivent pas être détruites
        $this->assertEmpty($this->heliosTransactionSQL->getTransactionsADetruire(
            (new DateTime())->modify("+1 day")->format("Y-m-d")
        ));
    }

    public function testUpdateLastStatusId()
    {
        $this->expectOutputString("{$this->transaction_id} : " . HeliosStatus::POSTE->value . "\n");
        $sql = "UPDATE helios_transactions SET last_status_id=NULL";
        $this->getSQLQuery()->query($sql);
        $this->heliosTransactionSQL->updateLastStatusId();
        $status_id = $this->heliosTransactionSQL->getLatestStatusId($this->transaction_id);
        $this->assertEquals(HeliosStatus::POSTE->value, $status_id);
    }

    public function testSetLastStatusId()
    {
        $this->heliosTransactionSQL->setLastStatusId($this->transaction_id);
        $status_id = $this->heliosTransactionSQL->getLatestStatusId($this->transaction_id);
        $this->assertEquals(HeliosStatus::POSTE->value, $status_id);
    }

    public function testGetIdByStatus()
    {
        $id_list = $this->heliosTransactionSQL->getIdsByStatus(HeliosStatus::POSTE->value);
        $this->assertEquals($this->transaction_id, $id_list[0]);
    }

    public function testGetIdByStatusByAuthorityID()
    {
        $id_list = $this->heliosTransactionSQL->getIdsByStatus(HeliosStatus::POSTE->value, 1);
        $this->assertEquals($this->transaction_id, $id_list[0]);
    }

    public function testGetIdByStatusByAuthorityIDNotExisting()
    {
        $id_list = $this->heliosTransactionSQL->getIdsByStatus(HeliosStatus::POSTE->value, 2);
        $this->assertEmpty($id_list);
    }

    public function testGetIdByNomFic()
    {

        $info  = array(
            'nom_fic' => "pescg291201703030412001",
            'cod_col' => 400,
            'cod_bud' => 01,
            'id_post' => "086016",
        );

        $this->heliosTransactionSQL->setInfoFromPESAller($this->transaction_id, $info);

        $id_list = $this->heliosTransactionSQL->getIdByNomFicAndCodCol("pescg291201703030412001", 400);
        $this->assertEquals(array($this->transaction_id), $id_list);
    }

    public function testNomFicExists()
    {
        $this->heliosTransactionSQL->setInfoFromPESAller(
            $this->transaction_id,
            array(
                'nom_fic' => 'toto',
                'cod_bud' => 42,
                'cod_col' => 123,
                'id_post' => 777
            )
        );
        $this->assertEquals(1, $this->heliosTransactionSQL->nomFicExists("toto", 123));
    }

    public function testSetCompleteName()
    {
        $this->heliosTransactionSQL->setCompleteName($this->transaction_id, "toto");
        $info = $this->heliosTransactionSQL->getInfo($this->transaction_id);
        $this->assertEquals("toto", $info['complete_name']);
    }

    public function testMustSendWarning()
    {
        $this->assertFalse($this->heliosTransactionSQL->mustSendWarning($this->transaction_id));
    }

    public function testSetSendWarning()
    {
        $this->heliosTransactionSQL->setSendWarning($this->transaction_id);
        $this->assertFalse($this->heliosTransactionSQL->mustSendWarning($this->transaction_id));
    }

    public function testDelete()
    {
        $this->heliosTransactionSQL->delete($this->transaction_id);
        $this->assertEmpty($this->heliosTransactionSQL->getInfo($this->transaction_id));
    }

    public function testSetAquitFilename()
    {
        $this->heliosTransactionSQL->setAcquitFilename($this->transaction_id, self::FILENAME);
        $info = $this->heliosTransactionSQL->getInfo($this->transaction_id);
        $this->assertEquals(self::FILENAME, $info['acquit_filename']);
    }

    public function testGetAll()
    {
        $info = $this->heliosTransactionSQL->getAll();
        $this->assertEquals($this->transaction_id, $info[0]['id']);
    }

    public function testGetWorkflow()
    {
        $info = $this->heliosTransactionSQL->getWorkflow($this->transaction_id);
        $this->assertEquals(HeliosStatus::POSTE->value, $info[0]['status_id']);
    }

    public function testIsDuplicate()
    {
        $this->assertTrue((bool)$this->heliosTransactionSQL->isDuplicate("aaa"));
    }

    public function testgetAllTransactionToSendInCloud()
    {
        $info = $this->heliosTransactionSQL->getAllTransactionToSendInCloud();
        $this->assertEquals($this->transaction_id, $info[0]['id']);
    }


    public function testgetAllTransactionToSendInCloudNotAvailable()
    {
        $this->heliosTransactionSQL->setTransactionNotAvailable($this->transaction_id);
        $info = $this->heliosTransactionSQL->getAllTransactionToSendInCloud();
        $this->assertEmpty($info);
        $info = $this->heliosTransactionSQL->getAllTransactionIdToSendInCloud();
        $this->assertEmpty($info);
    }

    public function testGetTransactionToArchive()
    {
        $this->configurePastell();
        $transaction_id = $this->createTransaction();
        $this->heliosTransactionSQL->updateStatus(
            $transaction_id,
            HeliosStatus::INFORMATION_DISPONIBLE->value,
            "test"
        );
        $this->assertEquals(
            [$transaction_id],
            $this->heliosTransactionSQL->getTransactionToPrepareToSAE(-1)
        );
    }

    public function testGetTransactionToArchiveDoubleInformationDisponible()
    {
        $this->configurePastell();
        $transaction_id = $this->createTransaction();
        $this->heliosTransactionSQL->updateStatus(
            $transaction_id,
            HeliosStatus::INFORMATION_DISPONIBLE->value,
            "test"
        );
        $this->heliosTransactionSQL->updateStatus(
            $transaction_id,
            HeliosStatus::INFORMATION_DISPONIBLE->value,
            "test doublon information disponible"
        );
        $this->assertEquals(
            [$transaction_id],
            $this->heliosTransactionSQL->getTransactionToPrepareToSAE(-1)
        );
    }

    public function testGetTransactionToSendToArchive()
    {
        $this->configurePastell();
        $transaction_id = $this->createTransaction();
        $this->heliosTransactionSQL->updateStatus(
            $transaction_id,
            HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
            "test"
        );
        $this->assertEquals(
            [$transaction_id],
            $this->heliosTransactionSQL->getTransactionsToSendToSAE(100)
        );
    }

    public function testGetTransactionToSendToArchiveWithLimit()
    {
        $this->configurePastell();
        $transaction_id1 = $this->createTransaction();
        $this->heliosTransactionSQL->updateStatus(
            $transaction_id1,
            HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
            "test"
        );
        $transaction_id2 = $this->createTransaction();
        $this->heliosTransactionSQL->updateStatus(
            $transaction_id2,
            HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
            "test"
        );
        $this->assertEquals(
            [$transaction_id1],
            $this->heliosTransactionSQL->getTransactionsToSendToSAE(1)
        );
        $this->assertEquals(
            [$transaction_id1,$transaction_id2],
            $this->heliosTransactionSQL->getTransactionsToSendToSAE()
        );
    }

    public function testGetTransactionToSendToArchiveWithAlreadyEnoughWaiting()
    {
        $this->configurePastell();
        $transaction_id1 = $this->createTransaction();
        $this->heliosTransactionSQL->updateStatus(
            $transaction_id1,
            HeliosStatus::ENVOYE_AU_SAE->value,
            "test"
        );
        $transaction_id2 = $this->createTransaction();
        $this->heliosTransactionSQL->updateStatus(
            $transaction_id2,
            HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
            "test"
        );
        $this->assertEquals(
            [],
            $this->heliosTransactionSQL->getTransactionsToSendToSAE(1)
        );
        $this->assertEquals(
            [$transaction_id2],
            $this->heliosTransactionSQL->getTransactionsToSendToSAE()
        );
    }

    public function testGetTransactionToSendToArchiveWithTwoAuthorities()
    {
        $this->configurePastell();
        $this->configurePastell(2);

        $transaction_id1_1 = $this->createTransaction();
        $this->heliosTransactionSQL->updateStatus(
            $transaction_id1_1,
            HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
            "test"
        );
        $transaction_id1_2 = $this->createTransaction();
        $this->heliosTransactionSQL->updateStatus(
            $transaction_id1_2,
            HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
            "test"
        );
        $transaction_id2_1 = $this->createTransaction(2);
        $this->heliosTransactionSQL->updateStatus(
            $transaction_id2_1,
            HeliosStatus::ENVOYE_AU_SAE->value,
            "test"
        );
        $transaction_id2_2 = $this->createTransaction(2);
        $this->heliosTransactionSQL->updateStatus(
            $transaction_id2_2,
            HeliosStatus::EN_ATTENTE_TRANSMISSION_SAE->value,
            "test"
        );
        $this->assertEquals(
            [$transaction_id1_1],
            $this->heliosTransactionSQL->getTransactionsToSendToSAE(1)
        );
        $this->assertEquals(
            [$transaction_id1_1,$transaction_id1_2,$transaction_id2_2],
            $this->heliosTransactionSQL->getTransactionsToSendToSAE()
        );
    }

    public function testSetPesAcquitAvailable()
    {
        $transaction_id = $this->createTransaction();
        $heliosTransactionsSQL = $this->getObjectInstancier()->get(HeliosTransactionsSQL::class);
        $heliosTransactionsSQL->setPesAcquitAvailable($transaction_id, true);
        $this->assertTrue($heliosTransactionsSQL->isPesAcquitAvailable($transaction_id));
    }

    public function testgetNonAcquitteWithGateway()
    {
        $this->heliosTransactionSQL->updateStatus($this->transaction_id, 3, "test");
        $this->assertEquals(
            $this->heliosTransactionSQL->getNonAcquitteWithPasstransStatus(
                false,
                "2030-12-12"
            )[0]['id'],
            $this->transaction_id
        );
    }

    public function testgetNonAcquitteWithPasstrans()
    {
        $this->assertEquals(
            $this->heliosTransactionSQL->getNonAcquitteWithPasstransStatus(
                true,
                date("Y-m-d", strtotime('tomorrow'))
            ),
            []
        );
    }

    public function testgetListByStatusAndAuthority(): void
    {
        static::assertSame(
            $this->heliosTransactionSQL->getListByStatusAndAuthority(
                HeliosStatus::POSTE->value,
                1,
                0,
                100
            ),
            [['id' => $this->transaction_id]]
        );
    }
}
