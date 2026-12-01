<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator;

/**
 * The XLIFF version files are written in; both are read.
 */
enum XliffVersion: string
{
    /**
     * urn:oasis:names:tc:xliff:document:1.2, the default of Symfony and most platforms.
     */
    case V12 = '1.2';

    /**
     * urn:oasis:names:tc:xliff:document:2.0.
     */
    case V20 = '2.0';

    public function namespace(): string
    {
        return match ($this) {
            self::V12 => 'urn:oasis:names:tc:xliff:document:1.2',
            self::V20 => 'urn:oasis:names:tc:xliff:document:2.0',
        };
    }
}
