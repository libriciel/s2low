<?php

declare(strict_types=1);

namespace S2low\Tests\S2lowLegacy\Class;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use S2lowLegacy\Class\FilePartition;

final class FilePartitionTest extends TestCase
{
    private const PARTITION_COUNT = 3;

    public function testSinglePartitionContainsEveryFile(): void
    {
        $partition = new FilePartition(0, 1);

        foreach ($this->filenames() as $filename) {
            self::assertTrue($partition->contains($filename));
        }
    }

    public function testEveryFileBelongsToExactlyOnePartition(): void
    {
        $partitions = array_map(
            fn(int $index): FilePartition => new FilePartition($index, self::PARTITION_COUNT),
            range(0, self::PARTITION_COUNT - 1)
        );

        foreach ($this->filenames() as $filename) {
            $owners = array_filter($partitions, fn(FilePartition $partition): bool => $partition->contains($filename));
            self::assertCount(1, $owners, $filename);
        }
    }

    public function testEveryPartitionReceivesFiles(): void
    {
        for ($index = 0; $index < self::PARTITION_COUNT; $index++) {
            $partition = new FilePartition($index, self::PARTITION_COUNT);

            $ownedFilenames = array_filter($this->filenames(), $partition->contains(...));

            self::assertNotEmpty($ownedFilenames, "Partition $index vide");
        }
    }

    public static function invalidPartitions(): iterable
    {
        yield 'aucune partition' => [0, 0];
        yield 'nombre de partitions négatif' => [0, -1];
        yield 'index négatif' => [-1, 2];
        yield 'index égal au nombre de partitions' => [2, 2];
    }

    /**
     * @dataProvider invalidPartitions
     */
    public function testRefusesInvalidPartition(int $index, int $count): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FilePartition($index, $count);
    }

    private function filenames(): array
    {
        return array_map(
            fn(int $number): string => sprintf('PES2R_RCE_P_250_00_%06d_20261125_20261125_20261126035554.xml', $number),
            range(1, 100)
        );
    }
}
