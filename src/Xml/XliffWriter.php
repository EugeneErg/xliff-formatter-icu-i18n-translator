<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator\Xml;

use DOMDocument;
use DOMElement;
use DOMText;
use EugeneErg\XliffFormatterIcuI18nTranslator\XliffVersion;

/**
 * Writes an XLIFF file the way Symfony's XliffFileDumper does: one <file>, the key as
 * resname (1.2) or name (2.0), a short hash of the key path as id.
 */
final readonly class XliffWriter
{
    public function __construct(private XliffVersion $version, private string $original = 'file.ext')
    {
    }

    public static function language(string $locale): string
    {
        return str_replace('_', '-', $locale);
    }

    /**
     * The state that says who made a target: a machine's waits for review, a person's is done.
     */
    public static function state(XliffVersion $version, bool|null $machine): string|null
    {
        return match ($machine) {
            null => null,
            true => $version === XliffVersion::V12 ? 'needs-review-translation' : 'translated',
            false => $version === XliffVersion::V12 ? 'translated' : 'reviewed',
        };
    }

    /**
     * Unique in the file and a valid NMTOKEN (XLIFF 2.0): 7 characters of a hash, as Symfony makes them.
     *
     * @param list<string> $path
     */
    private static function id(array $path): string
    {
        return strtr(substr(base64_encode(hash('xxh128', implode("\0", $path), true)), 0, 7), '/+', '._');
    }

    public function write(Document $file): string
    {
        $document = new DOMDocument('1.0', 'utf-8');
        $document->formatOutput = true;
        $namespace = $this->version->namespace();
        $root = new DOMElement('xliff', null, $namespace);
        $document->appendChild($root);
        $root->setAttribute('version', $this->version->value);
        $source = self::language($file->sourceLocale);
        $target = $file->targetLocale === null ? null : self::language($file->targetLocale);

        if ($this->version === XliffVersion::V12) {
            $element = $this->append($root, 'file');
            $element->setAttribute('source-language', $source);

            if ($target !== null) {
                $element->setAttribute('target-language', $target);
            }
            $element->setAttribute('datatype', 'plaintext');
            $element->setAttribute('original', $this->original);
            $this->children($this->append($element, 'body'), $file->root, []);
        } else {
            $root->setAttribute('srcLang', $source);

            if ($target !== null) {
                $root->setAttribute('trgLang', $target);
            }
            $element = $this->append($root, 'file');
            $element->setAttribute('id', 'f1');
            $this->children($element, $file->root, []);
        }

        return (string) $document->saveXML();
    }

    /**
     * @param list<string> $path
     */
    public function children(DOMElement $parent, Group $group, array $path): void
    {
        foreach ($group->children as $key => $child) {
            $key = (string) $key;
            $childPath = [...$path, $key];

            if ($child instanceof Group) {
                $this->children($this->element($parent, 'group', $key, $childPath), $child, $childPath);
            } else {
                $this->unit($this->element($parent, $this->version === XliffVersion::V12 ? 'trans-unit' : 'unit', $key, $childPath), $child);
            }
        }
    }

    public function unit(DOMElement $unit, Unit $texts): void
    {
        if ($texts->note !== null && $this->version === XliffVersion::V20) {
            $this->append($this->append($unit, 'notes'), 'note')->appendChild(new DOMText($texts->note)); // before the segment
        }

        $parent = $this->version === XliffVersion::V12 ? $unit : $this->append($unit, 'segment');
        $this->append($parent, 'source')->appendChild(new DOMText($texts->source));

        if ($texts->target !== null) {
            $target = $this->append($parent, 'target');
            $target->appendChild(new DOMText($texts->target));
            $state = self::state($this->version, $texts->machine);

            if ($state !== null) {
                ($this->version === XliffVersion::V12 ? $target : $parent)->setAttribute('state', $state);
            }
        }

        if ($texts->note !== null && $this->version === XliffVersion::V12) {
            $this->append($unit, 'note')->appendChild(new DOMText($texts->note)); // after the target
        }
    }

    public function append(DOMElement $parent, string $name): DOMElement
    {
        $element = new DOMElement($name, null, $this->version->namespace());
        $parent->appendChild($element);

        return $element;
    }

    /**
     * @param list<string> $path
     */
    private function element(DOMElement $parent, string $name, string $key, array $path): DOMElement
    {
        $element = $this->append($parent, $name);
        $element->setAttribute('id', self::id($path));
        $element->setAttribute($this->version === XliffVersion::V12 ? 'resname' : 'name', $key);

        return $element;
    }
}
