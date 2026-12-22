<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\XliffFormatterIcuI18nTranslator\Exceptions\XliffException;
use EugeneErg\XliffFormatterIcuI18nTranslator\XliffFormatter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function is_array;

/**
 * Writing into an XLIFF file as it is: what the translator does not store stays.
 *
 * @internal
 */
final class FormatOverTest extends TestCase
{
    private const V12 = '<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2">';

    /**
     * @param array<string, string> $source
     * @param array<string, string> $french
     */
    private static function file(array $source, array $french): TranslationFile
    {
        return new TranslationFile('en', ['en' => self::tree($source), 'fr' => self::tree($french)]);
    }

    /**
     * @param array<string, array<string, string>|string> $texts
     */
    private static function tree(array $texts): FilePathContainer
    {
        return new FilePathContainer(array_map(
            static fn (array|string $text): mixed => is_array($text) ? self::tree($text) : new Message((new Parser())->parse($text)),
            $texts,
        ));
    }

    #[Test]
    public function notesStatesHeadersAndUnitsNotToTranslateStay(): void
    {
        $base = $this->fixture('symfony-1.2.xlf');
        $memory = new InMemoryTranslator(['xlf' => new XliffFormatter()], ['New' => 'Nouveau', 'Empty' => 'Vide', 'apples' => 'pommes']);
        $memory->translator->addFile('xlf', 'messages', $base, 'en');

        $this->assertSame(
            str_replace(['<target state="new">New</target>', '<target/>'], ['<target state="needs-review-translation">Nouveau</target>', '<target state="needs-review-translation">Vide</target>'], $base),
            $memory->translator->updateFile('xlf', 'messages', $base),
        );
    }

    #[Test]
    public function unitsAreChangedRemovedAndAdded(): void
    {
        $file = new TranslationFile('en-US', [
            'en-US' => self::tree(['greeting' => 'Hi. Welcome!', 'u2' => 'Not translated yet', 'flat' => 'In a group without id', 'g1' => ['deep' => 'Deep'], 'fresh' => 'Fresh']),
            'de-DE' => self::tree(['greeting' => 'Hallo. Willkommen!', 'u2' => 'Noch nicht übersetzt', 'flat' => 'In einer Gruppe', 'g1' => ['deep' => 'Tief'], 'fresh' => 'Frisch']),
        ]);

        // the segments of a changed unit become one, the notes and the extension stay
        $this->assertSame($this->fixture('xliff-2.0.updated.xlf'), (new XliffFormatter())->formatOver($file, $this->fixture('xliff-2.0.xlf')));
    }

    #[Test]
    public function aChangedMachineTranslationStillWaitsForReview(): void
    {
        $base = self::V12 . '<file source-language="en" target-language="fr" original="x"><body>'
            . '<trans-unit id="a"><source>Yes</source><target state="needs-review-translation">Oui</target></trans-unit>'
            . '</body></file></xliff>';
        $memory = new InMemoryTranslator(['xlf' => new XliffFormatter()], ['Yes' => 'Ouais']);
        $memory->translator->addFile('xlf', 'messages', $base, 'en');
        $memory->translator->deleteMachineTranslations(null, 'fr');

        $this->assertStringContainsString('<target state="needs-review-translation">Ouais</target>', $memory->translator->updateFile('xlf', 'messages', $base));
    }

    #[Test]
    public function anUnchangedUnitIsNotTouched(): void
    {
        $base = self::V12 . '<file source-language="en" target-language="fr" original="x"><body>'
            . '<trans-unit id="a"><source>Yes</source><target state="needs-review-translation">Oui</target></trans-unit>'
            . '<group resname="gone"><trans-unit id="b"><source>B</source></trans-unit></group>'
            . '</body></file></xliff>';

        $this->assertSame(
            '<?xml version="1.0"?>' . "\n" . str_replace('<group resname="gone"><trans-unit id="b"><source>B</source></trans-unit></group>', '', $base) . "\n",
            (new XliffFormatter())->formatOver(self::file(['a' => 'Yes'], ['a' => 'Oui']), $base),
        );
    }

