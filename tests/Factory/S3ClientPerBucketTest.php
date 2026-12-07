<?php

declare(strict_types=1);

namespace S2low\Tests\Factory;

use Aws\S3\S3ClientInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class S3ClientPerBucketTest extends KernelTestCase
{
    public static function fileTypeProvider(): iterable
    {
        yield 'acte' => ['acte_enveloppe'];
        yield 'PES aller' => ['pes_aller'];
        yield 'PES acquit' => ['pes_acquit'];
        yield 'PES retour' => ['pes_retour'];
        yield 'mail sécurisé' => ['mailsec'];
    }

    /**
     * @dataProvider fileTypeProvider
     */
    public function testEachBucketAuthenticatesWithItsOwnCredentials(string $fileType): void
    {
        $container = self::getContainer();

        $client = $container->get('app.s3_client.' . $fileType);

        $this->assertInstanceOf(S3ClientInterface::class, $client);
        $credentials = $client->getCredentials()->wait();
        $this->assertSame('key-' . $fileType, $credentials->getAccessKeyId());
        $this->assertSame('secret-' . $fileType, $credentials->getSecretKey());
    }
}
