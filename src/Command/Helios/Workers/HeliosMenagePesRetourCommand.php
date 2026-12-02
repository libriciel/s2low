<?php

declare(strict_types=1);

namespace S2low\Command\Helios\Workers;

use InvalidArgumentException;
use S2lowLegacy\Class\FilePartition;
use S2lowLegacy\Class\helios\HeliosMenagePesRetourWorker;
use S2lowLegacy\Class\helios\PESRetourCloudStorage;
use S2lowLegacy\Class\JobFetcherFromDB;
use S2lowLegacy\Class\WorkerRunnerBuilder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'worker:helios-menage-pes-retour',
    description: 'Supprime du disque les PES Retour déjà stockés dans le cloud',
)]
final class HeliosMenagePesRetourCommand extends Command
{
    public function __construct(
        private readonly WorkerRunnerBuilder $workerRunnerBuilder,
        private readonly PESRetourCloudStorage $pesRetourCloudStorage
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'partition-index',
                null,
                InputOption::VALUE_REQUIRED,
                'Part des fichiers traitée par ce processus, de 0 à partition-count - 1',
                '0'
            )
            ->addOption(
                'partition-count',
                null,
                InputOption::VALUE_REQUIRED,
                'Nombre de processus qui se partagent les fichiers',
                '1'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $partition = new FilePartition(
            $this->readIntegerOption($input, 'partition-index'),
            $this->readIntegerOption($input, 'partition-count')
        );
        $worker = new HeliosMenagePesRetourWorker($this->pesRetourCloudStorage, $partition);

        $this->workerRunnerBuilder->script($worker, JobFetcherFromDB::class)->work();

        return Command::SUCCESS;
    }

    private function readIntegerOption(InputInterface $input, string $name): int
    {
        $value = $input->getOption($name);
        $integer = filter_var($value, FILTER_VALIDATE_INT);
        if ($integer === false) {
            throw new InvalidArgumentException("L'option --$name doit être un entier, « $value » reçu");
        }
        return $integer;
    }
}
