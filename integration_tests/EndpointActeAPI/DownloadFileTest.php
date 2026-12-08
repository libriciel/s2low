<?php

namespace IntegrationTests\EndpointActeAPI;

use IntegrationTests\S2lowIntegrationTestCase;
use org\bovigo\vfs\vfsStream;
use PHPUnit\ActesUtilitiesTestTrait;
use S2low\Enum\UserRole;
use S2lowLegacy\Class\actes\ActesStatusSQL;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowLegacy\Lib\ObjectInstancier;
use S2lowLegacy\Lib\ObjectInstancierFactory;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

class DownloadFileTest extends S2lowIntegrationTestCase
{
    use ActesUtilitiesTestTrait;

    private ?ActesTransactionsSQL $actesTransactionsSQL;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actesTransactionsSQL = new ActesTransactionsSQL($this->sqlQuery);
        $this->setUserWithRole(UserRole::Utilisateur);
    }

    protected function getActesTransactionsSQL(): ActesTransactionsSQL
    {
        return $this->actesTransactionsSQL;
    }

    protected function getObjectInstancier(): ObjectInstancier
    {
        return ObjectInstancierFactory::getObjetInstancier();
    }

    public function testShouldReturnFile(): void
    {
        $files = $this->getFiles();

        $_GET['file'] = $files[0]['id'];
        $_GET['tampon'] = false;
        $_GET['date_affichage'] = date('Y-m-d');

        $this->client->request(
            'GET',
            '/modules/actes/actes_download_file.php',
            [
                'file' => $_GET['file'],
                'tampon' => $_GET['tampon'],
                'date_affichage' => $_GET['date_affichage'],
            ],
        );

        $response = $this->client->getResponse();
        $content = $response->getContent();

        static::assertStringContainsString("Content-type: application/pdf", $content);
        static::assertStringContainsString("filename=\"PDFTest.pdf\"", $content);
    }

    public function testAttachmentNameStartingWithDashIsNotReadAsTarOption(): void
    {
        $workDir = sys_get_temp_dir() . '/audit073_' . bin2hex(random_bytes(6));
        mkdir($workDir);
        $marker = $workDir . '/marker';
        $memberName = '--to-command=sh';
        file_put_contents($workDir . '/' . $memberName, "%PDF-1.4\ntouch " . escapeshellarg($marker) . "\n");
        $archivePath = $workDir . '/abc-TACT--000000000--20261207-1.tar.gz';
        (new Process(['tar', 'czf', $archivePath, '-C', $workDir, '--', $memberName]))->mustRun();

        try {
            $transactionId = $this->createTransaction(ActesStatusSQL::STATUS_ACQUITTEMENT_RECU, $archivePath);
            $envelopeId = $this->getSQLQuery()->queryOne(
                'SELECT envelope_id FROM actes_transactions WHERE id = ?',
                $transactionId
            );
            $fileId = $this->getSQLQuery()->queryOne(
                'INSERT INTO actes_included_files (envelope_id, transaction_id, filename, filetype, filesize, '
                . 'posted_filename, sha1, code_pj) VALUES (?,?,?,?,?,?,?,?) RETURNING id',
                $envelopeId,
                $transactionId,
                $memberName,
                'application/pdf',
                filesize($workDir . '/' . $memberName),
                'annexe.pdf',
                sha1_file($workDir . '/' . $memberName),
                '99_AI'
            );

            $_GET['file'] = $fileId;
            $this->client->request('GET', '/modules/actes/actes_download_file.php', ['file' => $fileId]);
            $content = $this->client->getResponse()->getContent();

            static::assertFileDoesNotExist($marker, 'The attachment name was read as a tar option');
            static::assertStringContainsString('filename="annexe.pdf"', $content);
        } finally {
            (new Filesystem())->remove($workDir);
        }
    }

    private function getFiles()
    {
        $archiveName = 'abc-TACT--123456789--20250313-0.tar.gz';
        $archivePath = __DIR__ . '/../fixtures/' . $archiveName;

        $vfsUrl = vfsStream::url('test/' . $archiveName);
        copy($archivePath, $vfsUrl);
        $archivePathFromVfs = $vfsUrl;

        $transactionId = $this->createTransaction(ActesStatusSQL::STATUS_ACQUITTEMENT_RECU, $archivePathFromVfs);

        $this->createActeIncludedFiles($transactionId);

        $_GET['transaction'] = $transactionId;

        $this->client->request(
            'GET',
            '/modules/actes/actes_transac_get_files_list.php',
            [
                'transaction' => $transactionId,

            ],
        );

        $response = $this->client->getResponse();
        $content = explode("\n", trim($response->getContent()));

        static::assertNotSame('KO', $content[0]);
        static::assertJson($content[0]);

        return json_decode($response->getContent(), true);
    }
}
