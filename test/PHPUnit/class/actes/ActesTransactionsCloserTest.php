<?php

declare(strict_types=1);

namespace PHPUnit\class\actes;

use Exception;
use PHPUnit\ActesUtilitiesTestTrait;
use S2low\Enum\ActesStatus;
use S2lowLegacy\Class\actes\ActesTransactionsCloser;
use S2lowLegacy\Class\actes\ActesTransactionsSQL;
use S2lowTestCase;

class ActesTransactionsCloserTest extends S2lowTestCase
{
    use ActesUtilitiesTestTrait;

    /**
     * @throws Exception
     */
    public function testCloseAll()
    {

        $vieilleTransactionId = $this->createTransaction(
            ActesStatus::TRANSMIS->value,
            '',
            '1970-01-01'
        );
        $recenteTransactionId = $this->createTransaction(
            ActesStatus::TRANSMIS->value,
            '',
            date('Y-m-d H:i:s')
        );

        /** @var ActesTransactionsCloser $actesTransactionsCloser */
        $actesTransactionsCloser = $this->getObjectInstancier()->get(ActesTransactionsCloser::class);
        $actesTransactionsCloser->closeAll();

        /** @var ActesTransactionsSQL $actesTransactionsSQL */
        $actesTransactionsSQL = $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
        $status_info = $actesTransactionsSQL->getLastStatusInfo($vieilleTransactionId);
        static::assertSame(ActesStatus::ERREUR->value, $status_info['status_id']);
        static::assertSame('Fermeture automatique de la transaction de plus de 30 jours', $status_info['message']);

        $status_info = $actesTransactionsSQL->getLastStatusInfo($recenteTransactionId);
        static::assertSame(ActesStatus::TRANSMIS->value, $status_info['status_id']);
    }

    protected function getActesTransactionsSQL(): ActesTransactionsSQL
    {
        return $this->getObjectInstancier()->get(ActesTransactionsSQL::class);
    }
}
