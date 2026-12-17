<?php

declare(strict_types=1);

namespace IntegrationTests;

use S2low\Enum\UserRole;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final class DisabledAccountRefusalTest extends S2lowIntegrationTestCase
{
    private const int USER_WITH_ITS_OWN_CERTIFICATE = 13;
    private const int USER_SHARING_A_CERTIFICATE = 50;
    private const string SHARED_CERTIFICATE = __DIR__ . '/../test/PHPUnit/controller/fixtures/user1.pem';
    private const array SHARED_CERTIFICATE_CREDENTIALS = ['PHP_AUTH_USER' => 'login', 'PHP_AUTH_PW' => 'password'];

    private const string LEGACY_PAGE_RESPONSE_WITHOUT_AUTHENTICATED_USER
        = "réponse 200 de 57 octets : string(43) \"La connexion n&#039;a pas pu être établie\"\n";

    private const array DISABLINGS = [
        'compte' => 'UPDATE users SET status = 0 WHERE id = %d',
        'collectivité' => 'UPDATE authorities SET status = 0 WHERE id = 1',
        'groupe de la collectivité' => 'UPDATE authority_groups SET status = 0 WHERE id = 1',
    ];

    private const array ENTRY_POINTS = [
        'page qui teste authenticate()' => ['/common/release_notes.php', UserRole::Utilisateur],
        'page d\'un contrôleur historique' => ['/common/logs_view.php', UserRole::Utilisateur],
        'page doInit() et initModule()' => ['/modules/actes/index.php', UserRole::Utilisateur],
        'API d\'un contrôleur historique' => ['/modules/actes/api/list_actes.php', UserRole::Utilisateur],
        'API doInit()' => ['/api/info-connexion.php', UserRole::Utilisateur],
        'API d\'un contrôleur Symfony' => ['/modules/helios/api/list_pes_aller.php', UserRole::Archiviste],
    ];

    public static function cases(): iterable
    {
        foreach (self::DISABLINGS as $disabled => $disabling) {
            foreach (self::ENTRY_POINTS as $entryPoint => [$path, $role]) {
                foreach ([false, true] as $sessionAlreadyOpen) {
                    $timing = $sessionAlreadyOpen ? 'session déjà ouverte' : 'première requête';
                    yield "$disabled désactivé, certificat seul, $entryPoint, $timing"
                        => [$disabling, $path, $role, false, $sessionAlreadyOpen];
                    yield "$disabled désactivé, certificat partagé et identifiant, $entryPoint, $timing"
                        => [$disabling, $path, $role, true, $sessionAlreadyOpen];
                }
            }
        }
    }

    /**
     * @dataProvider cases
     */
    public function testADisabledAccountGetsTheAuthenticationFailureOfTheFirewall(
        string $disabling,
        string $path,
        UserRole $role,
        bool $sharedCertificate,
        bool $sessionAlreadyOpen
    ): void {
        $userId = $sharedCertificate ? self::USER_SHARING_A_CERTIFICATE : self::USER_WITH_ITS_OWN_CERTIFICATE;
        $this->setUserWithRole($role, $userId);
        $client = $sharedCertificate
            ? $this->createClientWithCertificat((string) file_get_contents(self::SHARED_CERTIFICATE))
            : $this->client;
        $server = $sharedCertificate ? self::SHARED_CERTIFICATE_CREDENTIALS : [];
        if ($sessionAlreadyOpen) {
            $client->request('GET', $path, [], [], $server);
        }

        $this->getSQLQuery()->query(sprintf($disabling, $userId));
        $client->request('GET', $path, [], [], $server);

        static::assertSame($this->authenticationFailureOfTheFirewall($path, $sharedCertificate), $this->outcomeOf($client));
    }

    public static function disablingsAndModes(): iterable
    {
        foreach (self::DISABLINGS as $disabled => $disabling) {
            yield "$disabled désactivé, certificat seul" => [$disabling, false];
            yield "$disabled désactivé, certificat partagé et identifiant" => [$disabling, true];
        }
    }

    /**
     * @dataProvider disablingsAndModes
     */
    public function testAnOpenSessionDoesNotKeepADisabledAccountConnected(
        string $disabling,
        bool $sharedCertificate
    ): void {
        $userId = $sharedCertificate ? self::USER_SHARING_A_CERTIFICATE : self::USER_WITH_ITS_OWN_CERTIFICATE;
        $this->setUserWithRole(UserRole::Utilisateur, $userId);
        $client = $sharedCertificate
            ? $this->createClientWithCertificat((string) file_get_contents(self::SHARED_CERTIFICATE))
            : $this->client;
        $server = $sharedCertificate ? self::SHARED_CERTIFICATE_CREDENTIALS : [];
        $client->request('GET', '/api/info-connexion.php', [], [], $server);

        $this->getSQLQuery()->query(sprintf($disabling, $userId));
        $client->request('GET', '/api/info-connexion.php', ['nounce' => '1'], [], $server);

        static::assertSame(self::LEGACY_PAGE_RESPONSE_WITHOUT_AUTHENTICATED_USER, $this->outcomeOf($client));
    }

    private function authenticationFailureOfTheFirewall(string $path, bool $sharedCertificate): string
    {
        return match (true) {
            ! $sharedCertificate => 'redirection vers /connexion-status/',
            str_contains($path, '/api') => "réponse KO : La connexion n&#039;a pas pu ?tre ?tablie",
            default => 'redirection vers /login.php?error=bad_credentials',
        };
    }

    private function outcomeOf(KernelBrowser $client): string
    {
        $response = $client->getResponse();
        $location = $response->headers->get('Location');
        if ($location !== null) {
            return 'redirection vers ' . $location;
        }
        $lines = explode("\n", (string) $response->getContent());
        if ($lines[0] === 'KO') {
            return 'réponse KO : ' . mb_convert_encoding($lines[1] ?? '', 'UTF-8', 'ISO-8859-1');
        }

        return sprintf('réponse %d de %d octets : %s', $response->getStatusCode(), strlen((string) $response->getContent()), mb_substr((string) $response->getContent(), 0, 120));
    }
}
