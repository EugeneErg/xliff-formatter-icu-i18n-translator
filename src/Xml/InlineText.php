<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator\Xml;

use DOMCdataSection;
use DOMDocument;
use DOMElement;
use DOMText;
use EugeneErg\XliffFormatterIcuI18nTranslator\Exceptions\XliffException;
use LogicException;

use function htmlspecialchars;

use const ENT_NOQUOTES;
use const ENT_QUOTES;
use const ENT_XML1;
use const LIBXML_NONET;

/**
 * The text of a <source> or <target> as XML: words escaped (`&amp;`, `&lt;`), inline elements
 * (`<g>`, `<x/>`, `<ph>`, `<pc>`, `<mrk>`…), comments and CDATA as they are written.
 *
 * @internal
 */
final readonly class InlineText
{
    /**
     * The content of $element as XML text. CDATA is words (Symfony writes `<![CDATA[Open <file>]]>`
     * for "Open <file>"), so it reads as escaped text.
     */
    public static function read(DOMElement $element): string
    {
        // serialized in a UTF-8 document: one without a declared encoding writes "&#x41F;" for "П"
        $utf8 = new DOMDocument('1.0', 'UTF-8');
        $holder = $utf8->appendChild($utf8->createElementNS((string) $element->namespaceURI, 'r'));
        $text = '';

        foreach ($element->childNodes as $node) {
            $text .= $node instanceof DOMCdataSection
                ? htmlspecialchars($node->data, ENT_NOQUOTES|ENT_XML1)
                : $utf8->saveXML($holder->appendChild($utf8->importNode($node, true)));
        }

        return str_replace('&#13;', "\r", $text);
    }

    /**
     * Replaces the content of $element with $text. Inline elements are in the XLIFF namespace
     * of $element. Text that is not well-formed XML (a translation set by hand that broke a
     * tag) is written as words, so the file still is XLIFF.
     *
     * @throws XliffException a character XML has no form for
     */
    public static function write(DOMElement $element, string $text): void
    {
        if (preg_match('/[^\\t\\n\\r\\x{20}-\\x{D7FF}\\x{E000}-\\x{FFFD}\\x{10000}-\\x{10FFFF}]/u', $text, $match) === 1) {
            throw XliffException::character($match[0], $text);
        }

        while ($element->firstChild !== null) {
            $element->removeChild($element->firstChild);
        }

        $document = $element->ownerDocument ?? throw new LogicException('An element always belongs to a document.');
        $fragment = new DOMDocument();
        $namespace = htmlspecialchars((string) $element->namespaceURI, ENT_QUOTES|ENT_XML1);
        $wrapped = '<r xmlns="' . $namespace . '">' . str_replace("\r", '&#13;', $text) . '</r>'; // a parser reads a bare CR as a line feed

        if (!@$fragment->loadXML($wrapped, LIBXML_NONET) || $fragment->documentElement === null) {
            $element->appendChild(new DOMText($text));

            return;
        }

        // an element whose content has text is not indented when the file is pretty-printed;
        // without it "<source><g>Hi</g></source>" would gain line breaks that become the text
        $element->appendChild(new DOMText(''));

        foreach ($fragment->documentElement->childNodes as $node) {
            $element->appendChild($document->importNode($node, true));
        }
    }
}
