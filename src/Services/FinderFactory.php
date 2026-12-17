<?php

namespace S2low\Services;

use Symfony\Component\Finder\Finder;

class FinderFactory
{
    public function __construct(
        private readonly string $actes_files_upload_root,
        private readonly string $helios_files_upload_root,
        private readonly string $helios_responses_root,
        private readonly string $pesAcquitFilePattern,
        private readonly string $pesRetourFilePattern,
    ) {
    }

    public function createActeEnveloppeFinder(): Finder
    {
        $finder = new Finder();
        $finder->in($this->actes_files_upload_root)->name('*.tar.gz');
        return $finder;
    }

    public function createPesAllerFinder(): Finder
    {
        $finder = new Finder();
        $finder->in($this->helios_files_upload_root);
        return $finder;
    }

    public function createPesRetourFinder(): Finder
    {
        $finder = new Finder();
        $finder->in($this->helios_responses_root)->name($this->pesRetourFilePattern);
        return $finder;
    }

    public function createPesAcquitFinder(): Finder
    {
        $finder = new Finder();
        $finder->in($this->helios_responses_root)->name($this->pesAcquitFilePattern);
        return $finder;
    }
}
