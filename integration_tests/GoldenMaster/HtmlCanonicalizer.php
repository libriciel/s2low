<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

// Forme canonique d'un document HTML : un nœud par ligne, indenté selon sa profondeur, attributs triés par nom,
// espaces des nœuds texte resserrés. Une page réécrite avec un autre moteur de gabarit garde ainsi la même forme
// tant que ce qu'affiche le navigateur ne change pas.
final class HtmlCanonicalizer
{
    private const string INDENTATION = '  ';
    private const array WHITESPACE_PRESERVING_ELEMENTS = ['pre', 'textarea'];

    public function canonicalize(string $html): string
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $lines = [];
        if ($document->doctype !== null) {
            $lines[] = "<!DOCTYPE {$document->doctype->name}>";
        }
        foreach ($document->childNodes as $child) {
            $this->appendNode($child, 0, $lines);
        }

        return implode("\n", $lines);
    }

    /**
     * @param list<string> $lines
     */
    private function appendNode(Node $node, int $depth, array &$lines): void
    {
        $indentation = str_repeat(self::INDENTATION, $depth);
        if ($node instanceof Element) {
            $lines[] = $indentation . $this->openingTag($node);
            $preservesWhitespace = in_array($node->localName, self::WHITESPACE_PRESERVING_ELEMENTS, true);
            foreach ($node->childNodes as $child) {
                if ($preservesWhitespace && $child instanceof Text) {
                    $lines[] = $indentation . self::INDENTATION . json_encode($child->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    continue;
                }
                $this->appendNode($child, $depth + 1, $lines);
            }

            return;
        }
        if ($node instanceof Text) {
            $text = trim((string)preg_replace('/\s+/u', ' ', $node->data));
            if ($text !== '') {
                $lines[] = $indentation . $text;
            }
        }
    }

    private function openingTag(Element $element): string
    {
        $attributes = [];
        foreach ($element->attributes as $attribute) {
            $attributes[$attribute->name] = $attribute->value;
        }
        ksort($attributes, SORT_STRING);

        $tag = '<' . $element->localName;
        foreach ($attributes as $name => $value) {
            $tag .= " $name=" . json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return $tag . '>';
    }
}
