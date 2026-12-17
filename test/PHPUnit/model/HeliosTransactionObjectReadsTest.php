<?php

declare(strict_types=1);

final class HeliosTransactionObjectReadsTest extends S2lowTestCase
{
    private const int TRANSACTION_ID = 4900;
    private const int TRANSACTION_WITH_NULL_COLUMNS_ID = 4901;
    private const int UNKNOWN_TRANSACTION_ID = 4999;
    private const string INIT_ERROR = "::init - Résultat incorrect pour l'initialisation de l'entité";
    private const array DATA_OBJECT_FIELDS = [
        'user_id', 'authority_id', 'filename', 'file_size', 'submission_date', 'siren', 'acquit_filename', 'archive_url',
        'last_status_id', 'xml_nomfic', 'xml_cod_col', 'xml_cod_bud', 'xml_id_post', 'sae_transfer_identifier',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->getSQLQuery()->query(
            'INSERT INTO helios_transactions(id, user_id, authority_id, filename, file_size, siren, sha1, submission_date,'
            . ' last_status_id, acquit_filename, archive_url, xml_nomfic, xml_cod_col, xml_cod_bud, xml_id_post,'
            . ' sae_transfer_identifier)'
            . " VALUES (?, 13, 1, 'pes.xml', 10, '123456789', 'sha1', '2020-01-01 09:00:00+01', 4, 'acquit.xml',"
            . " 'https://sae.invalid/1', 'nomfic', '12', '01', 'post', 'sae-id')",
            self::TRANSACTION_ID
        );
        $this->getSQLQuery()->query(
            'INSERT INTO helios_transactions(id, user_id, filename) VALUES (?, 13, ?)',
            self::TRANSACTION_WITH_NULL_COLUMNS_ID,
            'pes.xml'
        );
    }

    public function testInitLoadsEveryDataObjectFieldFromTheRow(): void
    {
        $transaction = new HeliosTransaction();
        $transaction->setId(self::TRANSACTION_ID);

        self::assertTrue($transaction->init());
        self::assertCount(count(self::DATA_OBJECT_FIELDS), $this->rowFields(self::TRANSACTION_ID));
        self::assertSame($this->rowFields(self::TRANSACTION_ID), $this->objectFields($transaction));
    }

    public function testInitLoadsNullColumnsAsNull(): void
    {
        $transaction = new HeliosTransaction();
        $transaction->setId(self::TRANSACTION_WITH_NULL_COLUMNS_ID);

        self::assertTrue($transaction->init());
        self::assertSame($this->rowFields(self::TRANSACTION_WITH_NULL_COLUMNS_ID), $this->objectFields($transaction));
        self::assertNull($transaction->get('last_status_id'));
    }

    public function testInitOfAnUnknownTransactionFailsWithTheLegacyMessage(): void
    {
        $transaction = new HeliosTransaction();
        $transaction->setId(self::UNKNOWN_TRANSACTION_ID);

        self::assertFalse($transaction->init());
        self::assertSame(self::INIT_ERROR, $transaction->getErrorMsg());
    }

    public function testInitWithoutIdFails(): void
    {
        self::assertFalse((new HeliosTransaction())->init());
    }

    public function testGetCurrentStatusOfATransactionWithoutHistoryIsNull(): void
    {
        $transaction = new HeliosTransaction(self::TRANSACTION_ID);

        self::assertNull($transaction->getCurrentStatus());
    }

    private function rowFields(int $id): array
    {
        $row = $this->getSQLQuery()->queryOne('SELECT * FROM helios_transactions WHERE id=?', $id);

        return array_intersect_key($row, array_flip(self::DATA_OBJECT_FIELDS));
    }

    private function objectFields(HeliosTransaction $transaction): array
    {
        $fields = [];
        foreach (array_keys($this->rowFields((int) $transaction->getId())) as $field) {
            $fields[$field] = $transaction->get($field);
        }

        return $fields;
    }
}
