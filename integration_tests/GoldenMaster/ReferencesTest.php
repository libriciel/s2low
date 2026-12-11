<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class ReferencesTest extends TestCase
{
    public function testEveryReferenceBelongsToADeclaredScenario(): void
    {
        $expectedReferences = array_map(
            static fn(Scenario $scenario): string => $scenario->referencePath(),
            (new ScenarioCatalog())->scenarios()
        );

        $orphanReferences = [];
        foreach ((new Finder())->files()->in(ScenarioCatalog::REFERENCES_DIR)->sortByName() as $file) {
            if (!in_array($file->getRelativePathname(), $expectedReferences, true)) {
                $orphanReferences[] = $file->getRelativePathname();
            }
        }

        static::assertSame([], $orphanReferences, 'Références sans scénario déclaré : les supprimer ou rétablir leur scénario.');
    }
}
