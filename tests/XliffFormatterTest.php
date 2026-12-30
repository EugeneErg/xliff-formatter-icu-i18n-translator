<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\Syntax\TextSyntax;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\XliffFormatterIcuI18nTranslator\Exceptions\XliffException;
use EugeneErg\XliffFormatterIcuI18nTranslator\XliffFormatter;
use EugeneErg\XliffFormatterIcuI18nTranslator\XliffVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class XliffFormatterTest extends TestCase
{
    private const SYMFONY_FR = <<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2">
          <file source-language="en" target-language="fr" datatype="plaintext" original="file.ext">
            <body>
              <trans-unit id="SMaBoFo" resname="welcome">
                <source>Hello, {name}!</source>
                <target>Bonjour, {name} !</target>
                <note>Shown on the home page</note>
              </trans-unit>
              <trans-unit id="I5IxKGh" resname="apples">
                <source>{count, plural, one {# apple} other {# apples}}</source>
                <target state="needs-review-translation">{count, plural, one {# pomme} other {# pommes}}</target>
              </trans-unit>
              <trans-unit id="Qmggell" resname="new">
                <source>New</source>
              </trans-unit>
              <trans-unit id="Ll7LrI6" resname="empty">
                <source>Empty</source>
              </trans-unit>
              <group id="Iy.5S7k" resname="menu">
                <trans-unit id="Oinzs4_" resname="open">
                  <source>Open &lt;file&gt;</source>
                  <target>Ouvrir &lt;fichier&gt;</target>
                </trans-unit>
              </group>
            </body>
          </file>
        </xliff>

        XML;

    private static function one(string $french): TranslationFile
    {
        $message = static fn (string $text): FilePathContainer => new FilePathContainer(['k' => new Message((new Parser())->parse($text))]);

        return new TranslationFile('en', ['en' => $message('k'), 'fr' => $message($french)]);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function plain(FilePathContainer $tree): array
    {
        return array_map(
            static fn (FilePathContainer|Message $child): array|string => $child instanceof FilePathContainer ? self::plain($child) : (string) $child->types,
            $tree->children,
        );
    }

    #[TestWith([XliffVersion::V12])]
    #[TestWith([XliffVersion::V20])]
    #[Test]
    public function aCarriageReturnStays(XliffVersion $version): void
    {
        $formatter = new XliffFormatter(version: $version);
        $file = self::one("a\r\nb <g id=\"1\">c\rd</g>");

        $this->assertSame(['k' => "a\r\nb <g id=\"1\">c\rd</g>"], self::plain($formatter->parse($formatter->format($file), 'en')->trees['fr'] ?? new FilePathContainer()));
    }

    #[Test]
    public function aCharacterXmlHasNoFormForIsRefused(): void
    {
        $this->expectException(XliffException::class);
        $this->expectExceptionMessage('XML cannot hold the character U+0001 of "a�b".');

        (new XliffFormatter())->format(self::one("a\x01b"));
    }

    #[Test]
    public function languages(): void
    {
        $this->assertSame(FileLanguages::SourceAndTarget, (new XliffFormatter())->languages());
    }

    #[Test]
    public function symfonyFileIsReadAndWrittenBack(): void
    {
        $formatter = new XliffFormatter();
        $file = $formatter->parse($this->fixture('symfony-1.2.xlf'), 'de');

        $this->assertSame('en', $file->sourceLocale);
        $this->assertSame(['fr'], $file->targetLocales());
        $this->assertSame(
            ['welcome' => 'Hello, {name}!', 'apples' => '{count, plural, one {# apple} other {# apples}}', 'new' => 'New', 'empty' => 'Empty', 'menu' => ['open' => 'Open &lt;file&gt;']],
            self::plain($file->trees['en']),
        );
        // state="new", an empty target and translate="no" are not translations
        $this->assertSame(
            ['welcome' => 'Bonjour, {name} !', 'apples' => '{count, plural, one {# pomme} other {# pommes}}', 'menu' => ['open' => 'Ouvrir &lt;fichier&gt;']],
            self::plain($file->trees['fr']),
        );
        $this->assertSame(self::SYMFONY_FR, $formatter->format($file));
        $this->assertSame(self::SYMFONY_FR, $formatter->format($formatter->parse(self::SYMFONY_FR, 'fr')));
    }

    #[Test]
    public function notesAreReadAndWritten(): void
    {
        $formatter = new XliffFormatter(version: XliffVersion::V20);
        $file = $formatter->parse(<<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en" trgLang="fr">
              <file id="f">
                <unit id="a" name="save">
                  <notes><note category="ui">A button</note><note> </note><note>Keep it short</note></notes>
                  <segment><source>Save</source><target>Enregistrer</target></segment>
                </unit>
                <unit id="b" name="open">
                  <segment><source>Open</source></segment>
                </unit>
              </file>
            </xliff>
            XML, 'fr');

        $save = $file->trees['en']->children['save'] ?? null;
        $this->assertInstanceOf(Message::class, $save);
        $this->assertSame("A button\nKeep it short", $save->note);
        $target = $file->trees['fr']->children['save'] ?? null;
        $this->assertInstanceOf(Message::class, $target);
        $this->assertSame("A button\nKeep it short", $target->note);
        $open = $file->trees['en']->children['open'] ?? null;
        $this->assertInstanceOf(Message::class, $open);
        $this->assertNull($open->note);
        $this->assertStringContainsString(
            "<unit id=\"2E3W_Ux\" name=\"save\">\n      <notes>\n        <note>A button\nKeep it short</note>\n      </notes>\n      <segment>",
            $formatter->format($file),
        );
    }

    #[Test]
    public function xliff2IsReadAndWritten(): void
    {
        $file = (new XliffFormatter())->parse($this->fixture('xliff-2.0.xlf'), 'fr');

        $this->assertSame('en-US', $file->sourceLocale);
        $this->assertSame(['greeting' => 'Hello. Welcome!', 'u2' => 'Not translated yet', 'flat' => 'In a group without id', 'g1' => ['bye' => 'Bye']], self::plain($file->trees['en-US']));
        // a unit is translated only when every segment is
        $this->assertSame(['greeting' => 'Hallo. Willkommen!', 'g1' => ['bye' => 'Tschüss']], self::plain($file->trees['de-DE']));

        $this->assertSame(<<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en-US" trgLang="de-DE">
              <file id="f1">
                <unit id="lK9bY6p" name="greeting">
                  <segment state="translated">
                    <source>Hello. Welcome!</source>
                    <target>Hallo. Willkommen!</target>
                  </segment>
                </unit>
                <unit id="fLHCU3H" name="u2">
                  <segment>
                    <source>Not translated yet</source>
                  </segment>
                </unit>
                <unit id="9dG9h1s" name="flat">
                  <segment>
                    <source>In a group without id</source>
                  </segment>
                </unit>
                <group id="DYtMbjT" name="g1">
                  <unit id="YlCcuhl" name="bye">
                    <segment>
                      <source>Bye</source>
                      <target>Tschüss</target>
                    </segment>
                  </unit>
                </group>
              </file>
            </xliff>

            XML, (new XliffFormatter(version: XliffVersion::V20))->format($file));
    }

    #[Test]
    public function localesAreWrittenAsLanguageTags(): void
    {
        $file = new TranslationFile('en_US', ['en_US' => new FilePathContainer(['a' => new Message(new Types())]), 'pt_BR' => new FilePathContainer()]);

        $this->assertStringContainsString('source-language="en-US" target-language="pt-BR"', (new XliffFormatter())->format($file));
    }

    #[Test]
    public function aSourceOnlyFileHasNoTargets(): void
    {
        $formatter = new XliffFormatter(original: 'messages.en.xlf');
        $xml = $formatter->format($formatter->parse(self::SYMFONY_FR, 'fr'));
        $file = $formatter->parse($xml, 'en');
        $sourceOnly = $formatter->format(new TranslationFile('en', ['en' => $file->trees['en']]));

        $this->assertStringContainsString('<file source-language="en" datatype="plaintext" original="messages.en.xlf">', $sourceOnly);
        $this->assertStringNotContainsString('<target>', $sourceOnly);
    }

    #[Test]
    public function theGivenLocaleIsTheTargetWhenTheFileNamesNone(): void
    {
        $xml = '<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2"><file source-language="en" original="x"><body>'
            . '<trans-unit id="a"><source>Yes</source><target>Oui</target></trans-unit></body></file></xliff>';

        $this->assertSame(['a' => 'Oui'], self::plain((new XliffFormatter())->parse($xml, 'fr')->trees['fr']));
        // the same language as the source: there is no translation to take
        $this->assertSame(['en'], array_keys((new XliffFormatter())->parse($xml, 'EN')->trees));
    }

    #[Test]
    public function filesAndNamelessGroupsAreMerged(): void
    {
        $xml = '<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2">'
            . '<file source-language="en" target-language="fr" original="a"><body><trans-unit id="a"><source>A</source></trans-unit></body></file>'
            . '<file source-language="en" original="b"><body><group><trans-unit id="b"><source>B</source></trans-unit></group></body></file>'
            . '</xliff>';

        $this->assertSame(['a' => 'A', 'b' => 'B'], self::plain((new XliffFormatter())->parse($xml, 'fr')->trees['en']));
    }

    #[Test]
    public function anotherSyntax(): void
    {
        $xml = '<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2"><file source-language="en" target-language="fr" original="x"><body>'
            . '<trans-unit id="a"><source>{not ICU</source><target>{pas ICU</target></trans-unit></body></file></xliff>';
        $formatter = new XliffFormatter(new TextSyntax());

        $this->assertStringContainsString('<target>{pas ICU</target>', $formatter->format($formatter->parse($xml, 'fr')));
    }

    #[Test]
    #[DataProvider('provideInvalidFilesAreRefusedCases')]
    public function invalidFilesAreRefused(string $xml, string $message): void
    {
        $this->expectException(XliffException::class);
        $this->expectExceptionMessage($message);

        (new XliffFormatter())->parse($xml, 'fr');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidFilesAreRefusedCases(): iterable
    {
        $v12 = static fn (string $body, string $file = 'source-language="en" target-language="fr"'): string => '<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2"><file ' . $file . ' original="x"><body>' . $body . '</body></file></xliff>';
        $v20 = static fn (string $file): string => '<xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en"><file id="f">' . $file . '</file></xliff>';

        yield 'empty' => ['', 'invalid XML'];

        yield 'broken' => ['<xliff', 'invalid XML'];

        yield 'doctype' => ['<!DOCTYPE xliff [<!ENTITY a "b">]><xliff version="1.2"/>', 'DOCTYPE'];

        yield 'another root' => ['<resources/>', '<xliff>'];

        yield 'no source language' => [$v12('', 'target-language="fr"'), 'source-language'];

        yield 'no srcLang' => ['<xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0"/>', 'srcLang'];

        yield 'no source' => [$v12('<trans-unit id="a"><target>A</target></trans-unit>'), '"a" has no <source>'];

        yield 'no segment' => [$v20('<unit id="a"/>'), '"a" has no <segment>'];

        yield 'a segment without source' => [$v20('<unit id="a"><segment><target>A</target></segment></unit>'), 'segment without <source>'];

        yield 'duplicate keys' => [$v12('<trans-unit id="1" resname="a"><source>A</source></trans-unit><trans-unit id="2" resname="a"><source>B</source></trans-unit>'), 'Two units are named "a"'];

        yield 'no name' => [$v12('<trans-unit><source>A</source></trans-unit>'), 'neither a name nor an id'];

        yield 'two target languages' => [
            '<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2"><file source-language="en" target-language="fr" original="a"><body/></file>'
            . '<file source-language="en" target-language="de" original="b"><body/></file></xliff>',
            '"fr" and "de"',
        ];
    }

    #[Test]
    public function theTranslatorTakesTheSourceAndTheTranslationsFromOneFile(): void
    {
        $memory = new InMemoryTranslator(['xlf' => new XliffFormatter()], ['New' => 'Nouveau', 'Empty' => 'Vide', 'apples' => 'pommes']);
        $memory->translator->addFile('xlf', 'messages', self::SYMFONY_FR, 'en');

        $xml = $memory->translator->getFile('xlf', 'messages', 'fr');

        $this->assertStringContainsString("<source>New</source>\n        <target state=\"needs-review-translation\">Nouveau</target>", $xml);
        $this->assertStringContainsString('<target state="translated">Bonjour, {name} !</target>', $xml);
        $this->assertSame(['1000000 apples', 'New', 'Empty'], $memory->machine->requests, 'French has a form for millions, which the file does not write');
    }

    #[Test]
    public function translationsAreImportedFromAnotherXliff(): void
    {
        $memory = new InMemoryTranslator(['xlf' => new XliffFormatter()]);
        $memory->translator->addFile('xlf', 'messages', str_replace('target-language="fr"', '', self::SYMFONY_FR), 'en');
        $memory->translator->importTranslations('xlf', 'messages', self::SYMFONY_FR, 'fr');

        $this->assertStringContainsString('<target state="translated">Ouvrir &lt;fichier&gt;</target>', $memory->translator->getFile('xlf', 'messages', 'fr'));
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/fixtures/' . $name);
    }
}
