<?php

declare(strict_types=1);

namespace Test\PHPUnit\Docker;

use PHPUnit\Framework\TestCase;

final class WebVhostConfigTest extends TestCase
{
    private const string VHOST_PATH = __DIR__ . '/../../../docker/web/vhost/s2low.conf';
    private const string SSL_VHOST_PATTERN = '~<VirtualHost\s+\*:443>(.*?)</VirtualHost>~s';
    private const string SSL_PUBLIC_DIRECTORY_PATTERN = '~<Directory\s+/app/public\.ssl/?>(.*?)</Directory>~s';
    private const string CGI_PASS_AUTH_ON_PATTERN = '~^[ \t]*CGIPassAuth[ \t]+On[ \t]*$~mi';

    public function testPassesHttpAuthorizationToPhpOnSslVhost(): void
    {
        $vhostConfig = $this->readVhostConfig();

        $sslVhost = $this->extractBlock(self::SSL_VHOST_PATTERN, $vhostConfig);
        $sslPublicDirectory = $this->extractBlock(self::SSL_PUBLIC_DIRECTORY_PATTERN, $sslVhost);

        $this->assertMatchesRegularExpression(self::CGI_PASS_AUTH_ON_PATTERN, $sslPublicDirectory);
    }

    private function readVhostConfig(): string
    {
        $vhostConfig = file_get_contents(self::VHOST_PATH);
        if ($vhostConfig === false) {
            $this->fail('Impossible de lire ' . self::VHOST_PATH);
        }

        return $vhostConfig;
    }

    private function extractBlock(string $blockPattern, string $config): string
    {
        if (preg_match($blockPattern, $config, $matches) !== 1) {
            $this->fail("Bloc introuvable pour le motif $blockPattern");
        }

        return $matches[1];
    }
}
