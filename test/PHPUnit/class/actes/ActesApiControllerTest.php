<?php

declare(strict_types=1);

namespace PHPUnit\class\actes;

use Exception;
use IntegrationTests\S2lowIntegrationTestCase;
use PHPUnit\ActesUtilitiesTestTrait;
use S2low\Enum\UserRole;
use S2low\Enum\ActesStatus;
use S2lowLegacy\Class\actes\TypeTransaction;
use S2lowLegacy\Controller\ActesAPIController;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowLegacy\Lib\Environnement;
use S2lowLegacy\Lib\ObjectInstancier;
use S2lowLegacy\Lib\SQLQuery;
use S2lowTestCase;

class ActesApiControllerTest extends S2lowIntegrationTestCase
{
    use ActesUtilitiesTestTrait;


    private function getActesAPIController(): ActesAPIController
    {
        return self::getContainer()->get(ActesAPIController::class);
    }

    public function testActesStatus(): void
    {
        $this->setUserWithRole(UserRole::Utilisateur);
        $this->expectOutputRegex('#En attente de transmission#');
        $this->getActesAPIController()->listStatusAction();
    }

    public function testNbActes(): void
    {
        $this->setUserWithRole(UserRole::Utilisateur);
        $this->expectOutputString("{\"status_id\":0,\"authority_id\":1,\"nb_transactions\":0}");
        $this->getActesAPIController()->nbActesAction();
    }

    public function testListActes(): void
    {
        $this->setUserWithRole(UserRole::Utilisateur);
        $this->expectOutputString(
            $this->emptyResponse(0)
        );
        $this->getActesAPIController()->listActesAction();
    }

    /**
     * @throws \Exception
     */
    public function testListActesWithActe(): void
    {
        $transaction_id = $this->createTransaction(ActesStatus::POSTE->value);
        $this->setUserWithRole(UserRole::Utilisateur);
        $this->getEnvironment()->get()->set('status_id', ActesStatus::POSTE->value);

        $this->getActesAPIController()->listActesAction();

        static::assertStringContainsString(
            '{"status_id":"1","authority_id":"1","offset":"0","limit":"100","transactions":[{"id":"' . $transaction_id,
            $this->getActualOutputForAssertion()
        );
    }

    /**
     * @dataProvider maxDatesAndStatusProvider
     * @throws \Exception
     */
    public function testListActesWithActeWithMaxDateMinDateAndStatus(
        ?string $minDate,
        ?string $maxDate,
        int $status,
        string $string
    ): void {
        $id = $this->createTransaction(ActesStatus::POSTE->value);
        $this->updateStatus($id, ActesStatus::TRANSMIS->value, 'message', '2017-08-01');
        $this->setUserWithRole(UserRole::Utilisateur);
        $this->getEnvironment()->get()->set('status_id', $status);
        $this->getEnvironment()->get()->set('min_date', $minDate);
        $this->getEnvironment()->get()->set('max_date', $maxDate);
        $this->getActesAPIController()->listActesAction();

        static::assertStringContainsString(
            $string,
            $this->getActualOutputForAssertion()
        );
    }

