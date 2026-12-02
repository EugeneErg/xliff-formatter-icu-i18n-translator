<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator\Xml;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use EugeneErg\XliffFormatterIcuI18nTranslator\Exceptions\XliffException;
use EugeneErg\XliffFormatterIcuI18nTranslator\XliffVersion;

use function in_array;

use const LIBXML_NONET;

/**
 * Reads XLIFF 1.2 (also 1.0, 1.1) and 2.x.
 *
 * A unit is named by resname (1.2) or name (2.0), else by its id. A group with a name
 * becomes a nested group, one without is merged into its parent; several <file> elements
 * are merged too. Units marked translate="no" are left out, as are elements of other
 * namespaces (extensions). No DTD, no external entities.
 */
final readonly class XliffReader
{
    /**
     * 1.2 states of a translation that waits for a person; "translated", "final" and "signed-off" are a person's.
     */
    public const REVIEW_12 = ['needs-review-translation', 'needs-review-l10n', 'needs-review-adaptation', 'needs-l10n', 'needs-adaptation'];

    /**
     * 1.2 states of a target that is not a translation yet.
     */
    private const UNTRANSLATED = ['new', 'needs-translation'];

    private const DONE_12 = ['translated', 'final', 'signed-off'];

    /**
     * 2.0 has no state for review: "translated" is a machine's, "reviewed" and "final" a person's.
     */
    private const DONE_20 = ['reviewed', 'final'];

    /**
     * The key of a unit or group: its name attribute, else its id.
     */
    public static function name(DOMElement $element, string $attribute): string
    {
        $name = $element->getAttribute($attribute);

        return $name === '' ? $element->getAttribute('id') : $name;
    }

    /**
     * Plain text only: inline elements (<g>, <x/>, <ph>, <pc>, <mrk>…) are refused.
     */
    public static function text(DOMElement $element, string $key): string
    {
        $text = '';

        foreach ($element->childNodes as $node) {
            if ($node instanceof DOMText) {
                $text .= $node->data;
            } elseif ($node instanceof DOMElement) {
                throw XliffException::inlineMarkup($key, $node->localName ?? $node->nodeName);
            }
        }

        return $text;
    }

    /**
     * Child elements of the XLIFF namespace, of one name or of any.
     *
     * @return list<DOMElement>
     */
    public static function elements(DOMNode $parent, string $namespace, string|null $name = null): array
    {
        $elements = [];

        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && (string) $node->namespaceURI === $namespace && ($name === null || $node->localName === $name)) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    /**
     * The <xliff> element of a file; no DTD, no external entities.
     *
     * @throws XliffException
     */
    public static function load(string $xml): DOMElement
    {
        $document = new DOMDocument();

        if ($xml === '' || !@$document->loadXML($xml, LIBXML_NONET)) {
            throw XliffException::notXliff('invalid XML');
        }

        if ($document->doctype !== null) {
            throw XliffException::notXliff('a DOCTYPE is not allowed');
        }
        $root = $document->documentElement;

        if ($root === null || $root->localName !== 'xliff') {
            throw XliffException::notXliff('the root must be <xliff>');
        }

        return $root;
    }

    public static function version(DOMElement $root): XliffVersion
    {
        return str_starts_with($root->getAttribute('version'), '2.') ? XliffVersion::V20 : XliffVersion::V12;
    }

    /**
     * An empty target of a non-empty source is a text not translated yet.
     */
    private static function translated(string $source, string $target): string|null
    {
        return $target === '' && $source !== '' ? null : $target;
    }

    /**
     * @param array<array-key, Group|Unit> $children
     * @param array<array-key, Group|Unit> $more
     *
     * @return array<array-key, Group|Unit>
     */
    private static function merge(array $children, array $more): array
    {
        foreach ($more as $key => $child) {
            $key = (string) $key;

            if ($key === '' || isset($children[$key])) {
                throw $key === '' ? XliffException::notXliff('a unit has neither a name nor an id') : XliffException::duplicateKey($key);
            }
            $children[$key] = $child;
        }

        return $children;
    }

    /**
     * The texts of <note> elements, one per line; null when there is none.
     *
     * @param list<DOMElement> $notes
     */
    private static function notes(array $notes): string|null
    {
        $texts = array_values(array_filter(
            array_map(static fn (DOMElement $note): string => trim($note->textContent), $notes),
            static fn (string $text): bool => $text !== '',
        ));

        return $texts === [] ? null : implode("\n", $texts);
    }

    /**
     * @throws XliffException
     */
    public function read(string $xml): Document
    {
        $root = self::load($xml);
        $namespace = (string) $root->namespaceURI;

        return self::version($root) === XliffVersion::V20 ? $this->read20($root, $namespace) : $this->read12($root, $namespace);
    }

    private function read12(DOMElement $root, string $namespace): Document
    {
        $source = null;
        $target = null;
        $children = [];

        foreach (self::elements($root, $namespace, 'file') as $file) {
            $source ??= $file->getAttribute('source-language');
            $target = $this->sameTarget($target, $file->getAttribute('target-language'));

            foreach (self::elements($file, $namespace, 'body') as $body) {
                $children = self::merge($children, $this->children($body, $namespace, XliffVersion::V12));
            }
        }

        if ($source === null || $source === '') {
            throw XliffException::notXliff('<file source-language> is missing');
        }

        return new Document($source, $target, new Group($children));
    }

    /**
     * @return array<array-key, Group|Unit>
     */
    private function children(DOMElement $parent, string $namespace, XliffVersion $version): array
    {
        $attribute = $version === XliffVersion::V12 ? 'resname' : 'name';
        $children = [];

        foreach (self::elements($parent, $namespace) as $element) {
            if ($element->getAttribute('translate') === 'no') {
                continue;
            }
            $key = self::name($element, $attribute);

            if ($element->localName === 'group') {
                $group = $this->children($element, $namespace, $version);
                $children = self::merge($children, $key === '' ? $group : [$key => new Group($group)]);
            } elseif ($element->localName === ($version === XliffVersion::V12 ? 'trans-unit' : 'unit')) {
                $unit = $version === XliffVersion::V12 ? $this->unit12($element, $namespace, $key) : $this->unit20($element, $namespace, $key);
                $children = self::merge($children, [$key => $unit]);
            }
        }

        return $children;
    }

    private function unit12(DOMElement $unit, string $namespace, string $key): Unit
    {
        $source = self::elements($unit, $namespace, 'source')[0] ?? throw XliffException::notXliff('"' . $key . '" has no <source>');
        $text = self::text($source, $key);
        $target = self::elements($unit, $namespace, 'target')[0] ?? null;

        $note = self::notes(self::elements($unit, $namespace, 'note'));

        if ($target === null || in_array($target->getAttribute('state'), self::UNTRANSLATED, true)) {
            return new Unit($text, note: $note);
        }

        $state = $target->getAttribute('state');

        return new Unit($text, self::translated($text, self::text($target, $key)), $note, match (true) {
            in_array($state, self::REVIEW_12, true) => true,
            in_array($state, self::DONE_12, true) => false,
            default => null,
        });
    }

    private function read20(DOMElement $root, string $namespace): Document
    {
        $source = $root->getAttribute('srcLang');

        if ($source === '') {
            throw XliffException::notXliff('<xliff srcLang> is missing');
        }
        $children = [];

        foreach (self::elements($root, $namespace, 'file') as $file) {
            $children = self::merge($children, $this->children($file, $namespace, XliffVersion::V20));
        }

        return new Document($source, $root->hasAttribute('trgLang') ? $root->getAttribute('trgLang') : null, new Group($children));
    }

    /**
     * The segments and ignorables of a unit, joined; the target only if every segment has one.
     */
    private function unit20(DOMElement $unit, string $namespace, string $key): Unit
    {
        $source = '';
        $target = '';
        $translated = true;
        $states = [];
        $parts = array_values(array_filter(
            self::elements($unit, $namespace),
            static fn (DOMElement $part): bool => $part->localName === 'segment' || $part->localName === 'ignorable',
        ));

        if ($parts === []) {
            throw XliffException::notXliff('"' . $key . '" has no <segment>');
        }

        foreach ($parts as $part) {
            $partSource = self::elements($part, $namespace, 'source')[0] ?? throw XliffException::notXliff('"' . $key . '" has a segment without <source>');
            $partTarget = self::elements($part, $namespace, 'target')[0] ?? null;
            $text = self::text($partSource, $key);
            $source .= $text;

            if ($part->localName === 'segment') {
                $states[] = $part->getAttribute('state');
            }

            if ($partTarget !== null) {
                $target .= self::text($partTarget, $key);
            } elseif ($part->localName === 'ignorable') {
                $target .= $text; // ignorable whitespace or markup is the same in both languages
            } else {
                $translated = false;
            }
        }

        $notes = [];

        foreach (self::elements($unit, $namespace, 'notes') as $group) {
            $notes = [...$notes, ...self::elements($group, $namespace, 'note')];
        }

        $machine = match (true) {
            in_array('translated', $states, true) => true,
            $states !== [] && array_diff($states, self::DONE_20) === [] => false,
            default => null,
        };

        return new Unit($source, $translated ? self::translated($source, $target) : null, self::notes($notes), $machine);
    }

    private function sameTarget(string|null $known, string $target): string|null
    {
        if ($target === '' || $known === null || $known === $target) {
            return $known ?? ($target === '' ? null : $target);
        }

        throw XliffException::severalTargetLanguages($known, $target);
    }
}
