<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use RuntimeException;
use S2lowLegacy\Class\RgsConnexion;
use Symfony\Component\DependencyInjection\ContainerInterface;

// Certificat client que le scénario présente comme le ferait le serveur web (clé « certificat ») : le certificat de
// l'utilisateur 13, émis par l'AC Libriciel Personnel G2, accompagné de cette autorité intermédiaire. Le contrôle RGS
// des pages (RgsConnexion, qui lance openssl verify) le vérifie contre un dossier d'autorités du dépôt plutôt que contre
// /data/certificates/_validca, téléchargé par chaque machine : seul ce dossier distingue les deux cas.
enum ClientCertificate: string
{
    case Rgs = 'rgs';
    case NonRgs = 'non-rgs';

    private const string CHAIN_VARIABLE = 'SSL_CLIENT_CERT_CHAIN_0';
    private const string INTERMEDIATE_AUTHORITY = 'test/PHPUnit/controller/fixtures/AC_LIBRICIEL_PERSONNEL_G2_CHAIN.pem';

    public function present(ContainerInterface $container, string $projectDir): void
    {
        $chain = file_get_contents($projectDir . '/' . self::INTERMEDIATE_AUTHORITY);
        if ($chain === false) {
            throw new RuntimeException('Lecture de ' . self::INTERMEDIATE_AUTHORITY . ' impossible');
        }
        $_SERVER[self::CHAIN_VARIABLE] = $chain;
        $container->set(RgsConnexion::class, new RgsConnexion(
            (string)$container->getParameter('app.openssl_path'),
            $projectDir . '/' . $this->trustedAuthoritiesDirectory(),
        ));
    }

    public static function withdraw(): void
    {
        unset($_SERVER[self::CHAIN_VARIABLE]);
    }

    private function trustedAuthoritiesDirectory(): string
    {
        return match ($this) {
            self::Rgs => 'test/PHPUnit/controller/fixtures/validcaLibriciel',
            self::NonRgs => 'test/PHPUnit/controller/fixtures/validca',
        };
    }
}
