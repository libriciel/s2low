<?php

declare(strict_types=1);

namespace PHPUnit\class\actes;

use Exception;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PharData;
use PHPUnit\Framework\MockObject\MockObject;
use S2low\Tests\S2lowLegacy\Class\actes\Status\ActesStatusTestData;
use S2lowLegacy\Class\actes\ActesEnvelopeSerialSQL;
use S2lowLegacy\Class\actes\ActesEnvelopeSQL;
use S2lowLegacy\Class\actes\ActesEnvoiAR;
use S2lowLegacy\Class\actes\ActesFileSender;
use S2lowLegacy\Class\actes\ActesScriptHelper;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowLegacy\Class\TmpFolder;
use S2lowTestCase;

final class ActesEnvoiARTest extends S2lowTestCase
{
    use ActesStatusTestData;

    private const int TRANSMISSION_D_ACTE = 1;
    private const int DEMANDE_DE_PIECES_COMPLEMENTAIRES = 3;
    private const int LETTRE_D_OBSERVATION = 4;
    private const int ACQUITTEMENT_RECU = 4;
    private const int DOCUMENT_RECU = 7;
    private const int ACQUITTEMENT_ENVOYE = 8;
    private const string FIXTURES = __DIR__ . '/fixtures/envoi-ar/';
    private const string DEMANDE_DE_PIECES_ARCHIVE = 'SLO-EACT--SPREF0341-000000000-20200401-1.tar.gz';
    private const string LETTRE_D_OBSERVATION_ARCHIVE = 'SLO-EACT--SPREF0341-000000000-20200401-2.tar.gz';
    private const string STORAGE_SUBDIRECTORY = 'actes-envoi-ar-test';

