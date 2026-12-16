<?php

declare(strict_types=1);

use Monolog\Level;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use S2lowLegacy\Class\helios\HeliosVerificationSAE;
use S2lowLegacy\Class\PastellWrapper;
use S2lowLegacy\Class\PastellWrapperFactory;
use S2lowLegacy\Class\RecoverableException;
use S2lowLegacy\Lib\UnrecoverableException;

final class HeliosVerificationSAETest extends S2lowTestCase
{
    use PastellConfigurationTestTrait;

    private const int TRANSACTION_ID = 4242;
    private const int ENVOYE_AU_SAE = 9;
    private const int ACCEPTE_PAR_LE_SAE = 10;
    private const int REFUSE_PAR_LE_SAE = 11;
    private const int ERREUR_LORS_DE_L_ENVOI_SAE = 20;
    private const string PASTELL_DOCUMENT_ID = 'document-pastell-42';
    private const string ARCHIVE_URL = 'https://sae.invalid/archives/42';
    private const string INITIAL_MESSAGE = 'Envoyé au SAE';

    private PastellWrapper&MockObject $pastell;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePastell();
        self::getContainer()->set(LoggerInterface::class, $this->logger);
        $this->pastell = $this->createMock(PastellWrapper::class);
        $pastellFactory = $this->createMock(PastellWrapperFactory::class);
        $pastellFactory->method('getNewInstance')->willReturn($this->pastell);
        self::getContainer()->set(PastellWrapperFactory::class, $pastellFactory);
        $this->insertTransactionSentToSae(self::ENVOYE_AU_SAE);
    }

    public static function pastellErrorActionProvider(): iterable
    {
        yield 'verif-sae-erreur' => ['verif-sae-erreur'];
        yield 'validation-sae-erreur' => ['validation-sae-erreur'];
        yield 'erreur-envoie-sae' => ['erreur-envoie-sae'];
        yield 'fatal-error' => ['fatal-error'];
    }

    /**
     * @dataProvider pastellErrorActionProvider
     */
    public function testPastellErrorActionSetsStatus20AndDeletesThePastellDocument(string $action): void
    {
        $this->pastellReturnsDocument($action);
        $this->pastell->expects(self::never())->method('getFile');
        $this->pastell->expects(self::once())->method('delete')->with(self::PASTELL_DOCUMENT_ID);

        $result = $this->verification()->verifArchiveThrow(self::TRANSACTION_ID);

        $expectedMessage = 'La transaction ' . self::TRANSACTION_ID . " a été refusé par le SAE : (état $action)";
        self::assertTrue($result);
        self::assertSame(self::ERREUR_LORS_DE_L_ENVOI_SAE, $this->currentStatusColumn());
        self::assertSame(
            [
                ['status_id' => self::ENVOYE_AU_SAE, 'message' => self::INITIAL_MESSAGE],
                ['status_id' => self::ERREUR_LORS_DE_L_ENVOI_SAE, 'message' => $expectedMessage],
            ],
            $this->history()
        );
        self::assertNull($this->archiveUrl());
        self::assertTrue($this->testHandler->hasRecord($expectedMessage, Level::Info));
    }

    public function testArchiveTransferAcceptanceSetsStatus10WithArchiveUrlAndDeletesThePastellDocument(): void
    {
        $this->pastellReturnsDocument('send-archive');
        $this->pastell->method('getFile')->with(self::PASTELL_DOCUMENT_ID, 'reply_sae')->willReturn(
            '<ArchiveTransferAcceptance><ReplyCode>000</ReplyCode><Comment>Transfert accepté</Comment></ArchiveTransferAcceptance>'
        );
        $this->pastell->expects(self::once())->method('delete')->with(self::PASTELL_DOCUMENT_ID);

        $result = $this->verification()->verifArchiveThrow(self::TRANSACTION_ID);

        $expectedMessage = 'La transaction ' . self::TRANSACTION_ID . " a été acceptée par le SAE : \n000 - Transfert accepté";
        self::assertTrue($result);
        self::assertSame(self::ACCEPTE_PAR_LE_SAE, $this->currentStatusColumn());
        self::assertSame(['status_id' => self::ACCEPTE_PAR_LE_SAE, 'message' => $expectedMessage], $this->lastHistoryLine());
        self::assertSame(self::ARCHIVE_URL, $this->archiveUrl());
        self::assertTrue($this->testHandler->hasRecord($expectedMessage, Level::Info));
        self::assertTrue(
            $this->testHandler->hasRecord('Document ' . self::PASTELL_DOCUMENT_ID . ' supprimé sur Pastell', Level::Info)
        );
    }

    public function testArchiveTransferAcceptanceWithoutReplyCodeKeepsTheSeparatorInTheMessage(): void
    {
        $this->pastellReturnsDocument('send-archive');
        $this->pastell->method('getFile')->willReturn(
            '<ArchiveTransferAcceptance><Comment>Transfert accepté</Comment></ArchiveTransferAcceptance>'
        );

        $this->verification()->verifArchiveThrow(self::TRANSACTION_ID);

        self::assertSame(
            [
                'status_id' => self::ACCEPTE_PAR_LE_SAE,
                'message' => 'La transaction ' . self::TRANSACTION_ID . " a été acceptée par le SAE : \n - Transfert accepté",
            ],
            $this->lastHistoryLine()
        );
    }

    public function testArchiveTransferReplyWithCode000SetsStatus10WithArchiveUrl(): void
    {
        $this->pastellReturnsDocument('send-archive');
        $this->pastell->method('getFile')->willReturn(
            '<ArchiveTransferReply><Comment>Votre transfert a été accepté</Comment><ReplyCode>000</ReplyCode></ArchiveTransferReply>'
        );
        $this->pastell->expects(self::once())->method('delete')->with(self::PASTELL_DOCUMENT_ID);

        $this->verification()->verifArchiveThrow(self::TRANSACTION_ID);

        self::assertSame(self::ACCEPTE_PAR_LE_SAE, $this->currentStatusColumn());
        self::assertSame(
            [
                'status_id' => self::ACCEPTE_PAR_LE_SAE,
                'message' => 'La transaction ' . self::TRANSACTION_ID . " a été acceptée par le SAE : \n000 - Votre transfert a été accepté",
            ],
            $this->lastHistoryLine()
        );
        self::assertSame(self::ARCHIVE_URL, $this->archiveUrl());
    }

    public function testArchiveTransferReplyWithAnotherCodeSetsStatus11WithoutArchiveUrl(): void
    {
        $this->pastellReturnsDocument('send-archive');
        $this->pastell->method('getFile')->willReturn(
            '<ArchiveTransferReply><Comment>Bordereau non conforme</Comment><ReplyCode>300</ReplyCode></ArchiveTransferReply>'
        );
        $this->pastell->expects(self::once())->method('delete')->with(self::PASTELL_DOCUMENT_ID);

        $result = $this->verification()->verifArchiveThrow(self::TRANSACTION_ID);

        $expectedMessage = 'La transaction ' . self::TRANSACTION_ID . " a été refusé par le SAE: \n300 - Bordereau non conforme";
        self::assertTrue($result);
        self::assertSame(self::REFUSE_PAR_LE_SAE, $this->currentStatusColumn());
        self::assertSame(['status_id' => self::REFUSE_PAR_LE_SAE, 'message' => $expectedMessage], $this->lastHistoryLine());
        self::assertNull($this->archiveUrl());
        self::assertTrue($this->testHandler->hasRecord($expectedMessage, Level::Info));
    }

    public function testAnotherReplyNodeSetsStatus11(): void
    {
        $this->pastellReturnsDocument('send-archive');
        $this->pastell->method('getFile')->willReturn(
            '<Acknowledgement><Comment>Accusé de réception</Comment><ReplyCode>000</ReplyCode></Acknowledgement>'
        );
        $this->pastell->expects(self::once())->method('delete')->with(self::PASTELL_DOCUMENT_ID);

        $this->verification()->verifArchiveThrow(self::TRANSACTION_ID);

        self::assertSame(self::REFUSE_PAR_LE_SAE, $this->currentStatusColumn());
        self::assertSame(
            [
                'status_id' => self::REFUSE_PAR_LE_SAE,
                'message' => 'La transaction ' . self::TRANSACTION_ID . " a été refusé par le SAE: \n000 - Accusé de réception",
            ],
            $this->lastHistoryLine()
        );
        self::assertNull($this->archiveUrl());
    }

    public function testTheStartingStatusIsNotChecked(): void
    {
        $this->getSQLQuery()->query('UPDATE helios_transactions SET last_status_id = 4 WHERE id = ?', self::TRANSACTION_ID);
        $this->pastellReturnsDocument('send-archive');
        $this->pastell->method('getFile')->willReturn(
            '<ArchiveTransferReply><Comment>ok</Comment><ReplyCode>000</ReplyCode></ArchiveTransferReply>'
        );

        $this->verification()->verifArchiveThrow(self::TRANSACTION_ID);

        self::assertSame(self::ACCEPTE_PAR_LE_SAE, $this->currentStatusColumn());
    }

    public function testPastellDocumentNotFoundThrowsRecoverableExceptionWithoutWriting(): void
    {
        $this->pastell->method('getInfo')->willReturn(false);
        $this->pastell->method('getLastError')->willReturn('Document inconnu');
        $this->pastell->expects(self::never())->method('delete');

        $this->assertThrowsWithoutWriting(RecoverableException::class, 'Document inconnu');
    }

    public function testMissingSaeReplyThrowsRecoverableExceptionWithoutWriting(): void
    {
        $this->pastellReturnsDocument('send-archive');
        $this->pastell->method('getFile')->willThrowException(new Exception('fichier absent'));
        $this->pastell->expects(self::never())->method('delete');

        $this->assertThrowsWithoutWriting(RecoverableException::class, 'Pas encore de réponse (fichier absent)');
    }

    public function testUnreadableSaeReplyThrowsRecoverableExceptionWithoutWriting(): void
    {
        $this->pastellReturnsDocument('send-archive');
        $this->pastell->method('getFile')->willReturn('pas du XML');
        $this->pastell->expects(self::never())->method('delete');

        $this->assertThrowsWithoutWriting(
            RecoverableException::class,
            'Impossible de lire le fichier reply.xml : pas du XML'
        );
    }

    public function testAuthorityWithoutPastellThrowsUnrecoverableExceptionWithoutWriting(): void
    {
        $this->getSQLQuery()->query("UPDATE authorities SET pastell_url = '' WHERE id = 1");
        $this->pastell->expects(self::never())->method('getInfo');

        $this->assertThrowsWithoutWriting(
            UnrecoverableException::class,
            "La collectivité n'a pas de Pastell configuré"
        );
    }

    public function testVerifArchiveReturnsFalseAndLogsTheExceptionMessage(): void
    {
        $this->pastell->method('getInfo')->willReturn(false);
        $this->pastell->method('getLastError')->willReturn('Document inconnu');

        $result = $this->verification()->verifArchive(self::TRANSACTION_ID);

        self::assertFalse($result);
        self::assertTrue(
            $this->testHandler->hasRecord("Problème lors de la vérification de l'archive : Document inconnu", Level::Error)
        );
        self::assertSame(self::ENVOYE_AU_SAE, $this->currentStatusColumn());
        self::assertCount(1, $this->history());
    }

    public function testVerifArchiveReturnsTrueWhenTheStatusIsWritten(): void
    {
        $this->pastellReturnsDocument('fatal-error');

        self::assertTrue($this->verification()->verifArchive(self::TRANSACTION_ID));
    }

    private function assertThrowsWithoutWriting(string $exceptionClass, string $exceptionMessage): void
    {
        try {
            $this->verification()->verifArchiveThrow(self::TRANSACTION_ID);
            self::fail("$exceptionClass attendue");
        } catch (Exception $exception) {
            self::assertSame($exceptionClass, $exception::class);
            self::assertSame($exceptionMessage, $exception->getMessage());
        }
        self::assertSame(self::ENVOYE_AU_SAE, $this->currentStatusColumn());
        self::assertSame(
            [['status_id' => self::ENVOYE_AU_SAE, 'message' => self::INITIAL_MESSAGE]],
            $this->history()
        );
        self::assertNull($this->archiveUrl());
    }

    private function verification(): HeliosVerificationSAE
    {
        return self::getContainer()->get(HeliosVerificationSAE::class);
    }

    private function pastellReturnsDocument(string $lastAction): void
    {
        $this->pastell->method('getInfo')->with(self::PASTELL_DOCUMENT_ID)->willReturn([
            'last_action' => ['action' => $lastAction],
            'data' => ['url_archive' => self::ARCHIVE_URL],
        ]);
    }

    private function insertTransactionSentToSae(int $status): void
    {
        $this->getSQLQuery()->query(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, file_size, siren, sha1, submission_date, last_status_id, sae_transfer_identifier)'
            . " VALUES (?, 13, 1, 'pes.xml', 10, '123456789', 'sha1', '2020-01-01 10:00:00+01', ?, ?)",
            self::TRANSACTION_ID,
            $status,
            self::PASTELL_DOCUMENT_ID
        );
        $this->getSQLQuery()->query(
            "INSERT INTO helios_transactions_workflow(transaction_id, status_id, date, message) VALUES (?, ?, '2020-01-02 10:00:00+01', ?)",
            self::TRANSACTION_ID,
            $status,
            self::INITIAL_MESSAGE
        );
    }

    private function currentStatusColumn(): int
    {
        return $this->getSQLQuery()->queryOne(
            'SELECT last_status_id FROM helios_transactions WHERE id = ?',
            self::TRANSACTION_ID
        );
    }

    private function archiveUrl(): ?string
    {
        return $this->getSQLQuery()->queryOne(
            'SELECT archive_url FROM helios_transactions WHERE id = ?',
            self::TRANSACTION_ID
        );
    }

    private function history(): array
    {
        return $this->getSQLQuery()->query(
            'SELECT status_id, message FROM helios_transactions_workflow WHERE transaction_id = ? ORDER BY id',
            self::TRANSACTION_ID
        );
    }

    private function lastHistoryLine(): array
    {
        $history = $this->history();
        self::assertCount(2, $history);
        return $history[1];
    }
}
