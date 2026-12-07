<?php

declare(strict_types=1);

namespace S2low\Tests\Factory;

use Aws\S3\S3Client;
use Aws\S3\S3ClientInterface;
use PHPUnit\Framework\TestCase;
use S2low\Factory\S3ClientFactory;

/**
 * @covers \S2low\Factory\S3ClientFactory
 */
final class S3ClientFactoryTest extends TestCase
{
    /**
     * Vérifie que la factory crée un client S3 valide
     */
    public function testCreateReturnsS3ClientInterface(): void
    {
        $factory = new S3ClientFactory('http://localhost:9000');

        $client = $factory->create('test-key', 'test-secret');

        $this->assertInstanceOf(S3ClientInterface::class, $client);
        $this->assertInstanceOf(S3Client::class, $client);
    }

    /**
     * Vérifie que le client est configuré avec le bon endpoint
     */
    public function testCreateConfiguresClientWithCorrectEndpoint(): void
    {
        $factory = new S3ClientFactory('http://minio:9000');

        $client = $factory->create('test-key', 'test-secret');

        $this->assertSame('http://minio:9000', (string) $client->getEndpoint());
    }

    /**
     * Vérifie que le client s'authentifie avec les clés reçues
     */
    public function testCreateConfiguresClientWithGivenCredentials(): void
    {
        $factory = new S3ClientFactory('http://localhost:9000');

        $credentials = $factory->create('my-access-key', 'my-secret-key')->getCredentials()->wait();

        $this->assertSame('my-access-key', $credentials->getAccessKeyId());
        $this->assertSame('my-secret-key', $credentials->getSecretKey());
    }

    /**
     * Vérifie que chaque appel à create() retourne une nouvelle instance
     */
    public function testCreateReturnsNewInstanceEachTime(): void
    {
        $factory = new S3ClientFactory('http://localhost:9000');

        $client1 = $factory->create('test-key', 'test-secret');
        $client2 = $factory->create('test-key', 'test-secret');

        $this->assertNotSame($client1, $client2);
    }
}
