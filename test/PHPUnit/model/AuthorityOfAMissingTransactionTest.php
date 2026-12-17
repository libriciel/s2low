<?php

declare(strict_types=1);

use S2lowLegacy\Class\actes\ActesArchiveControler;
use S2lowLegacy\Lib\UnrecoverableException;
use S2lowLegacy\Model\AuthoritySQL;
use S2lowLegacy\Model\PastellPropertiesSQL;

final class AuthorityOfAMissingTransactionTest extends S2lowTestCase
{
    private const int UNKNOWN_TRANSACTION_ID = 2147483000;
    private const string NO_PASTELL = "La collectivité n'a pas de Pastell configuré";

    public function testTheAuthorityOfAMissingTransactionIsAbsent(): void
    {
        self::assertFalse(self::getContainer()->get(AuthoritySQL::class)->getInfo(null));
    }

    public function testThePastellPropertiesOfAMissingTransactionAreEmpty(): void
    {
        $properties = $this->ignoringWarnings(
            fn () => self::getContainer()->get(PastellPropertiesSQL::class)->getPastellProperties(null)
        );

        self::assertSame([null, null, null, null], [$properties->url, $properties->login, $properties->password, $properties->id_e]);
    }

    public function testTheAuthorityOfAMissingTransactionHasNoPastell(): void
    {
        $this->expectException(UnrecoverableException::class);
        $this->expectExceptionMessage(self::NO_PASTELL);

        $this->ignoringWarnings(fn () => self::getContainer()->get(AuthoritySQL::class)->verifHasPastell(null));
    }

    public function testSendingAMissingActesTransactionToTheSaeFailsOnTheMissingPastell(): void
    {
        $this->expectException(UnrecoverableException::class);
        $this->expectExceptionMessage(self::NO_PASTELL);

        $this->ignoringWarnings(
            fn () => self::getContainer()->get(ActesArchiveControler::class)->sendArchiveThrow(self::UNKNOWN_TRANSACTION_ID)
        );
    }

    private function ignoringWarnings(callable $read): mixed
    {
        set_error_handler(static fn (int $level): bool => $level === E_WARNING);
        try {
            return $read();
        } finally {
            restore_error_handler();
        }
    }
}