    public function maxDatesAndStatusProvider(): iterable
    {
        // La transaction est postée le 2017-07-01 et transmise le 2017-08-01.
        // min_date et max_date encadrent la date de soumission (le passage au statut « posté »),
        // pas la date de passage au statut demandé.

        // si min_date est antérieure à la date de soumission, la transaction apparaitra dans la liste
        yield [
            '2017-06-30',null, ActesStatus::TRANSMIS->value,
            $this->responseWithTransaction(ActesStatus::TRANSMIS->value)];
        // si min_date est null, elle apparaitra dans la liste
        yield [null,null, ActesStatus::TRANSMIS->value,
            $this->responseWithTransaction(ActesStatus::TRANSMIS->value)];
        // si min_date est égale à la date de soumission, elle apparaitra dans la liste
        yield ['2017-07-01',null, ActesStatus::TRANSMIS->value,
            $this->responseWithTransaction(ActesStatus::TRANSMIS->value)];
        // si min_date est postérieure à la date de soumission, on ne verra aucune transaction,
        // même si elle est antérieure à la date de transmission
        yield ['2017-07-02',null, ActesStatus::TRANSMIS->value,
            $this->emptyResponse(ActesStatus::TRANSMIS->value)];
        yield ['2017-08-02',null, ActesStatus::TRANSMIS->value,
            $this->emptyResponse(ActesStatus::TRANSMIS->value)];

        // si max_date est antérieure à la date de soumission, aucune transaction n'apparaitra dans la liste
        yield [null, '2017-06-30', ActesStatus::TRANSMIS->value,
            $this->emptyResponse(ActesStatus::TRANSMIS->value)];
        // si max_date est null, la transaction apparaitra
        yield [null, null, ActesStatus::TRANSMIS->value,
            $this->responseWithTransaction(ActesStatus::TRANSMIS->value)];
        // si max_date est égale à la date de soumission, la transaction apparaitra
        yield [null, '2017-07-01', ActesStatus::TRANSMIS->value,
            $this->responseWithTransaction(ActesStatus::TRANSMIS->value)];
        // si max_date est postérieure à la date de soumission mais antérieure à la date de transmission,
        // la transaction apparaitra tout de même
        yield [null, '2017-07-02', ActesStatus::TRANSMIS->value,
            $this->responseWithTransaction(ActesStatus::TRANSMIS->value)];
        yield [null, '2017-08-02',ActesStatus::TRANSMIS->value,
            $this->responseWithTransaction(ActesStatus::TRANSMIS->value)];

        // la transaction n'est plus au statut « posté », elle n'apparait dans aucune liste de ce statut
        yield [null, '2017-06-30',ActesStatus::POSTE->value,
            $this->emptyResponse(ActesStatus::POSTE->value)];
        yield [null, '2017-07-02', ActesStatus::POSTE->value,
            $this->emptyResponse(ActesStatus::POSTE->value)];
        yield [null, '2017-08-02', ActesStatus::POSTE->value,
            $this->emptyResponse(ActesStatus::POSTE->value)];

        // Si max_date est antérieure à min_date, la liste est vide ...
        yield ['2017-08-02','2017-07-02' , ActesStatus::TRANSMIS->value,
            $this->emptyResponse(ActesStatus::TRANSMIS->value)];
    }

    /**
     * @dataProvider typeProvider
     * @throws \Exception
     */
    public function testListActesWithType(
        int $type,
        int $status,
        string $string
    ): void {
        $id = $this->createTransaction(ActesStatus::POSTE->value);
        $this->updateStatus($id, ActesStatus::TRANSMIS->value, 'message', '2017-08-01');
        $this->setUserWithRole(UserRole::Utilisateur);
        $this->getEnvironment()->get()->set('status_id', $status);
        $this->getEnvironment()->get()->set('type_acte', $type);
        $this->getActesAPIController()->listActesAction();

        static::assertStringContainsString(
            $string,
            $this->getActualOutputForAssertion()
        );
    }

    public function typeProvider(): iterable
    {
        // Une transaction est crée avec le type TransmissionActes
        yield [
            TypeTransaction::TransmissionActe->value, ActesStatus::TRANSMIS->value,
            $this->responseWithTransaction(ActesStatus::TRANSMIS->value)];
        //Il n'y a aucune transaction de type Annulation
        yield [
            TypeTransaction::Annulation->value, ActesStatus::TRANSMIS->value,
            $this->emptyResponse(ActesStatus::TRANSMIS->value)];
    }

    public function testListActesWithWrongType(): void
    {
        $id = $this->createTransaction(ActesStatus::POSTE->value);
        $this->updateStatus($id, ActesStatus::TRANSMIS->value, 'message', '2017-08-01');
        $this->setUserWithRole(UserRole::Utilisateur);
        $this->getEnvironment()->get()->set('status_id', ActesStatus::TRANSMIS->value);
        $this->getEnvironment()->get()->set('type_acte', 99);
        $this->getActesAPIController()->listActesAction();

        static::assertStringContainsString(
            '{"error":"Code 99 invalide, les valeurs possibles sont : ',
            $this->getActualOutputForAssertion()
        );
    }

