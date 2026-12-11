<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster\Doubles;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use S2lowLegacy\Class\BeanstalkdWrapper;
use S2lowLegacy\Class\CurlWrapperFactory;
use S2lowLegacy\Class\PDFStampData;
use S2lowLegacy\Class\PDFStampWrapper;
use S2lowLegacy\Class\PdfStampMessages;
use Symfony\Component\DependencyInjection\Container;

final class ExternalServicesTest extends TestCase
{
    private const string SCENARIO = 'page.php#scenario';
    private const string PASTELL = 'https://pastell.example.invalid/';
    private const string PDF_STAMP = 'https://pdf-stamp.example.invalid';

    public function testServesEachDeclaredResponseOnceThenRepeatsTheLastServed(): void
    {
        [$container, $calls] = $this->install(['http' => [
            ['url' => 'list-entite.php', 'réponse' => 'premier'],
            ['url' => 'list-entite.php', 'réponse' => 'second'],
        ]]);
        $factory = $container->get(CurlWrapperFactory::class);

        $bodies = array_map(
            static fn(): string|false => $factory->getNewInstance()->get(self::PASTELL . 'list-entite.php'),
            range(1, 3)
        );

        self::assertSame(['premier', 'second', 'second'], $bodies);
        self::assertSame(array_fill(0, 3, 'HTTP GET ' . self::PASTELL . 'list-entite.php'), $calls->all());
    }

    public function testAnErrorCodeFailsTheRequestAsCurlWrapperDoes(): void
    {
        [$container] = $this->install(['http' => [['url' => 'version', 'réponse' => '', 'code' => 503]]]);
        $curlWrapper = $container->get(CurlWrapperFactory::class)->getNewInstance();

        $body = $curlWrapper->get(self::PASTELL . 'version');

        self::assertFalse($body);
        self::assertSame('Erreur HTTP : Code 503', $curlWrapper->getLastError());
    }

    public function testARequestWithoutDeclaredResponseIsRecordedAsAConnectionError(): void
    {
        [$container, $calls] = $this->install(['http' => []]);
        $curlWrapper = $container->get(CurlWrapperFactory::class)->getNewInstance();
        $curlWrapper->addPostData('id_e', '12');

        $body = $curlWrapper->get(self::PASTELL . 'document.php');

        self::assertFalse($body);
        self::assertSame([
            'HTTP POST ' . self::PASTELL . 'document.php champs {"id_e":"12"}',
            '  (aucune réponse simulée : la page voit une erreur de connexion)',
        ], $calls->all());
    }

    public function testNeverRecordsTheCredentialsSentToTheService(): void
    {
        [$container, $calls] = $this->install(['http' => [['url' => 'version', 'réponse' => '{}']]]);
        $curlWrapper = $container->get(CurlWrapperFactory::class)->getNewInstance();
        $curlWrapper->httpAuthentication('login-fictif', 'mot-de-passe-fictif');

        $curlWrapper->get(self::PASTELL . 'version');

        self::assertStringNotContainsString('mot-de-passe-fictif', implode("\n", $calls->all()));
    }

    public function testThePdfStampGoesThroughTheSimulatedService(): void
    {
        [$container, $calls] = $this->install(['http' => [['url' => 'pdf-stamp', 'réponse' => 'pdf tamponné']]]);

        $stampedPdf = $container->get(PDFStampWrapper::class)->stamp(__FILE__, new PDFStampData());

        self::assertSame('pdf tamponné', $stampedPdf);
        self::assertStringStartsWith('HTTP POST ' . self::PDF_STAMP . '/pdf-stamp/v3/stamp/add', $calls->all()[0]);
    }

    public function testRecordsQueuedJobsAndAnswersAsDeclared(): void
    {
        [$container, $calls] = $this->install(['beanstalkd' => 'refuse']);

        $accepted = $container->get(BeanstalkdWrapper::class)->put('actes-envoi-fichier', 100, 0, 300);

        self::assertFalse($accepted);
        self::assertSame(['beanstalkd file actes-envoi-fichier données [100] délai 0 ttr 300 (refusé par le double)'], $calls->all());
    }

    public function testRefusesAnUnknownKey(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ExternalServices::fromDeclaration(self::SCENARIO, ['smtp' => []]);
    }

    public function testRefusesAnUnknownBeanstalkdAnswer(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ExternalServices::fromDeclaration(self::SCENARIO, ['beanstalkd' => 'oui']);
    }

    /**
     * @param array<string, mixed> $declaration
     * @return array{Container, ExternalCalls}
     */
    private function install(array $declaration): array
    {
        $container = new Container();
        $container->set(PDFStampWrapper::class, new PDFStampWrapper(self::PDF_STAMP, __FILE__, new PdfStampMessages(false)));
        $calls = ExternalServices::fromDeclaration(self::SCENARIO, $declaration)->install($container);

        return [$container, $calls];
    }
}
