<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator\Xml;

/**
 * Named units and groups, in file order.
 */
final readonly class Group
{
    /**
     * @param array<array-key, Group|Unit> $children
     */
    public function __construct(public array $children = [])
    {
    }
}
