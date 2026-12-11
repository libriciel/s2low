<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use DOMDocument;
use RuntimeException;
use ZipArchive;

// Une règle par type de contenu. Le type vient de l'en-tête Content-Type de la réponse.
final readonly class BodyNormalizer
{
    private const string EMPTY_BODY = '(vide)';

    public function __construct(private HtmlCanonicalizer $htmlCanonicalizer = new HtmlCanonicalizer())
    {
    }

    public function normalize(string $contentType, string $body): string
    {
        if (trim($body) === '') {
            return self::EMPTY_BODY;
        }

        $mediaType = strtolower(trim(explode(';', $contentType)[0]));

        return match (true) {
            $mediaType === 'text/html' => "html\n" . $this->htmlCanonicalizer->canonicalize($body),
            $mediaType === 'application/json' => "json\n" . $this->json($body),
            in_array($mediaType, ['application/xml', 'text/xml'], true) => "xml\n" . $this->xml($body),
            in_array($mediaType, ['text/csv', 'text/plain'], true) => "texte\n" . $this->text($body),
            $mediaType === 'application/zip' => "zip\n" . $this->zip($body),
            default => 'binaire ' . self::fingerprint($body),
        };
    }

    private function json(string $body): string
    {
        return json_encode(
            json_decode($body, flags: JSON_THROW_ON_ERROR),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    private function xml(string $body): string
    {
        $document = new DOMDocument();
        $document->preserveWhiteSpace = false;
        if (!$document->loadXML($body, LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return 'XML invalide, ' . $this->text($body);
        }
        $document->formatOutput = true;
        $canonical = $document->C14N();
        if ($canonical === false) {
            throw new RuntimeException('Mise sous forme canonique du XML impossible');
        }

        return $canonical;
    }

    private function text(string $body): string
    {
        if (!mb_check_encoding($body, 'UTF-8')) {
            return 'non UTF-8, ' . self::fingerprint($body);
        }

        return $body;
    }

    private function zip(string $body): string
    {
        $path = tempnam(sys_get_temp_dir(), 'golden-master-zip');
        if ($path === false || file_put_contents($path, $body) === false) {
            throw new RuntimeException('Écriture de l\'archive temporaire impossible');
        }
        try {
            $archive = new ZipArchive();
            if ($archive->open($path) !== true) {
                return 'archive illisible, ' . self::fingerprint($body);
            }
            $entries = [];
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = $archive->statIndex($index);
                $entries[] = sprintf('%s %d octets crc32 %08x', $entry['name'], $entry['size'], $entry['crc']);
            }
            $archive->close();
            sort($entries);

            return implode("\n", $entries);
        } finally {
            unlink($path);
        }
    }

    public static function fingerprint(string $body): string
    {
        return strlen($body) . ' octets sha256 ' . hash('sha256', $body);
    }
}
