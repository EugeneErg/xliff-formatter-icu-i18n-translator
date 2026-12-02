<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\MarkupFormatterInterface;
use EugeneErg\IcuI18nTranslator\MergingFormatterInterface;
use EugeneErg\IcuI18nTranslator\Syntax\IcuSyntax;
use EugeneErg\IcuI18nTranslator\Syntax\MessageSyntaxInterface;
use EugeneErg\XliffFormatterIcuI18nTranslator\Xml\Document;
use EugeneErg\XliffFormatterIcuI18nTranslator\Xml\Group;
use EugeneErg\XliffFormatterIcuI18nTranslator\Xml\Unit;
use EugeneErg\XliffFormatterIcuI18nTranslator\Xml\XliffReader;
use EugeneErg\XliffFormatterIcuI18nTranslator\Xml\XliffUpdater;
use EugeneErg\XliffFormatterIcuI18nTranslator\Xml\XliffWriter;

/**
 * XLIFF files: the source language and one translation in one file.
 *
 * Reads 1.2 and 2.x, writes the version it is given (1.2 by default, as Symfony does).
 * Messages are ICU by default, as in Symfony's "messages+intl-icu.en.xlf"; give another
 * MessageSyntaxInterface for other files.
 *
 * Texts are XML: inline elements stay in the messages (`Click <g id="1">here</g> &amp; go`)
 * and the translator keeps them. Elements that hold native code (<ph>, <bpt>, <ept>, <it>)
 * are codes with their content; <g>, <pc> and <mrk> hold words to translate.
 */
final readonly class XliffFormatter implements MarkupFormatterInterface, MergingFormatterInterface
{
    /**
     * Inline elements of XLIFF 1.2 and 2.0 whose content is native code, not text.
     */
    private const CODES = ['ph', 'bpt', 'ept', 'it'];

    private XliffWriter $writer;

    /**
     * @param string $original the <file original> of XLIFF 1.2, which names the source document
     */
    public function __construct(
        private MessageSyntaxInterface $syntax = new IcuSyntax(),
        XliffVersion $version = XliffVersion::V12,
        string $original = 'file.ext',
        private XliffReader $reader = new XliffReader(),
    ) {
        $this->writer = new XliffWriter($version, $original);
    }

    private static function sameLanguage(string $first, string $second): bool
    {
        return strtolower(str_replace('-', '_', $first)) === strtolower(str_replace('-', '_', $second));
    }

    public function markup(): Markup
    {
        return new Markup(self::CODES);
    }

    public function languages(): FileLanguages
    {
        return FileLanguages::SourceAndTarget;
    }

    /**
     * @param string $locale the target language when the file does not name one
     */
    public function parse(string $content, string $locale): TranslationFile
    {
        $document = $this->reader->read($content);
        $source = $document->sourceLocale;
        $target = $document->targetLocale ?? $locale;
        $trees = [$source => $this->tree($document->root, $source, false)];

        if (self::sameLanguage($target, $source) === false) {
            $trees[$target] = $this->tree($document->root, $target, true);
        }

        return new TranslationFile($source, $trees);
    }

    public function format(TranslationFile $file): string
    {
        return $this->writer->write($this->document($file));
    }

    /**
     * The file as it is, with the texts of $file written into it: notes, states, headers and
     * units marked translate="no" stay; see XliffUpdater.
     */
    public function formatOver(TranslationFile $file, string $base): string
    {
        return (new XliffUpdater())->update($base, $this->document($file));
    }

    private function document(TranslationFile $file): Document
    {
        $source = $file->source() ?? new FilePathContainer();
        $target = $file->targetLocales()[0] ?? null;

        return new Document(
            $file->sourceLocale,
            $target,
            $this->group($source, $target === null ? null : $file->trees[$target], $file->sourceLocale, $target ?? ''),
        );
    }

    private function tree(Group $group, string $locale, bool $targets): FilePathContainer
    {
        $children = [];

        foreach ($group->children as $key => $child) {
            if ($child instanceof Group) {
                $children[$key] = $this->tree($child, $locale, $targets);
            } elseif (!$targets) {
                $children[$key] = new Message($this->syntax->toIcu($child->source, $locale), note: $child->note);
            } elseif ($child->target !== null) {
                $children[$key] = new Message($this->syntax->toIcu($child->target, $locale), note: $child->note, machine: $child->machine);
            }
        }

        return new FilePathContainer($children);
    }

    /**
     * The source tree decides the units; a target is written where the translation has the key.
     */
    private function group(FilePathContainer $source, FilePathContainer|null $target, string $sourceLocale, string $targetLocale): Group
    {
        $children = [];

        foreach ($source->children as $key => $child) {
            $translation = $target?->children[$key] ?? null;

            if ($child instanceof FilePathContainer) {
                $children[$key] = $this->group($child, $translation instanceof FilePathContainer ? $translation : null, $sourceLocale, $targetLocale);
            } else {
                $children[$key] = new Unit(
                    $this->syntax->fromIcu($child->types, $sourceLocale),
                    $translation instanceof Message ? $this->syntax->fromIcu($translation->types, $targetLocale) : null,
                    $child->note,
                    $translation instanceof Message ? $translation->machine : null,
                );
            }
        }

        return new Group($children);
    }
}
