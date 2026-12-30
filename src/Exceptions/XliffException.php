<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator\Exceptions;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use RuntimeException;

use function sprintf;

/**
 * Not an XLIFF file this formatter can carry without losing anything.
 */
final class XliffException extends RuntimeException implements TranslatorExceptionInterface
{
    public static function notXliff(string $why): self
    {
        return new self('Not an XLIFF file: ' . $why . '.');
    }

    /**
     * XML 1.0 has no form for control characters, `&#1;` included.
     */
    public static function character(string $character, string $text): self
    {
        return new self('XML cannot hold the character ' . sprintf('U+%04X', mb_ord($character, 'UTF-8')) . ' of "' . str_replace($character, '�', $text) . '".');
    }

    public static function duplicateKey(string $key): self
    {
        return new self('Two units are named "' . $key . '".');
    }

    public static function severalTargetLanguages(string $first, string $second): self
    {
        return new self('One file translates into both "' . $first . '" and "' . $second . '": keep one target language per file.');
    }

    public static function otherLanguage(string $which, string $file, string $written): self
    {
        return new self('The file\'s ' . $which . ' language is "' . $file . '", not "' . $written . '".');
    }
}
