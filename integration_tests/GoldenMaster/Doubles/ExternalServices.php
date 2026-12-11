<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster\Doubles;

use InvalidArgumentException;
use S2lowLegacy\Class\BeanstalkdWrapper;
use S2lowLegacy\Class\CurlWrapperFactory;
use S2lowLegacy\Class\PDFStampWrapper;
use Symfony\Component\DependencyInjection\ContainerInterface;

// Services externes qu'un scénario remplace par des doubles (clé « externes ») : le service HTTP derrière
// CurlWrapperFactory (Pastell, validation PAdES, envoi au ministère), le tampon PDF, qui construit sa propre
// CurlWrapperFactory, et la file beanstalkd.
final readonly class ExternalServices
{
    private const array KNOWN_KEYS = ['http', 'beanstalkd'];
    private const array BEANSTALKD_ANSWERS = ['accepte' => true, 'refuse' => false];

    /**
     * @param list<SimulatedHttpResponse> $httpResponses
     */
    private function __construct(private array $httpResponses, private bool $beanstalkdAcceptsJobs)
    {
    }

    public static function fromDeclaration(string $scenario, mixed $declaration): self
    {
        if (!is_array($declaration) || array_diff(array_keys($declaration), self::KNOWN_KEYS) !== []) {
            throw new InvalidArgumentException("$scenario : « externes » ne prend que les clés " . implode(', ', self::KNOWN_KEYS));
        }
        $beanstalkd = $declaration['beanstalkd'] ?? 'accepte';
        if (!is_string($beanstalkd) || !isset(self::BEANSTALKD_ANSWERS[$beanstalkd])) {
            throw new InvalidArgumentException("$scenario : « beanstalkd » vaut « accepte » ou « refuse »");
        }
        $httpResponses = $declaration['http'] ?? [];
        if (!is_array($httpResponses) || !array_is_list($httpResponses)) {
            throw new InvalidArgumentException("$scenario : « http » est une liste de réponses simulées");
        }

        return new self(
            array_map(static fn(mixed $response): SimulatedHttpResponse => SimulatedHttpResponse::fromDeclaration($scenario, $response), $httpResponses),
            self::BEANSTALKD_ANSWERS[$beanstalkd],
        );
    }

    public function install(ContainerInterface $container): ExternalCalls
    {
        $calls = new ExternalCalls();
        $curlWrapperFactory = new SimulatedCurlWrapperFactory(new SimulatedHttpServer($this->httpResponses, $calls));
        $container->set(CurlWrapperFactory::class, $curlWrapperFactory);
        $container->get(PDFStampWrapper::class)->setCurlWrapperFactory($curlWrapperFactory);
        $container->set(BeanstalkdWrapper::class, new RecordingBeanstalkdWrapper($calls, $this->beanstalkdAcceptsJobs));

        return $calls;
    }
}
