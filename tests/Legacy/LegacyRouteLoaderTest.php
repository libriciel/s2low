<?php

declare(strict_types=1);

namespace S2low\Tests\Legacy;

use InvalidArgumentException;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\TestCase;
use S2low\Legacy\LegacyClassLoader;
use S2low\Legacy\LegacyRouteLoader;
use Symfony\Component\Routing\RouteCollection;

final class LegacyRouteLoaderTest extends TestCase
{
    private const string LEGACY_CONTROLLER = 'S2low\Controller\LegacyController::loadLegacyScript';
    private const string PAGE_CONTENT = '<?php echo "page";';

    private string $servedPagesFile;

    protected function setUp(): void
    {
        $servedPagesFile = tempnam(sys_get_temp_dir(), 'served-pages');
        static::assertIsString($servedPagesFile);
        $this->servedPagesFile = $servedPagesFile;
    }

    protected function tearDown(): void
    {
        unlink($this->servedPagesFile);
    }

    public function testServedPageIsReachableWithOneOrTwoLeadingSlashes(): void
    {
        $routes = $this->routesOf(['test.php' => self::PAGE_CONTENT], "- test.php\n");

        static::assertSame(['app_legacy_test', 'app_legacy_testdoubleslash'], array_keys($routes->all()));
        $expectedTarget = [
            '_controller' => self::LEGACY_CONTROLLER,
            'requestPath' => 'test.php',
            'legacyScript' => 'vfs://tmp/testDirectory/test.php',
        ];
        static::assertSame('/test.php', $routes->get('app_legacy_test')->getPath());
        static::assertSame($expectedTarget, $routes->get('app_legacy_test')->getDefaults());
        static::assertSame('/{slash}/test.php', $routes->get('app_legacy_testdoubleslash')->getPath());
        static::assertSame($expectedTarget, $routes->get('app_legacy_testdoubleslash')->getDefaults());
        static::assertSame(['slash' => '\/?'], $routes->get('app_legacy_testdoubleslash')->getRequirements());
    }

    public function testServedPageAcceptsEveryHttpMethod(): void
    {
        $routes = $this->routesOf(['test.php' => self::PAGE_CONTENT], "- test.php\n");

        static::assertSame([], $routes->get('app_legacy_test')->getMethods());
    }

    public function testFileThatIsNotDeclaredHasNoRoute(): void
    {
        $directory = [
            'served.php' => self::PAGE_CONTENT,
            'notServed.php' => self::PAGE_CONTENT,
            'secondDirectory' => ['notServedEither.php' => self::PAGE_CONTENT],
        ];

        $routes = $this->routesOf($directory, "- served.php\n");

        static::assertSame(['app_legacy_served', 'app_legacy_serveddoubleslash'], array_keys($routes->all()));
    }

    public function testIndexPageIsAlsoReachableByItsDirectory(): void
    {
        $directory = ['secondDirectory' => ['thirdDirectory' => ['index.php' => self::PAGE_CONTENT]]];

        $routes = $this->routesOf($directory, "- secondDirectory/thirdDirectory/index.php\n");

        static::assertSame(
            [
                'app_legacy_secondDirectory_thirdDirectory_index',
                'app_legacy_secondDirectory_thirdDirectory_indexdoubleslash',
                'app_legacy_secondDirectory_thirdDirectory_indexindex',
            ],
            array_keys($routes->all())
        );
        $directoryRoute = $routes->get('app_legacy_secondDirectory_thirdDirectory_indexindex');
        static::assertSame('/secondDirectory/thirdDirectory/', $directoryRoute->getPath());
        static::assertSame(
            [
                '_controller' => self::LEGACY_CONTROLLER,
                'requestPath' => 'secondDirectory/thirdDirectory/index.php',
                'legacyScript' => 'vfs://tmp/testDirectory/secondDirectory/thirdDirectory/index.php',
            ],
            $directoryRoute->getDefaults()
        );
    }

    public function testPageDeclaringALegacyCommandIsRoutedToThatCommand(): void
    {
        $directory = ['test.php' => file_get_contents(__DIR__ . '/fixtures/TestClass.php')];

        $routes = $this->routesOf($directory, "- test.php\n");

        $expectedTarget = [
            '_controller' => 'S2low\Tests\Legacy\fixtures\TestClass::generateResponse',
            'requestPath' => 'test.php',
        ];
        static::assertSame($expectedTarget, $routes->get('app_legacy_test')->getDefaults());
        static::assertSame($expectedTarget, $routes->get('app_legacy_testdoubleslash')->getDefaults());
    }

    public function testRefusesDeclaredPageThatDoesNotExist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('missing.php');

        $this->routesOf(['test.php' => self::PAGE_CONTENT], "- test.php\n- missing.php\n");
    }

    public function testRefusesDeclaredFileThatIsNotAPhpPage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('style.css');

        $this->routesOf(['style.css' => 'body {}'], "- style.css\n");
    }

    public function testRefusesDeclarationThatIsNotAList(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->routesOf(['test.php' => self::PAGE_CONTENT], "pages: test.php\n");
    }

    public function testRoutesAreRebuiltWhenTheDeclarationChanges(): void
    {
        $routes = $this->routesOf(['test.php' => self::PAGE_CONTENT], "- test.php\n");

        static::assertSame([realpath($this->servedPagesFile)], array_map(strval(...), $routes->getResources()));
    }

    public function testSupportsLegacyRouteAndNothingElse(): void
    {
        $legacyRouteLoader = new LegacyRouteLoader('', '', $this->servedPagesFile, new LegacyClassLoader());

        static::assertTrue($legacyRouteLoader->supports(null, 'legacyroute'));
        static::assertFalse($legacyRouteLoader->supports(null, 'randomroute'));
    }

    private function routesOf(array $legacyDirectory, string $servedPagesDeclaration): RouteCollection
    {
        $fileSystem = vfsStream::setup('/tmp', 444, ['testDirectory' => $legacyDirectory]);
        static::assertNotFalse(file_put_contents($this->servedPagesFile, $servedPagesDeclaration));

        return (new LegacyRouteLoader(
            $fileSystem->url(),
            '/testDirectory',
            $this->servedPagesFile,
            new LegacyClassLoader()
        ))->load(null);
    }
}