    #[Test]
    public function inXliff2AnUnchangedUnitStaysAndAChangedSegmentIsTranslated(): void
    {
        $base = '<xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en" trgLang="fr"><file id="f">'
            . '<unit id="a"><segment state="final"><source>Yes</source><target>Oui</target></segment></unit>'
            . '<unit id="b"><segment state="initial"><source>No</source><target>No</target></segment></unit>'
            . '</file></xliff>';

        $xml = (new XliffFormatter())->formatOver(self::file(['a' => 'Yes', 'b' => 'No'], ['a' => 'Oui', 'b' => 'Non']), $base);

        $this->assertStringContainsString('<segment state="final"><source>Yes</source><target>Oui</target></segment>', $xml);
        $this->assertStringContainsString('<segment state="translated"><source>No</source><target>Non</target></segment>', $xml);
    }

    #[Test]
    public function aMissingTargetLanguageAndTargetAreWritten(): void
    {
        $base = self::V12 . "<file source-language=\"en\" original=\"x\">\n  <body>\n    <trans-unit id=\"a\">\n      <source>Yes</source>\n    </trans-unit>\n  </body>\n</file></xliff>";

        $xml = (new XliffFormatter())->formatOver(self::file(['a' => 'Yes'], ['a' => 'Oui']), $base);

        $this->assertStringContainsString('<file source-language="en" original="x" target-language="fr">', $xml);
        $this->assertStringContainsString("<source>Yes</source>\n      <target>Oui</target>\n    </trans-unit>", $xml);
    }

    #[Test]
    public function unitsAreAddedToAnEmptyBody(): void
    {
        $xml = (new XliffFormatter())->formatOver(self::file(['a' => 'Yes'], ['a' => 'Oui']), self::V12 . "\n  <file source-language=\"en\" target-language=\"fr\" original=\"x\">\n    <body/>\n  </file>\n</xliff>");

        $this->assertStringContainsString("<body>\n      <trans-unit id=\"", $xml);
        $this->assertStringContainsString("resname=\"a\">\n        <source>Yes</source>\n        <target>Oui</target>\n      </trans-unit>\n    </body>", $xml);
    }

    #[Test]
    public function theSourceAloneLeavesTargetsAlone(): void
    {
        $base = self::V12 . '<file source-language="en" original="x"><body><trans-unit id="a"><source>Yes</source></trans-unit></body></file></xliff>';
        $file = new TranslationFile('en', ['en' => self::tree(['a' => 'Yes'])]);

        $this->assertStringNotContainsString('target', (new XliffFormatter())->formatOver($file, $base));
    }

    #[Test]
    public function anotherTargetLanguageIsRefused(): void
    {
        $this->expectException(XliffException::class);
        $this->expectExceptionMessage('target language is "de", not "fr"');

        (new XliffFormatter())->formatOver(self::file(['a' => 'Yes'], ['a' => 'Oui']), self::V12 . '<file source-language="en" target-language="de" original="x"><body/></file></xliff>');
    }

    #[Test]
    public function anotherSourceLanguageIsRefused(): void
    {
        $this->expectException(XliffException::class);
        $this->expectExceptionMessage('source language is "ru", not "en"');

        (new XliffFormatter())->formatOver(self::file(['a' => 'Yes'], ['a' => 'Oui']), self::V12 . '<file source-language="ru" original="x"><body/></file></xliff>');
    }

    #[Test]
    public function aFileWithoutFilesIsRefused(): void
    {
        $this->expectException(XliffException::class);
        $this->expectExceptionMessage('no <file>');

        (new XliffFormatter())->formatOver(self::file(['a' => 'Yes'], ['a' => 'Oui']), self::V12 . '</xliff>');
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/fixtures/' . $name);
    }
}
