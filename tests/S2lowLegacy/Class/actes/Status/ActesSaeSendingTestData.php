<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class\actes\Status;

use Doctrine\DBAL\ParameterType;
use S2low\Services\CloudFileStorageInterface;
use S2lowLegacy\Class\actes\ActeTamponne;
use S2lowLegacy\Class\PastellWrapperFactory;
use S2lowLegacy\Class\TmpFolder;

trait ActesSaeSendingTestData
{
    use ActesStatusTestData;

    private const string SAE_FIXTURES = __DIR__ . '/../../../../../test/PHPUnit/class/actes/fixtures/';
    private const string SAE_ARCHIVE = 'abc-TACT--000000000--20170803-16.tar.gz';
    private const string SAE_STORAGE_SUBDIRECTORY = 'actes-envoi-force-sae-test';
    private const int SAE_POSTE = 1;
    private const int SAE_ACQUITTEMENT_RECU = 4;

    private function replaceSaeBoundariesByDoubles(PastellWrapperFactory $pastellWrapperFactory): void
    {
        $cloudFileStorage = $this->createMock(CloudFileStorageInterface::class);
        $cloudFileStorage->method('fileExistOnCloud')->willReturn(true);
        self::getContainer()->set('app.store.file.acte_enveloppe', $cloudFileStorage);
        self::getContainer()->set(PastellWrapperFactory::class, $pastellWrapperFactory);
        $acteTamponne = $this->createMock(ActeTamponne::class);
        $acteTamponne->method('tamponnerPDF')->willReturn((string)file_get_contents(self::SAE_FIXTURES . 'convention-exemple.pdf'));
        self::getContainer()->set(ActeTamponne::class, $acteTamponne);
        if (!is_dir($this->saeStorageDirectory())) {
            mkdir($this->saeStorageDirectory());
        }
    }

    private function removeSaeStorageDirectory(): void
    {
        (new TmpFolder())->delete($this->saeStorageDirectory());
    }

    private function saeStorageDirectory(): string
    {
        return self::getContainer()->getParameter('app.actes.files_upload_root') . '/' . self::SAE_STORAGE_SUBDIRECTORY;
    }

    private function acknowledgedTransactionNowAt(int $startingStatusId): int
    {
        copy(self::SAE_FIXTURES . self::SAE_ARCHIVE, $this->saeStorageDirectory() . '/' . self::SAE_ARCHIVE);
        $transactionId = $this->insertTransaction($startingStatusId);
        $envelopeId = (int)$this->connection()->fetchOne('SELECT envelope_id FROM actes_transactions WHERE id = ?', [$transactionId]);
        $this->connection()->executeStatement(
            'UPDATE actes_envelopes SET file_path = ? WHERE id = ?',
            [self::SAE_STORAGE_SUBDIRECTORY . '/' . self::SAE_ARCHIVE, $envelopeId]
        );
        $this->connection()->executeStatement(
            <<<SQL
            INSERT INTO actes_included_files(envelope_id, transaction_id, filename, filetype, filesize, posted_filename, code_pj) VALUES
            (?, ?, '034-000000000-20170801-20170803E-AI-1-1_0.xml', 'application/xml', 772, '', ''),
            (?, ?, '034-000000000-20170801-20170803E-AI-1-1_1.pdf', 'application/pdf', 101838, 'acte.pdf', '99_AI')
            SQL,
            [$envelopeId, $transactionId, $envelopeId, $transactionId]
        );
        $this->insertHistory($transactionId, self::SAE_POSTE, '2020-03-10 10:00:00+01', 'Posté');
        $this->connection()->executeStatement(
            "INSERT INTO actes_transactions_workflow(transaction_id, status_id, date, message, flux_retour) VALUES (?, ?, '2020-03-10 10:05:00+01', 'Acquittement', ?)",
            [$transactionId, self::SAE_ACQUITTEMENT_RECU, (string)file_get_contents(self::SAE_FIXTURES . '001-000000000-20170130-TEST42-DE-1-2_0.xml')],
            [ParameterType::INTEGER, ParameterType::INTEGER, ParameterType::LARGE_OBJECT]
        );
        if ($startingStatusId !== self::SAE_ACQUITTEMENT_RECU) {
            $this->insertHistory($transactionId, $startingStatusId, '2020-03-20 10:05:00+01', 'Statut de départ');
        }

        return $transactionId;
    }

    private function saeTransferIdentifierOf(int $transactionId): mixed
    {
        return $this->connection()->fetchOne('SELECT sae_transfer_identifier FROM actes_transactions WHERE id = ?', [$transactionId]);
    }
}
