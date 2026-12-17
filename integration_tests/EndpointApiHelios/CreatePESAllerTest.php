<?php

namespace EndpointApiHelios;

use HeliosUtilitiesTestTrait;
use IntegrationTests\S2lowIntegrationTestCase;
use org\bovigo\vfs\vfsStream;
use S2low\Enum\HeliosStatus;
use S2low\Enum\UserRole;
use S2low\Repository\HeliosTransactionRepository;
use S2low\Services\Helios\HeliosStatusChange;
use S2lowLegacy\Model\HeliosTransactionsSQL;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class CreatePESAllerTest extends S2lowIntegrationTestCase
{
    use HeliosUtilitiesTestTrait;

    private HeliosTransactionsSQL $heliosTransactionsSQL;

    public function setUp(): void
    {
        parent::setUp();
        $this->heliosTransactionsSQL = new HeliosTransactionsSQL(
            $this->getSQLQuery(),
            new HeliosStatusChange($this->getSQLQuery()->getConnection()),
            new HeliosTransactionRepository($this->getSQLQuery()->getConnection())
        );
    }

    public function getHeliosTransactionsSQL(): HeliosTransactionsSQL
    {
        return $this->heliosTransactionsSQL;
    }

    protected function dataProvider(): array
    {
        return [
            [
                [
                    'status' => HeliosStatus::ACQUITTE->value,
                    'with_enveloppe' => true,
                    'resultat' => 'OK',
                    'message' => 'Téléchargement du fichier réussi.',
                ]
            ],
            [
                [
                    'status' => HeliosStatus::ACQUITTE->value,
                    'with_enveloppe' => false,
                    'resultat' => 'KO',
                    'message' => 'Aucune enveloppe trouvée : la taille de l\'enveloppe dépasse probablement la taille maximum',
                ]
            ],
        ];
    }

    /**
     * @dataProvider dataProvider
     */
    public function testCreatePESAller($data): void
    {
        $this->setUserWithRole(UserRole::Utilisateur);
        $this->createTransaction(
            1,
            $data['status'],
        );

        $filePath = __DIR__ . "/../../integration_tests/fixtures/XMLTest.xml";
        $fileName = 'XMLTest.xml';
        $fileContent = file_get_contents($filePath);
        $fileType = 'application/xml';
        $fileError = UPLOAD_ERR_OK;
        $toTestFilePath = sys_get_temp_dir() . '/' . $fileName;

        $toUploadFile = new UploadedFile(
            $filePath,
            "",
            $fileContent,
            UPLOAD_ERR_OK,
            true
        );

        try {
            copy($filePath, $toTestFilePath);
        } catch (\Exception $e) {
            $this->fail("Impossible de copier le fichier de test : $filePath");
        }

        $_FILES['enveloppe'] = '';
        if ($data['with_enveloppe']) {
            $_FILES['enveloppe'] = [
                'name' => $fileName,
                'type' => $fileType,
                'tmp_name' => $toTestFilePath,
                'error' => $fileError,
                'size' => 107
            ];
        }

        $client = $this->client;
        $client->request(
            'GET',
            '/modules/helios/api/helios_importer_fichier.php',
            [],
            [
                'enveloppe' => $toUploadFile,
            ],
        );

        $response = $client->getResponse();
        static::assertMatchesRegularExpression('/<import>(.*?)<\/import>/s', $response->getContent());

        if ($data['resultat'] === 'OK') {
            static::assertMatchesRegularExpression('/<id>(\d+)<\/id>/s', $response->getContent());
            static::assertMatchesRegularExpression(
                '/<resultat>' . $data['resultat'] . '<\/resultat>/s',
                $response->getContent()
            );
        }

        static::assertMatchesRegularExpression(
            '/<message>' . $data['message'] . '<\/message>/s',
            $response->getContent()
        );
    }
}
