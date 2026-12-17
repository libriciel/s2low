<?php

declare(strict_types=1);

namespace IntegrationTests;

use Symfony\Component\HttpFoundation\Response;

final class MailSecuriseRemovedPagesTest extends S2lowIntegrationTestCase
{
    private const string UNKNOWN_PAGE = '/modules/inconnu/page-inconnue.php';

    public static function removedPages(): iterable
    {
        yield ['/modules/mail/index.php'];
        yield ['/modules/mail/index.php?command=annuaire'];
        yield ['/modules/mail/api/delete-mail.php?id=100'];
        yield ['/modules/mail/api/detail-mail.php?id=100'];
        yield ['/modules/mail/api/list-mail.php'];
        yield ['/modules/mail/api/nb-mail.php'];
        yield ['/modules/mail/api/user-mail.php'];
        yield ['/modules/mail/api/version.php'];
        yield ['/modules/mail/export_contacts.php'];
        yield ['/modules/mail/liste-mail.php?term=service'];
        yield ['/modules/mail/template/download.php?root=convocation-100&filename=mail.zip'];
    }

    /**
     * @dataProvider removedPages
     */
    public function testARemovedPageAnswersLikeAnUnknownPageToAUserWhoHadTheMailModule(string $removedPage): void
    {
        $client = $this->getAuthenticatedClient();
        $client->request('GET', self::UNKNOWN_PAGE);
        $unknownPageStatus = $client->getResponse()->getStatusCode();

        $client->request('GET', $removedPage);

        static::assertSame(Response::HTTP_NOT_FOUND, $unknownPageStatus);
        static::assertSame($unknownPageStatus, $client->getResponse()->getStatusCode());
    }
}