    public function testActionAfter()
    {
        $this->setUserWithRole(UserRole::Utilisateur);
        $this->expectOutputString('');
        $this->getActesAPIController()->_actionAfter();
    }

    /**
     * @throws Exception
     */
    public function testListDocumentPrefectureAction()
    {
        $this->createRelatedTransaction();
        $this->setUserWithRole(UserRole::Utilisateur);
        $this->expectOutputRegex('#"number":"20170728C"#');
        $this->getActesAPIController()->listDocumentPrefectureAction();
    }


    /**
     * @throws Exception
     */
    public function testActionMarkAsRead(): void
    {
        $transaction_id = $this->createRelatedTransaction();
        $this->setUserWithRole(UserRole::Utilisateur);
        $this->expectOutputRegex('#"number":"20170728C".*\{"result":"ok"\}\[\]#');
        $this->getActesAPIController()->listDocumentPrefectureAction();
        $this->getEnvironment()->get()->set('transaction_id', $transaction_id);
        $this->getActesAPIController()->documentPrefectureMarkAsReadAction();
        $this->getActesAPIController()->listDocumentPrefectureAction();
    }

    /**
     * @throws Exception
     */
    public function testNbCreatedActesByAuthoritiesAndMonth(): void
    {
        $this->setUserWithRole(UserRole::AdministrateurGroupe);
        $this->createTransaction(ActesStatus::POSTE->value);
        $this->getEnvironment()->get()->set('month', '7');
        $this->getEnvironment()->get()->set('year', '2017');


        $this->client->request(
            'GET',
            'modules/actes/api/nb_actes_by_authorities_and_date.php',
        );

        $data = $this->client->getResponse()->getContent();
        static::assertJsonStringEqualsJsonFile(
            __DIR__ . '/fixtures/nbTransactionPerAuthorities.json',
            $data
        );
    }

    /**
     * @throws Exception
     */
    public function testNbCreatedActesByAuthoritiesAndMonthGroupProvided(): void
    {
        $this->setUserWithRole(UserRole::SuperAdministrateur);
        $this->createTransaction(ActesStatus::POSTE->value);

        $this->getEnvironment()->get()->set('month', '7');
        $this->getEnvironment()->get()->set('year', '2017');
        $this->getEnvironment()->get()->set('authority_group_id', '1');

        $this->client->request(
            'GET',
            'modules/actes/api/nb_actes_by_authorities_and_date.php',
        );
        $data = $this->client->getResponse()->getContent();


        static::assertJsonStringEqualsJsonFile(
            __DIR__ . '/fixtures/nbTransactionPerAuthorities.json',
            $data
        );
    }

    /**
     * @throws Exception
     */
    public function testNbCreatedActesByAuthoritiesAndMonthNoGroupProvided(): void
    {
        $this->createTransaction(ActesStatus::POSTE->value);
        $this->setUserWithRole(UserRole::AdministrateurGroupe);
        // Le groupe interrogé est celui de l'appelant : c'est le sien qu'il faut retirer.
        $sql = 'UPDATE users SET authority_group_id=NULL';
        self::getContainer()->get(SQLQuery::class)->query($sql);

        $this->getEnvironment()->get()->set('month', '7');
        $this->getEnvironment()->get()->set('year', '2017');

        $this->client->request(
            'GET',
            'modules/actes/api/nb_actes_by_authorities_and_date.php',
        );
        $data = $this->client->getResponse()->getContent();

        static::assertJsonStringEqualsJsonFile(
            __DIR__ . '/fixtures/nbTransactionPerAuthoritiesFailed.json',
            $data
        );
    }
    private function getEnvironment(): Environnement
    {
        return self::getContainer()->get(Environnement::class);
    }

    private function emptyResponse(int $status): string
    {
        return '{"status_id":"' . $status . '","authority_id":"1","offset":"0","limit":"100","transactions":[]}';
    }

    private function responseWithTransaction(int $status): string
    {
        return '{"status_id":"' . $status . '","authority_id":"1","offset":"0","limit":"100","transactions":[{';
    }

    public function getActesTransactionsSQL(): ActesTransactionsSQL
    {
        return self::getContainer()->get(ActesTransactionsSQL::class);
    }
}
