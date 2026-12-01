<?php

declare(strict_types=1);

namespace EugeneErg\XliffFormatterIcuI18nTranslator\Exceptions;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use RuntimeException;

/**
 * Not an XLIFF file this formatter can carry without losing anything.
 */
final class XliffException extends RuntimeException implements TranslatorExceptionInterface
{
    public static function notXliff(string $why): self
    {
        return new self('Not an XLIFF file: ' . $why . '.');
    }

    public static function inlineMarkup(string $key, string $element): self
    {
        return new self('The text of "' . $key . '" has inline markup <' . $element . '>, which is not supported yet.');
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
