<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator\Xml;

/**
 * An XLIFF file: its languages and its units.
 */
final readonly class Document
{
    /**
     * @param string|null $targetLocale null when the file does not name it
     */
    public function __construct(public string $sourceLocale, public string|null $targetLocale, public Group $root)
    {
    }
}
