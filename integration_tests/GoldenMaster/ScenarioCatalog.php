<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use InvalidArgumentException;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

final readonly class ScenarioCatalog
{
    public const string SCENARIOS_DIR = __DIR__ . '/scenarios';
    public const string REFERENCES_DIR = __DIR__ . '/references';
    private const string SERVED_PAGES = __DIR__ . '/../../config/legacy/pages.yaml';

    public function __construct(
        private string $scenariosDir = self::SCENARIOS_DIR,
        private string $servedPagesFile = self::SERVED_PAGES,
    ) {
    }

    /**
     * @return list<Scenario>
     */
    public function scenarios(): array
    {
        $servedPages = Yaml::parseFile($this->servedPagesFile);
        $scenarios = [];
        foreach ((new Finder())->files()->in($this->scenariosDir)->name('*.yaml')->sortByName() as $file) {
            foreach ($this->scenariosOfFile($file->getPathname()) as $scenario) {
                if (!in_array($scenario->page, $servedPages, true)) {
                    throw new InvalidArgumentException("{$file->getFilename()} : {$scenario->page} n'est pas une page de pages.yaml");
                }
                if (isset($scenarios[$scenario->name()])) {
                    throw new InvalidArgumentException("Scénario déclaré deux fois : {$scenario->name()}");
                }
                $scenarios[$scenario->name()] = $scenario;
            }
        }

        return array_values($scenarios);
    }

    /**
     * @return array<string, list<ScenarioKind>>
     */
    public function kindsByPage(): array
    {
        $kinds = [];
        foreach ($this->scenarios() as $scenario) {
            $kinds[$scenario->page][] = $scenario->kind;
        }

        return $kinds;
    }

    /**
     * @return list<Scenario>
     */
    private function scenariosOfFile(string $path): array
    {
        $declarations = Yaml::parseFile($path);
        if (!is_array($declarations)) {
            throw new InvalidArgumentException("$path : le fichier associe chaque page à la liste de ses scénarios");
        }
        $scenarios = [];
        foreach ($declarations as $page => $pageScenarios) {
            if (!is_string($page) || !is_array($pageScenarios) || !array_is_list($pageScenarios)) {
                throw new InvalidArgumentException("$path : le fichier associe chaque page à la liste de ses scénarios");
            }
            foreach ($pageScenarios as $declaration) {
                $scenarios[] = Scenario::fromDeclaration($page, $declaration);
            }
        }

        return $scenarios;
    }
}
