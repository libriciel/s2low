<?php

declare(strict_types=1);

namespace S2low\Tests\DTO;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use S2low\DTO\ActesStatusHistoryEntry;

final class ActesStatusHistoryEntryTest extends TestCase
{
    private const string MESSAGE = 'Acquittement reçu';
    private const string FLUX_RETOUR = "<?xml version=\"1.0\"?>\n<actes:ARActe/>\x00\xff";
    private const string DATE = '2017-07-31T00:00:01';

    public function testWrittenNowHasNeitherFluxRetourNorDate(): void
    {
        $entry = ActesStatusHistoryEntry::writtenNow(self::MESSAGE);

        self::assertSame(self::MESSAGE, $entry->message());
        self::assertNull($entry->fluxRetour());
        self::assertNull($entry->date());
    }

    public function testWrittenNowKeepsANullMessage(): void
    {
        $entry = ActesStatusHistoryEntry::writtenNow(null);

        self::assertNull($entry->message());
    }

    public function testWrittenNowDoesNotTruncateTheMessage(): void
    {
        $message = str_repeat('é', 513);

        $entry = ActesStatusHistoryEntry::writtenNow($message);

        self::assertSame($message, $entry->message());
    }

    public function testWithFluxRetourAttachesTheFluxRetourAndKeepsTheRest(): void
    {
        $entry = ActesStatusHistoryEntry::writtenNow(self::MESSAGE)->at(self::DATE);

        $withFluxRetour = $entry->withFluxRetour(self::FLUX_RETOUR);

        self::assertSame(self::FLUX_RETOUR, $withFluxRetour->fluxRetour());
        self::assertSame(self::MESSAGE, $withFluxRetour->message());
        self::assertSame(self::DATE, $withFluxRetour->date());
        self::assertNull($entry->fluxRetour());
    }

    public function testWithFluxRetourRefusesAnEmptyFluxRetour(): void
    {
        $entry = ActesStatusHistoryEntry::writtenNow(self::MESSAGE);

        $this->expectException(InvalidArgumentException::class);

        $entry->withFluxRetour('');
    }

    public function testWithFluxRetourAcceptsAZeroFluxRetour(): void
    {
        $entry = ActesStatusHistoryEntry::writtenNow(self::MESSAGE)->withFluxRetour('0');

        self::assertSame('0', $entry->fluxRetour());
    }

    public function testAtKeepsTheDateAsGivenAndKeepsTheRest(): void
    {
        $entry = ActesStatusHistoryEntry::writtenNow(self::MESSAGE)->withFluxRetour(self::FLUX_RETOUR);

        $dated = $entry->at(self::DATE);

        self::assertSame(self::DATE, $dated->date());
        self::assertSame(self::MESSAGE, $dated->message());
        self::assertSame(self::FLUX_RETOUR, $dated->fluxRetour());
        self::assertNull($entry->date());
    }
}
