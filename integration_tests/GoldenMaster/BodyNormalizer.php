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
    private const array TAR_GZ_MEDIA_TYPES = ['application/tar+gzip', 'application/x-gzip', 'application/gzip'];
    private const int TAR_BLOCK_BYTES = 512;
    private const string GZIP_MAGIC_BYTES = "\x1f\x8b";
    private const int TAR_MAGIC_OFFSET = 257;
    private const string TAR_MAGIC = 'ustar';
    private const string INDENTATION = '  ';

    public function __construct(private HtmlCanonicalizer $htmlCanonicalizer = new HtmlCanonicalizer())
    {
    }

    public function normalize(string $contentType, string $body): string
    {
        if (trim($body) === '') {
            return self::EMPTY_BODY;
        }

        $mediaType = self::mediaType($contentType);

        return match (true) {
            $mediaType === 'text/html' => "html\n" . $this->htmlCanonicalizer->canonicalize($body),
            $mediaType === 'application/json' => "json\n" . $this->json($body),
            in_array($mediaType, ['application/xml', 'text/xml'], true) => "xml\n" . $this->xml($body),
            in_array($mediaType, ['text/csv', 'text/plain'], true) => "texte\n" . $this->text($body),
            $mediaType === 'application/zip' => "zip\n" . $this->zip($body),
            in_array($mediaType, self::TAR_GZ_MEDIA_TYPES, true) => "tar.gz\n" . $this->tarGz($body),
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

    // Octets d'un fichier envoyé. Une archive tar.gz date ses entrées et son en-tête gzip : ses octets changent à chaque
    // exécution, son contenu est décrit entrée par entrée dans le corps.
    public static function sentFile(string $contentType, string $body): string
    {
        if (in_array(self::mediaType($contentType), self::TAR_GZ_MEDIA_TYPES, true)) {
            return 'archive tar.gz datée, contenu décrit dans corps';
        }

        return self::fingerprint($body);
    }

    private static function mediaType(string $contentType): string
    {
        return strtolower(trim(explode(';', $contentType)[0]));
    }

    private function tarGz(string $body): string
    {
        $tar = str_starts_with($body, self::GZIP_MAGIC_BYTES) ? gzdecode($body) : false;
        if ($tar === false) {
            return 'archive illisible, ' . self::fingerprint($body);
        }
        $entries = [];
        foreach (self::tarMembers($tar) as [$name, $content]) {
            $entries[] = $name . ' ' . self::fingerprint($content);
        }
        sort($entries);

        return implode("\n", $entries);
    }

    // Archive tar.gz écrite dans le stockage, ou null si le contenu n'en est pas une. Les entrées XML (enveloppe et
    // formulaires Actes) sont rendues sous forme canonique : elles portent des valeurs de l'installation (adresse de
    // retour du TdT) que les marqueurs remplacent ensuite, et leur diff se lit ; les autres, par taille et empreinte.
    public function storedArchive(string $content): ?string
    {
        $tar = str_starts_with($content, self::GZIP_MAGIC_BYTES) ? gzdecode($content) : false;
        if ($tar === false || substr($tar, self::TAR_MAGIC_OFFSET, strlen(self::TAR_MAGIC)) !== self::TAR_MAGIC) {
            return null;
        }
        $members = self::tarMembers($tar);
        usort($members, static fn(array $left, array $right): int => strcmp($left[0], $right[0]));
        $entries = [];
        foreach ($members as [$name, $memberContent]) {
            $entries[] = str_ends_with($name, '.xml')
                ? "$name\n" . self::INDENTATION . str_replace("\n", "\n" . self::INDENTATION, $this->xml($memberContent))
                : $name . ' ' . self::fingerprint($memberContent);
        }

        return implode("\n", $entries);
    }

    /**
     * @return list<array{string, string}> nom et contenu de chaque entrée, dans l'ordre de l'archive
     */
    private static function tarMembers(string $tar): array
    {
        $members = [];
        $offset = 0;
        while ($offset + self::TAR_BLOCK_BYTES <= strlen($tar)) {
            $header = substr($tar, $offset, self::TAR_BLOCK_BYTES);
            if (trim($header, "\0") === '') {
                break;
            }
            $name = rtrim(substr($header, 345, 155), "\0") . rtrim(substr($header, 0, 100), "\0");
            $size = (int)octdec(trim(substr($header, 124, 12), "\0 "));
            $members[] = [$name, substr($tar, $offset + self::TAR_BLOCK_BYTES, $size)];
            $offset += self::TAR_BLOCK_BYTES * (1 + intdiv($size + self::TAR_BLOCK_BYTES - 1, self::TAR_BLOCK_BYTES));
        }

        return $members;
    }

    public static function fingerprint(string $body): string
    {
        return strlen($body) . ' octets sha256 ' . hash('sha256', $body);
    }
}
