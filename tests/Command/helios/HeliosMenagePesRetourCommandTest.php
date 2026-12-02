<?php

declare(strict_types=1);

namespace S2low\Tests\Command\helios;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use S2low\Command\Helios\Workers\HeliosMenagePesRetourCommand;
use S2lowLegacy\Class\helios\PESRetourCloudStorage;
use S2lowLegacy\Class\WorkerRunnerBuilder;
use Symfony\Component\Console\Tester\CommandTester;

final class HeliosMenagePesRetourCommandTest extends TestCase
{
    public static function invalidOptions(): iterable
    {
        yield 'index non entier' => [
            ['--partition-index' => 'a', '--partition-count' => '2'],
            "L'option --partition-index doit être un entier, « a » reçu",
        ];
        yield 'nombre de partitions non entier' => [
            ['--partition-index' => '0', '--partition-count' => '2.5'],
            "L'option --partition-count doit être un entier, « 2.5 » reçu",
        ];
        yield 'index hors des partitions' => [
            ['--partition-index' => '2', '--partition-count' => '2'],
            "L'index de partition doit être compris entre 0 et 1, 2 reçu",
        ];
        yield 'aucune partition' => [
            ['--partition-count' => '0'],
            'Le nombre de partitions doit être au moins 1, 0 reçu',
        ];
    }

    /**
     * @dataProvider invalidOptions
     */
    public function testRefusesInvalidPartitionOptions(array $options, string $expectedMessage): void
    {
        $commandTester = new CommandTester(new HeliosMenagePesRetourCommand(
            $this->createStub(WorkerRunnerBuilder::class),
            $this->createStub(PESRetourCloudStorage::class)
        ));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);

        $commandTester->execute($options);
    }
}
