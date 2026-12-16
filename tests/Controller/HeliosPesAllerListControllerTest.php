<?php

declare(strict_types=1);

namespace S2low\Tests\Controller;

use IntegrationTests\S2lowIntegrationTestCase;
use S2low\Controller\HeliosPesAllerListController;
use S2low\Enum\UserRole;

class HeliosPesAllerListControllerTest extends S2lowIntegrationTestCase
{
    private const string NOT_ARCHIVIST_ERROR = '{"error":"L\u0027utilisateur n\u0027est pas archiviste"}';

    private HeliosPesAllerListController $heliosPesAllerListController;

    protected function setUp(): void
    {
        parent::setUp();
        $this->heliosPesAllerListController = self::getContainer()->get(HeliosPesAllerListController::class);
        $this->heliosPesAllerListController->setContainer(self::getContainer());
    }

    public function testRefusesUserWhoIsNotArchivist(): void
    {
        $this->setUserWithRole(UserRole::Utilisateur);

        $response = $this->heliosPesAllerListController->list();

        static::assertSame(400, $response->getStatusCode());
        static::assertSame(self::NOT_ARCHIVIST_ERROR, $response->getContent());
    }

    public function testRefusesAuthorityAdministrator(): void
    {
        $this->setUserWithRole(UserRole::AdministrateurCollectivite);

        $response = $this->heliosPesAllerListController->list();

        static::assertSame(400, $response->getStatusCode());
        static::assertSame(self::NOT_ARCHIVIST_ERROR, $response->getContent());
    }

    public function testListsTransactionsOfTheArchivistAuthority(): void
    {
        $this->setUserWithRole(UserRole::Archiviste);

        $response = $this->heliosPesAllerListController->list();

        static::assertSame(200, $response->getStatusCode());
        static::assertSame(
            '{"status_id":"0","authority_id":"1","offset":"0","limit":"100","transactions":[]}',
            $response->getContent()
        );
    }
}
