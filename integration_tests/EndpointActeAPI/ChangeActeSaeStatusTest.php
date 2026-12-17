<?php

namespace IntegrationTests\EndpointActeAPI;

use IntegrationTests\S2lowIntegrationTestCase;
use PHPUnit\ActesUtilitiesTestTrait;
use S2low\Enum\UserRole;
use S2low\Enum\ActesStatus;
use S2low\Repository\ActesTransactionRepository;
use S2low\Services\Actes\ActesStatusChange;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;

class ChangeActeSaeStatusTest extends S2lowIntegrationTestCase
{
    use ActesUtilitiesTestTrait;

    private ?ActesTransactionsSQL $actesTransactionsSQL;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actesTransactionsSQL = new ActesTransactionsSQL(
            $this->sqlQuery,
            new ActesStatusChange($this->sqlQuery->getConnection()),
            new ActesTransactionRepository($this->sqlQuery->getConnection())
        );
    }

    protected function getActesTransactionsSQL(): ActesTransactionsSQL
    {
        return $this->actesTransactionsSQL;
    }

    public function changeStatusProvider(): array
    {
        return [
            [
                UserRole::Archiviste,
                ActesStatus::ACQUITTEMENT_RECU->value,
                ActesStatus::ENVOYE_AU_SAE->value,
                'status',
                'ok',
                200
            ],
            [
                UserRole::Archiviste,
                ActesStatus::ACQUITTEMENT_RECU->value,
                ActesStatus::ERREUR_LORS_DE_L_ARCHIVAGE->value,
                'status',
                'ok',
                200
            ],
            [
                UserRole::Archiviste,
                ActesStatus::VALIDE->value,
                ActesStatus::ENVOYE_AU_SAE->value,
                'status',
                'ok',
                200
            ],
            [
                UserRole::Archiviste,
                ActesStatus::ENVOYE_AU_SAE->value,
                ActesStatus::ENVOYE_AU_SAE->value,
                'error',
                'Transition entre deux status identiques (12) impossible',
                400
            ],
            [
                UserRole::Utilisateur,
                ActesStatus::ACQUITTEMENT_RECU->value,
                ActesStatus::ENVOYE_AU_SAE->value,
                'error',
                'L\'utilisateur n\'est pas archiviste',
                400
            ],
            [
                UserRole::Archiviste,
                ActesStatus::VALIDE->value,
                ActesStatus::ACQUITTEMENT_RECU->value,
                'error',
                'Transition vers le statut 4 impossible',
                400
            ],
        ];
    }

    /**
     * @dataProvider changeStatusProvider
     */
    public function testActeStatusTransition(
        UserRole $userRole,
        int $acteStatusDepart,
        int $acteStatusDestination,
        string $arrayKeyAnswer,
        string $arrayValueAnswer,
        int $codeResponse
    ): void {
        $transactionId = $this->createTransaction($acteStatusDepart);

        $statusId = $acteStatusDestination;

        $_POST['transaction_id'] = $transactionId;
        $_POST['status_id'] = $statusId;

        $this->setUserWithRole($userRole);
        $client = $this->client;
        $client->request('POST', '/modules/actes/api/actes_sae_status.php', [
            'transaction_id' => $transactionId,
            'status_id' => $statusId,
        ]);

        $response = $client->getResponse();

        $content = explode("\n", trim($response->getContent()));

        static::assertJson($content[0]);
        $contentAsArray = json_decode($content[0], true);
        static::assertArrayHasKey($arrayKeyAnswer, $contentAsArray);
        static::assertSame($arrayValueAnswer, $contentAsArray[$arrayKeyAnswer]);
        static::assertResponseStatusCodeSame($codeResponse);
    }
}
