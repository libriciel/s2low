<?php

declare(strict_types=1);

use S2low\Services\Helios\Statuses;
use S2lowLegacy\Class\helios\HeliosStatusSQL;

final class HeliosStatusTableReadsTest extends S2lowTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->getSQLQuery()->query(
            "INSERT INTO helios_status(id, name) VALUES (-1, 'Erreur'), (23, 'Impossible d''envoyer au SAE (documents indisponibles)'), (21, 'A détruire')"
        );
    }

    public function testGetAllStatusReturnsTheTableRowsOrderedById(): void
    {
        $statuses = self::getContainer()->get(HeliosStatusSQL::class)->getAllStatus();

        self::assertSame(
            [
                ['id' => -1, 'name' => 'Erreur'],
                ['id' => 1, 'name' => 'Posté'],
                ['id' => 21, 'name' => 'A détruire'],
                ['id' => 23, 'name' => "Impossible d'envoyer au SAE (documents indisponibles)"],
            ],
            $statuses
        );
    }

    public function testTransactionGetStatusListReturnsTheSameTableIndexedById(): void
    {
        $statuses = HeliosTransaction::getStatusList();
        ksort($statuses);

        self::assertSame(
            [
                -1 => 'Erreur',
                1 => 'Posté',
                21 => 'A détruire',
                23 => "Impossible d'envoyer au SAE (documents indisponibles)",
            ],
            $statuses
        );
    }

    public function testStatusesBuiltFromTheTableNamesAStatusAbsentFromTheEnum(): void
    {
        $statuses = new Statuses(self::getContainer()->get(HeliosStatusSQL::class)->getAllStatus());

        self::assertSame('A détruire', $statuses->getNameById(21));
    }
}
