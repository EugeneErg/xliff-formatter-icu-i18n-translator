<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator\Xml;

/**
 * A text of the file: its source, once translated its target, the notes for translators, and
 * whether the target waits for review (a machine translation; null when the file does not say).
 */
final readonly class Unit
{
    public function __construct(
        public string $source,
        public string|null $target = null,
        public string|null $note = null,
        public bool|null $machine = null,
    ) {
    }
}
