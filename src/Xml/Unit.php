<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator\Xml;

/**
 * A text of the file: its source, once translated its target, and the notes for translators.
 */
final readonly class Unit
{
    public function __construct(
        public string $source,
        public string|null $target = null,
        public string|null $note = null,
    ) {
    }
}
