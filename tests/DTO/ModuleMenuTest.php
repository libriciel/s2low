<?php

declare(strict_types=1);

namespace S2low\Tests\DTO;

use PHPUnit\Framework\TestCase;
use S2low\DTO\ModuleMenu;
use S2low\DTO\ModuleMenuEntry;
use S2low\Enum\AdministeredModule;
use S2low\Enum\UserRole;

class ModuleMenuTest extends TestCase
{
    private const array ACTES = ['id' => 1, 'name' => 'actes', 'menu_entry' => 'Transactions Actes'];
    private const array HELIOS = ['id' => 2, 'name' => 'helios', 'menu_entry' => 'Transactions Helios'];
    private const array MAIL = ['id' => 3, 'name' => 'mail', 'menu_entry' => 'Transactions Mail'];
    private const array MAIL_OF_A_NEW_INSTALLATION = ['id' => 4, 'name' => 'mail', 'menu_entry' => 'Transactions Mail'];
    private const array UNKNOWN = ['id' => 99, 'name' => 'inconnu', 'menu_entry' => 'Transactions inconnues'];

    public function testListsAccessibleModulesAsTransactions(): void
    {
        $menu = new ModuleMenu(UserRole::Utilisateur, [self::ACTES, self::HELIOS]);

        self::assertSame(['actes', 'helios'], self::names($menu->transactions));
    }

    public function testNeverListsTheRemovedMailModule(): void
    {
        $menu = new ModuleMenu(UserRole::SuperAdministrateur, [self::HELIOS, self::MAIL, self::MAIL_OF_A_NEW_INSTALLATION]);

        self::assertSame(['helios'], self::names($menu->transactions));
        self::assertSame(['helios'], self::names($menu->statistics));
        self::assertSame([], $menu->exports);
        self::assertSame(['helios'], self::names($menu->administrations));
    }

    public function testLabelsTransactionsWithTheMenuEntryOfTheDatabase(): void
    {
        $menu = new ModuleMenu(UserRole::Utilisateur, [self::HELIOS]);

        self::assertSame(['Transactions Helios'], self::labels($menu->transactions));
    }

    public function testLabelsModulePagesWithTheModuleName(): void
    {
        $menu = new ModuleMenu(UserRole::SuperAdministrateur, [self::ACTES]);

        self::assertSame(['actes'], self::labels($menu->statistics));
        self::assertSame(['actes'], self::labels($menu->exports));
        self::assertSame(['actes'], self::labels($menu->administrations));
    }

    public function testEverySectionHoldsTheSameKindOfEntry(): void
    {
        $menu = new ModuleMenu(UserRole::SuperAdministrateur, [self::ACTES]);

        $sections = [$menu->transactions, $menu->statistics, $menu->exports, $menu->administrations];
        foreach ($sections as $section) {
            self::assertContainsOnlyInstancesOf(ModuleMenuEntry::class, $section);
        }
    }

    public function testUserWithoutModuleGetsAnEmptyMenu(): void
    {
        $menu = new ModuleMenu(UserRole::Utilisateur, []);

        self::assertSame([], $menu->transactions);
        self::assertSame([], $menu->statistics);
        self::assertSame([], $menu->exports);
        self::assertSame([], $menu->administrations);
    }

    public function testOffersStatisticsOnlyForAccessibleModulesThatHaveSome(): void
    {
        $menu = new ModuleMenu(UserRole::Utilisateur, [self::HELIOS, self::MAIL]);

        self::assertSame(['helios'], self::names($menu->statistics));
    }

    public function testUserGetsNeitherExportNorAdministration(): void
    {
        $menu = new ModuleMenu(UserRole::Utilisateur, [self::ACTES, self::HELIOS]);

        self::assertSame([], $menu->exports);
        self::assertSame([], $menu->administrations);
    }

    public function testAuthorityAdminExportsActesWhenItIsAccessible(): void
    {
        $menu = new ModuleMenu(UserRole::AdministrateurCollectivite, [self::ACTES, self::HELIOS]);

        self::assertSame(['actes'], self::names($menu->exports));
    }

    public function testAuthorityAdminWithoutActesHasNoExport(): void
    {
        $menu = new ModuleMenu(UserRole::AdministrateurCollectivite, [self::HELIOS]);

        self::assertSame([], $menu->exports);
    }

    public function testGroupAdminGetsNoAdministrationUtilities(): void
    {
        $menu = new ModuleMenu(UserRole::AdministrateurGroupe, [self::ACTES, self::HELIOS]);

        self::assertSame([], $menu->administrations);
    }

    public function testSuperAdminGetsAdministrationUtilitiesOfModulesThatHaveSome(): void
    {
        $menu = new ModuleMenu(UserRole::SuperAdministrateur, [self::ACTES, self::HELIOS, self::MAIL]);

        self::assertSame(['actes', 'helios'], self::names($menu->administrations));
    }

    public function testUnknownModuleIsOnlyListedAsTransactions(): void
    {
        $menu = new ModuleMenu(UserRole::SuperAdministrateur, [self::UNKNOWN]);

        self::assertSame(['inconnu'], self::names($menu->transactions));
        self::assertSame([], $menu->statistics);
        self::assertSame([], $menu->exports);
        self::assertSame([], $menu->administrations);
    }

    public function testGroupAdminGetsStatisticsAndExportOnlyForModulesItsGroupAdministers(): void
    {
        $menu = new ModuleMenu(UserRole::AdministrateurGroupe, [self::ACTES, self::HELIOS, self::MAIL], [AdministeredModule::HELIOS]);

        self::assertSame(['helios'], self::names($menu->statistics));
        self::assertSame([], $menu->exports);
    }

    public function testGroupAdminWhoseGroupAdministersNothingGetsNeitherStatisticsNorExport(): void
    {
        $menu = new ModuleMenu(UserRole::AdministrateurGroupe, [self::ACTES, self::HELIOS], []);

        self::assertSame([], $menu->statistics);
        self::assertSame([], $menu->exports);
    }

    public function testGroupAdminGetsTheStatisticsOfAModuleItsGroupAdministersEvenIfItsOwnAuthorityLacksIt(): void
    {
        $menu = new ModuleMenu(UserRole::AdministrateurGroupe, [self::HELIOS], [AdministeredModule::ACTES]);

        self::assertSame(['actes'], self::names($menu->statistics));
        self::assertSame(['actes'], self::names($menu->exports));
        self::assertSame(['helios'], self::names($menu->transactions));
    }

    public function testAuthorityAdminMenuIgnoresGroupAdministration(): void
    {
        $menu = new ModuleMenu(UserRole::AdministrateurCollectivite, [self::ACTES, self::HELIOS], [AdministeredModule::HELIOS]);

        self::assertSame(['actes', 'helios'], self::names($menu->statistics));
        self::assertSame(['actes'], self::names($menu->exports));
    }

    private static function names(array $entries): array
    {
        return array_column($entries, 'name');
    }

    private static function labels(array $entries): array
    {
        return array_column($entries, 'label');
    }
}
