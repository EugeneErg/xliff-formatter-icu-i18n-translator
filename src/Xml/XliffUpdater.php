<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator\Xml;

use DOMElement;
use DOMNode;
use DOMText;
use EugeneErg\XliffFormatterIcuI18nTranslator\Exceptions\XliffException;
use EugeneErg\XliffFormatterIcuI18nTranslator\XliffVersion;

use function count;
use function in_array;

/**
 * Writes texts into an XLIFF file as it is: notes, states, headers, attributes, extensions
 * and units marked translate="no" stay.
 *
 * - A source or target that already says the text is not touched; its state changes only
 *   when the review mark has to (see XliffWriter::state()). A target whose texts carry no
 *   mark gets state "translated" where it has a state.
 * - A 2.0 unit whose text changed becomes one segment.
 * - Units the texts no longer have are removed, new ones are added to their group,
 *   or to the first file.
 *
 * @internal
 */
final readonly class XliffUpdater
{
    /**
     * 1.2 states of a target that is not a translation yet.
     */
    private const UNTRANSLATED = ['new', 'needs-translation'];

    /**
     * Appends an element on a line of its own, indented as the other children, laid out inside.
     */
    private static function appendLaidOut(DOMElement $container, DOMElement $element): void
    {
        $last = $container->lastChild;
        $closing = $last instanceof DOMText && trim($last->data) === '' ? $last : null;
        $indent = self::indentOf($container);

        if ($closing === null) {
            $closing = $container->appendChild(new DOMText("\n" . substr($indent, 0, -2)));
        }

        $container->insertBefore(new DOMText("\n" . $indent), $closing);
        $container->insertBefore($element, $closing);
        self::indent($element, $indent);
    }

    /**
     * Replaces the text of an element, inline markup included; one that already says it stays as it is.
     */
    private static function setText(DOMElement $element, string $text, bool $force = false): void
    {
        if (!$force && XliffReader::text($element) === $text) {
            return;
        }

        InlineText::write($element, $text);
    }

    /**
     * Removes an element with the whitespace before it, so no empty line is left.
     */
    private static function remove(DOMNode $node): void
    {
        $previous = $node->previousSibling;

        if ($previous instanceof DOMText && trim($previous->data) === '') {
            $previous->parentNode?->removeChild($previous);
        }

        $node->parentNode?->removeChild($node);
    }

    /**
     * Lays out an element appended without whitespace: each child on its own line, two spaces deeper.
     * Text with inline elements (a <source>, a <target>) stays as it is.
     */
    private static function indent(DOMElement $element, string $indent): void
    {
        foreach ($element->childNodes as $node) {
            if ($node instanceof DOMText) {
                return;
            }
        }

        $children = array_filter(iterator_to_array($element->childNodes), static fn (DOMNode $node): bool => $node instanceof DOMElement);

        if ($children === []) {
            return;
        }

        foreach ($children as $child) {
            $element->insertBefore(new DOMText("\n" . $indent . '  '), $child);
            self::indent($child, $indent . '  ');
        }

        $element->appendChild(new DOMText("\n" . $indent));
    }

    /**
     * The indentation of the children of $element, judged by its own line: two spaces more.
     */
    private static function indentOf(DOMElement $element): string
    {
        return substr(self::whitespaceBefore($element), 1) . '  ';
    }

    private static function whitespaceBefore(DOMNode $node): string
    {
        $previous = $node->previousSibling;

        return $previous instanceof DOMText && trim($previous->data) === '' ? "\n" . ltrim($previous->data, "\r\n") : "\n";
    }

    private static function same(string $first, string $second): bool
    {
        return strtolower(str_replace('-', '_', $first)) === strtolower(str_replace('-', '_', $second));
    }

    /**
     * Whether the state of a 2.0 segment says what $machine says: "translated" a machine's,
     * "reviewed" or "final" a person's; a segment without a state is left as a person's.
     */
    private static function marked20(DOMElement $segment, bool $machine): bool
    {
        $state = $segment->getAttribute('state');

        return $machine ? $state === 'translated' : in_array($state, ['', 'reviewed', 'final'], true);
    }

    public function update(string $xml, Document $texts): string
    {
        $root = XliffReader::load($xml);
        $version = XliffReader::version($root);
        $namespace = (string) $root->namespaceURI;
        $writer = new XliffWriter($version);
        $files = XliffReader::elements($root, $namespace, 'file');

        if ($files === []) {
            throw XliffException::notXliff('no <file>');
        }

        $containers = [];

        foreach ($files as $file) {
            $this->languages($version === XliffVersion::V12 ? $file : $root, $version, $texts);

            foreach ($version === XliffVersion::V12 ? XliffReader::elements($file, $namespace, 'body') : [$file] as $container) {
                $containers[] = $container;
            }
        }

        $seen = [];

        foreach ($containers as $container) {
            $this->group($container, $texts->root, [], $namespace, $version, $writer, $seen);
        }

        $this->add($containers[0] ?? throw XliffException::notXliff('no <body>'), $texts->root, [], $seen, $writer);

        return (string) $root->ownerDocument?->saveXML();
    }

    /**
     * The file's languages must be the ones written; a missing target language is set.
     */
    private function languages(DOMElement $element, XliffVersion $version, Document $texts): void
    {
        [$sourceAttribute, $targetAttribute] = $version === XliffVersion::V12 ? ['source-language', 'target-language'] : ['srcLang', 'trgLang'];
        $source = $element->getAttribute($sourceAttribute);

        if (!self::same($source, $texts->sourceLocale)) {
            throw XliffException::otherLanguage('source', $source, $texts->sourceLocale);
        }

        if ($texts->targetLocale === null) {
            return;
        }

        $target = $element->getAttribute($targetAttribute);

        if ($target === '') {
            $element->setAttribute($targetAttribute, XliffWriter::language($texts->targetLocale));
        } elseif (!self::same($target, $texts->targetLocale)) {
            throw XliffException::otherLanguage('target', $target, $texts->targetLocale);
        }
    }

    /**
     * @param list<string> $path
     * @param array<string, true> $seen keys of $group met so far, by path
     */
    private function group(DOMElement $container, Group $group, array $path, string $namespace, XliffVersion $version, XliffWriter $writer, array &$seen): void
    {
        $attribute = $version === XliffVersion::V12 ? 'resname' : 'name';

        foreach (XliffReader::elements($container, $namespace) as $element) {
            if ($element->getAttribute('translate') === 'no') {
                continue;
            }

            $key = XliffReader::name($element, $attribute);
            $child = $group->children[$key] ?? null;
            $id = implode("\0", [...$path, $key]);

            if ($element->localName === 'group') {
                if ($key === '') {
                    $this->group($element, $group, $path, $namespace, $version, $writer, $seen);
                } elseif ($child instanceof Group) {
                    $seen[$id] = true;
                    $childSeen = [];
                    $this->group($element, $child, [...$path, $key], $namespace, $version, $writer, $childSeen);
                    $this->add($element, $child, [...$path, $key], $childSeen, $writer);
                } else {
                    self::remove($element);
                }
            } elseif ($element->localName === ($version === XliffVersion::V12 ? 'trans-unit' : 'unit')) {
                if ($child instanceof Unit) {
                    $seen[$id] = true;
                    $version === XliffVersion::V12 ? $this->unit12($element, $namespace, $child, $key) : $this->unit20($element, $namespace, $child, $key, $writer);
                } else {
                    self::remove($element);
                }
            }
        }
    }

    /**
     * Appends the children of $group that $seen lacks.
     *
     * @param list<string> $path
     * @param array<string, true> $seen
     */
    private function add(DOMElement $container, Group $group, array $path, array $seen, XliffWriter $writer): void
    {
        $missing = [];

        foreach ($group->children as $key => $child) {
            if (!isset($seen[implode("\0", [...$path, (string) $key])])) {
                $missing[$key] = $child;
            }
        }

        if ($missing === []) {
            return;
        }

        // built in a holder taken out again, then moved in one by one
        $holder = new DOMElement('holder');
        $container->appendChild($holder);
        $writer->children($holder, new Group($missing), $path);
        $container->removeChild($holder);

        foreach (iterator_to_array($holder->childNodes) as $node) {
            if ($node instanceof DOMElement) {
                self::appendLaidOut($container, $node);
            }
        }
    }

    /**
     * @param bool $states write the 1.2 state on the target (a 2.0 segment carries its own)
     */
    private function unit12(DOMElement $unit, string $namespace, Unit $texts, string $key, bool $states = true): void
    {
        $source = XliffReader::elements($unit, $namespace, 'source')[0] ?? throw XliffException::notXliff('"' . $key . '" has no <source>');
        self::setText($source, $texts->source);

        if ($texts->target === null) {
            return;
        }

        $target = XliffReader::elements($unit, $namespace, 'target')[0] ?? null;

        if ($target === null) {
            $target = new DOMElement('target', null, $namespace);
            $unit->insertBefore($target, $source->nextSibling);
            $unit->insertBefore(new DOMText(self::whitespaceBefore($source)), $target);
        }

        $translated = !in_array($target->getAttribute('state'), self::UNTRANSLATED, true);

        $written = !$translated || XliffReader::text($target) !== $texts->target;

        if ($written) {
            self::setText($target, $texts->target, force: true);
        }

        if (!$states) {
            return;
        }

        $marked = in_array($target->getAttribute('state'), XliffReader::REVIEW_12, true);

        if ($texts->machine === true) {
            if (!$marked) {
                $target->setAttribute('state', 'needs-review-translation'); // waits for a person
            }
        } elseif ($target->hasAttribute('state') && ($written || ($texts->machine === false && $marked))) {
            $target->setAttribute('state', 'translated'); // a target without a state is done as it is
        }
    }

    private function unit20(DOMElement $unit, string $namespace, Unit $texts, string $key, XliffWriter $writer): void
    {
        $parts = array_values(array_filter(
            XliffReader::elements($unit, $namespace),
            static fn (DOMElement $part): bool => $part->localName === 'segment' || $part->localName === 'ignorable',
        ));
        $source = '';
        $target = '';
        $complete = true;

        foreach ($parts as $part) {
            $partSource = XliffReader::elements($part, $namespace, 'source')[0] ?? null;
            $partTarget = XliffReader::elements($part, $namespace, 'target')[0] ?? null;
            $source .= $partSource === null ? '' : XliffReader::text($partSource);
            $target .= $partTarget === null ? ($part->localName === 'ignorable' && $partSource !== null ? XliffReader::text($partSource) : '') : XliffReader::text($partTarget);
            $complete = $complete && ($partTarget !== null || $part->localName === 'ignorable');
        }

        if ($parts !== [] && $source === $texts->source && ($texts->target === null || ($complete && $target === $texts->target))) {
            // the texts are there: only a review mark may have to change
            foreach ($parts as $part) {
                if ($texts->target !== null && $texts->machine !== null && $part->localName === 'segment' && !self::marked20($part, $texts->machine)) {
                    $part->setAttribute('state', (string) XliffWriter::state(XliffVersion::V20, $texts->machine));
                }
            }

            return;
        }

        $segment = $parts[0] ?? null;

        if (count($parts) !== 1 || !$segment instanceof DOMElement || $segment->localName !== 'segment') {
            // several segments, or none: one segment with the texts
            foreach ($parts as $part) {
                self::remove($part);
            }

            $segment = new DOMElement('segment', null, $namespace);
            self::appendLaidOut($unit, $segment);
            $source = $writer->append($segment, 'source');
            InlineText::write($source, $texts->source);
            self::indent($segment, self::indentOf($unit));
        }

        $this->unit12($segment, $namespace, $texts, $key, states: false);

        if ($texts->target !== null && ($texts->machine === true || ($texts->machine === false && $segment->hasAttribute('state')))) {
            $segment->setAttribute('state', (string) XliffWriter::state(XliffVersion::V20, $texts->machine));
        } elseif ($texts->target !== null && $segment->hasAttribute('state')) {
            $segment->setAttribute('state', 'translated');
        }
    }
}
