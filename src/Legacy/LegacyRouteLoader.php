<?php

declare(strict_types=1);

namespace S2low\Legacy;

use InvalidArgumentException;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Yaml\Yaml;

class LegacyRouteLoader extends Loader
{
    private const string PAGE_EXTENSION = '.php';
    private const string DIRECTORY_INDEX = 'index.php';

    private readonly string $legacy_ssl_path;

    public function __construct(
        string $project_dir,
        string $relative_legacy_ssl_path,
        private readonly string $served_pages_file,
        private readonly LegacyClassLoader $classLoader,
        ?string $env = null,
    ) {
        $this->legacy_ssl_path = rtrim($this->trimPathToAccomodateVFS("$project_dir/$relative_legacy_ssl_path"), '/');
        parent::__construct($env);
    }

    private function trimPathToAccomodateVFS(string $path): string
    {
        return preg_replace('#(?<!vfs:)//#', '/', $path);
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $collection = new LegacyRouteCollection();

        foreach ($this->servedPages() as $page) {
            $className = $this->classLoader->getClassName($this->scriptOf($page));
            if ($className !== '') {
                $this->addRouteForLegacyCommand($className, $page, $collection);
            } else {
                $this->addRouteForFile($page, $collection);
            }
        }

        $routes = $collection->getRouteollection();
        $routes->addResource(new FileResource($this->served_pages_file));

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return 'legacyroute' === $type;
    }

    private function servedPages(): array
    {
        $pages = Yaml::parseFile($this->served_pages_file);
        if (!is_array($pages) || !array_is_list($pages)) {
            throw new InvalidArgumentException("$this->served_pages_file doit contenir la liste des pages legacy servies");
        }
        foreach ($pages as $page) {
            $this->assertIsAnExistingPage($page);
        }

        return $pages;
    }

    private function assertIsAnExistingPage(mixed $page): void
    {
        if (!is_string($page) || !str_ends_with($page, self::PAGE_EXTENSION)) {
            throw new InvalidArgumentException(
                "$this->served_pages_file : une page legacy est un chemin en " . self::PAGE_EXTENSION
                . ' relatif à ' . $this->legacy_ssl_path . ', reçu ' . var_export($page, true)
            );
        }
        if (!is_file($this->scriptOf($page))) {
            throw new InvalidArgumentException(
                "$this->served_pages_file : la page legacy $page n'existe pas dans $this->legacy_ssl_path"
            );
        }
    }

    private function scriptOf(string $page): string
    {
        return $this->legacy_ssl_path . '/' . $page;
    }

    private function routeNameOf(string $page): string
    {
        return 'app_legacy_' . str_replace('/', '_', substr($page, 0, -strlen(self::PAGE_EXTENSION)));
    }

    private function addRouteForFile(string $page, LegacyRouteCollection $collection): void
    {
        $routeName = $this->routeNameOf($page);
        $script = $this->scriptOf($page);

        $collection->add($routeName, $page, $page, $script);
        $collection->add($routeName . 'doubleslash', '/{slash}/' . $page, $page, $script, ['slash' => '\/?']);

        if (basename($page) === self::DIRECTORY_INDEX) {
            $collection->add($routeName . 'index', substr($page, 0, -strlen(self::DIRECTORY_INDEX)), $page, $script);
        }
    }

    private function addRouteForLegacyCommand(string $className, string $page, LegacyRouteCollection $collection): void
    {
        $routeName = $this->routeNameOf($page);

        $collection->addRouteWithSymfonyContainer($routeName, $page, $page, $className);
        $collection->addRouteWithSymfonyContainer($routeName . 'doubleslash', '/{slash}/' . $page, $page, $className);
    }
}