    private ActesFileSender&MockObject $actesFileSender;
    private TestHandler $logRecords;
    /** @var list<array{name: string, entries: array<string, string>}> */
    private array $sentArchives = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actesFileSender = $this->createMock(ActesFileSender::class);
        $this->logRecords = new TestHandler();
        $storageDirectory = $this->storageDirectory();
        if (!is_dir($storageDirectory)) {
            mkdir($storageDirectory);
        }
    }

    protected function tearDown(): void
    {
        (new TmpFolder())->delete($this->storageDirectory());
        parent::tearDown();
    }

    private function storageDirectory(): string
    {
        return self::getContainer()->getParameter('app.actes.files_upload_root') . '/' . self::STORAGE_SUBDIRECTORY;
    }

    private function actesEnvoiAR(): ActesEnvoiAR
    {
        $container = self::getContainer();

        return new ActesEnvoiAR(
            $container->get('app.localFileResolver.acte_enveloppe'),
            $container->get('app.store.file.acte_enveloppe'),
            $container->get(ActesTransactionsSQL::class),
            new Logger('actes-envoi-ar', [$this->logRecords]),
            $container->get(ActesEnvelopeSQL::class),
            $container->get(ActesEnvelopeSerialSQL::class),
            $this->actesFileSender,
            $container->get(ActesScriptHelper::class),
            $container->getParameter('app.actes_appli_trigramme'),
            $container->getParameter('app.actes_appli_quadrigramme'),
            $container->getParameter('app.actes_tdt_mail_address'),
        );
    }

    private function receivedTransaction(int $type, string $archive, int $statusId = self::DOCUMENT_RECU): int
    {
        copy(self::FIXTURES . $archive, $this->storageDirectory() . '/' . $archive);
        $envelopeId = (int)$this->connection()->fetchOne(
            <<<SQL
            INSERT INTO actes_envelopes(user_id, siren, department, district, authority_type_code, name, telephone, email, file_path, submission_date)
            VALUES (13, '000000000', '034', '1', 1, 'Agent d''essai', '0102030405', 'agent@collectivite.invalid', ?, '2020-04-01 10:00:00+02')
            RETURNING id
            SQL,
            [self::STORAGE_SUBDIRECTORY . '/' . $archive]
        );

        $transactionId = (int)$this->connection()->fetchOne(
            <<<SQL
            INSERT INTO actes_transactions(envelope_id, last_status_id, user_id, authority_id, type, number, nature_code, decision_date, unique_id, classification)
            VALUES (?, ?, 13, 1, ?, 'ESSAI2020001', 1, '2020-03-09', '034-000000000-20200309-ESSAI2020001-DE', '1.1')
            RETURNING id
            SQL,
            [$envelopeId, $statusId, (string)$type]
        );
        $this->insertHistory($transactionId, $statusId, '2020-04-01 10:05:00+02', 'Reçu de la préfecture');

        return $transactionId;
    }

    private function recordSentArchives(): void
    {
        $this->actesFileSender->method('send')->willReturnCallback(function (string $archivePath): bool {
            $entries = [];
            foreach (new PharData($archivePath) as $entry) {
                $entries[$entry->getFilename()] = (string)file_get_contents($entry->getPathname());
            }
            ksort($entries);
            $this->sentArchives[] = ['name' => basename($archivePath), 'entries' => $entries];

            return true;
        });
    }

    /**
     * @return list<string>
     */
    private function actesLogMessages(): array
    {
        return $this->connection()->fetchFirstColumn("SELECT message FROM logs WHERE module = 'actes' ORDER BY id");
    }

    /**
     * @return array<string, mixed>|false
     */
    private function serialOfAuthority1(): array|false
    {
        return $this->connection()->fetchAssociative('SELECT reset_date, serial FROM actes_envelope_serials WHERE authority_id = 1');
    }

    private function assertAcquittementSent(int $transactionId): void
    {
        self::assertSame(self::ACQUITTEMENT_ENVOYE, $this->currentStatusColumn($transactionId));
        $history = $this->historyOf($transactionId);
        self::assertSame([self::DOCUMENT_RECU, self::ACQUITTEMENT_ENVOYE], array_column($history, 'status_id'));
        self::assertSame('Acquittement envoyé', $history[1]['message']);
        self::assertNull($history[1]['flux_retour']);
    }

    private function assertNothingWritten(int $transactionId): void
    {
        self::assertSame(self::DOCUMENT_RECU, $this->currentStatusColumn($transactionId));
        self::assertSame([self::DOCUMENT_RECU], $this->historyStatusesOf($transactionId));
    }

    public function testSendsTheAcknowledgementOfADemandeDePiecesComplementairesAndWritesStatus8(): void
    {
        $this->recordSentArchives();
        $transactionId = $this->receivedTransaction(self::DEMANDE_DE_PIECES_COMPLEMENTAIRES, self::DEMANDE_DE_PIECES_ARCHIVE);
        $logCountBefore = count($this->actesLogMessages());

        self::assertTrue($this->actesEnvoiAR()->sendAllAR());

        $this->assertAcquittementSent($transactionId);
        self::assertCount(1, $this->sentArchives);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9]+-[A-Za-z0-9]+--000000000--' . date('Ymd') . '-\d+\.tar\.gz$/', $this->sentArchives[0]['name']);
        $arName = '034-000000000-20200309-ESSAI2020001-DE-3-2_0.xml';
        self::assertArrayHasKey($arName, $this->sentArchives[0]['entries']);
        self::assertCount(2, $this->sentArchives[0]['entries']);
        self::assertStringContainsString('<actes:ARDemandePieceComplementaire', $this->sentArchives[0]['entries'][$arName]);
        self::assertStringContainsString('actes:IDActe="034-000000000-20200309-ESSAI2020001-DE"', $this->sentArchives[0]['entries'][$arName]);
        self::assertStringContainsString('actes:DateCourrierPref="2020-04-01"', $this->sentArchives[0]['entries'][$arName]);
        self::assertSame(
            [sprintf(
                "[%s] Transaction 034-000000000-20200309-ESSAI2020001-DE (%d) : passage à l'état acquittement envoyé. Numéro SIREN de la collectivité : 000000000. Type de transaction: 3",
                self::getContainer()->getParameter('app.actes_appli_trigramme'),
                $transactionId
            )],
            array_slice($this->actesLogMessages(), $logCountBefore)
        );
    }

    public function testSendsTheAcknowledgementOfALettreDObservationAndWritesStatus8(): void
    {
        $this->recordSentArchives();
        $transactionId = $this->receivedTransaction(self::LETTRE_D_OBSERVATION, self::LETTRE_D_OBSERVATION_ARCHIVE);

        $this->actesEnvoiAR()->sendAllAR();

        $this->assertAcquittementSent($transactionId);
        self::assertCount(1, $this->sentArchives);
        $arName = '034-000000000-20200309-ESSAI2020001-DE-4-2_0.xml';
        self::assertArrayHasKey($arName, $this->sentArchives[0]['entries']);
        self::assertStringContainsString('<actes:ARLettreObservations', $this->sentArchives[0]['entries'][$arName]);
        self::assertStringContainsString('actes:DateCourrierPref="2020-04-02"', $this->sentArchives[0]['entries'][$arName]);
    }

    public function testLogsAndWritesNothingForAnotherTransactionType(): void
    {
        $this->actesFileSender->expects(self::never())->method('send');
        $transactionId = $this->receivedTransaction(self::TRANSMISSION_D_ACTE, self::DEMANDE_DE_PIECES_ARCHIVE);
        $logCountBefore = count($this->actesLogMessages());

        self::assertTrue($this->actesEnvoiAR()->sendAllAR());

        $this->assertNothingWritten($transactionId);
        self::assertCount($logCountBefore, $this->actesLogMessages());
        self::assertTrue($this->logRecords->hasRecord(
            "Erreur lors de l'envoi de l'AR de la transaction $transactionId : Message de type 1 non géré !",
            Level::Error
        ));
    }

    public function testWritesNothingButConsumesAnEnvelopeSerialWhenTheSendingFails(): void
    {
        $this->actesFileSender->method('send')->willThrowException(new Exception('Envoi refusé par le double'));
        $transactionId = $this->receivedTransaction(self::DEMANDE_DE_PIECES_COMPLEMENTAIRES, self::DEMANDE_DE_PIECES_ARCHIVE);
        $serialBefore = $this->serialOfAuthority1();
        $logCountBefore = count($this->actesLogMessages());

        self::assertTrue($this->actesEnvoiAR()->sendAllAR());

        $this->assertNothingWritten($transactionId);
        self::assertCount($logCountBefore, $this->actesLogMessages());
        self::assertNotSame($serialBefore, $this->serialOfAuthority1());
        self::assertTrue($this->logRecords->hasRecord(
            "Erreur lors de l'envoi de l'AR de la transaction $transactionId : Envoi refusé par le double",
            Level::Error
        ));
    }

    public function testGoesOnWithTheNextTransactionAfterAFailure(): void
    {
        $this->recordSentArchives();
        $failingId = $this->receivedTransaction(self::TRANSMISSION_D_ACTE, self::DEMANDE_DE_PIECES_ARCHIVE);
        $sentId = $this->receivedTransaction(self::LETTRE_D_OBSERVATION, self::LETTRE_D_OBSERVATION_ARCHIVE);

        $this->actesEnvoiAR()->sendAllAR();

        $this->assertNothingWritten($failingId);
        $this->assertAcquittementSent($sentId);
        self::assertCount(1, $this->sentArchives);
    }

    public function testIgnoresTransactionsThatAreNotAtStatus7(): void
    {
        $this->actesFileSender->expects(self::never())->method('send');
        $transactionId = $this->receivedTransaction(
            self::DEMANDE_DE_PIECES_COMPLEMENTAIRES,
            self::DEMANDE_DE_PIECES_ARCHIVE,
            self::ACQUITTEMENT_RECU
        );

        $this->actesEnvoiAR()->sendAllAR();

        self::assertSame(self::ACQUITTEMENT_RECU, $this->currentStatusColumn($transactionId));
        self::assertSame([self::ACQUITTEMENT_RECU], $this->historyStatusesOf($transactionId));
    }

    public function testSendsNothingWhenNoTransactionIsAtStatus7(): void
    {
        $this->actesFileSender->expects(self::never())->method('send');

        self::assertTrue($this->actesEnvoiAR()->sendAllAR());

        self::assertTrue($this->logRecords->hasRecord(
            "Envoie de 0 enveloppes de transaction à l'état DOCUMENT RECU",
            Level::Info
        ));
    }
}
