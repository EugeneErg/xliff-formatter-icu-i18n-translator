<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator\Xml;

/**
 * A text of the file: its source and, once translated, its target.
 */
final readonly class Unit
{
    public function __construct(public string $source, public string|null $target = null)
    {
    }
}
