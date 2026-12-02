<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\XliffFormatterIcuI18nTranslator\XliffFormatter;
use EugeneErg\XliffFormatterIcuI18nTranslator\XliffVersion;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_map;

/**
 * Inline elements stay in the texts and come back as elements; the translator keeps them.
 *
 * @internal
 */
final class InlineMarkupTest extends TestCase
{
    private const SOURCE_12 = 'Click <g id="1">here</g> &amp; <x id="2"/>go <ph id="3">&lt;br/&gt;</ph><bpt id="4">&lt;b&gt;</bpt>now<ept id="4">&lt;/b&gt;</ept>';

    private const TARGET_12 = 'Нажмите <g id="1">здесь</g> и <x id="2"/>вперёд <ph id="3">&lt;br/&gt;</ph><bpt id="4">&lt;b&gt;</bpt>сейчас<ept id="4">&lt;/b&gt;</ept>';

    private const DICTIONARY = ['Click ' => 'Нажмите ', 'here' => 'здесь', ' & ' => ' и ', 'go ' => 'вперёд ', 'now' => 'сейчас', 'Open' => 'Открыть', ' file' => ' файл', ' files' => ' файлов'];

    private static function v12(string $source, string|null $target = null): string
    {
        return '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2"><file source-language="en" target-language="ru" datatype="plaintext" original="x"><body>'
            . '<trans-unit id="a" resname="a"><source>' . $source . '</source>'
            . ($target === null ? '' : '<target>' . $target . '</target>')
            . "</trans-unit></body></file></xliff>\n";
    }

    /**
     * @param array<string, string> $texts
     */
    private static function tree(array $texts): FilePathContainer
    {
        return new FilePathContainer(array_map(static fn (string $text): Message => new Message((new Parser())->parse($text)), $texts));
    }

    private static function text(TranslationFile $file, string $locale): string
    {
        $message = $file->trees[$locale]->children['a'] ?? null;
        self::assertInstanceOf(Message::class, $message);

        return (string) $message->types;
    }

    #[Test]
    public function inlineElementsAreReadAsXml(): void
    {
        $file = (new XliffFormatter())->parse(self::v12(self::SOURCE_12, self::TARGET_12), 'ru');

        $this->assertInstanceOf(Message::class, $file->trees['en']->children['a']);
        $this->assertSame(self::SOURCE_12, (string) $file->trees['en']->children['a']->types);
        $this->assertInstanceOf(Message::class, $file->trees['ru']->children['a']);
        $this->assertSame(self::TARGET_12, (string) $file->trees['ru']->children['a']->types);
    }

    #[Test]
    public function aFileWithoutAnEncodingReadsAsCharacters(): void
    {
        $xml = '<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2"><file source-language="en" target-language="ru" original="x"><body>'
            . '<trans-unit id="a"><source>Hi <g id="1">there</g></source><target>Привет <g id="1">всем</g></target></trans-unit></body></file></xliff>';

        $this->assertSame('Привет <g id="1">всем</g>', self::text((new XliffFormatter())->parse($xml, 'ru'), 'ru'));
    }

    #[Test]
    public function inlineElementsAreWrittenAsElements(): void
    {
        $formatter = new XliffFormatter();
        $xml = $formatter->format(new TranslationFile('en', ['en' => self::tree(['a' => self::SOURCE_12]), 'ru' => self::tree(['a' => self::TARGET_12])]));

        $this->assertStringContainsString('<source>' . self::SOURCE_12 . '</source>', $xml, 'no namespace is repeated on the elements');
        $this->assertStringContainsString('<target>' . self::TARGET_12 . '</target>', $xml);
        $this->assertSame(self::SOURCE_12, self::text($formatter->parse($xml, 'ru'), 'en'));
    }

    #[Test]
    public function xliff2ElementsAreInItsNamespace(): void
    {
        $formatter = new XliffFormatter(version: XliffVersion::V20);
        $source = 'Click <pc id="1">here</pc><ph id="2"/>';
        $xml = $formatter->format(new TranslationFile('en', ['en' => self::tree(['a' => $source])]));

        $this->assertStringContainsString('<source>' . $source . '</source>', $xml);
        $this->assertSame($source, self::text($formatter->parse($xml, 'ru'), 'en'));
    }

    #[Test]
    public function brokenMarkupOfATranslationIsWrittenAsWords(): void
    {
        $xml = (new XliffFormatter())->format(new TranslationFile('en', [
            'en' => self::tree(['a' => '<g id="1">Hi</g>']),
            'ru' => self::tree(['a' => '<g id="1">Привет']),
        ]));

        $this->assertStringContainsString('<source><g id="1">Hi</g></source>', $xml, 'an element alone is not laid out on lines');
        $this->assertStringContainsString('<target>&lt;g id="1"&gt;Привет</target>', $xml);
    }

    #[Test]
    public function theTranslatorKeepsTheMarkup(): void
    {
        $memory = new InMemoryTranslator(['xlf' => new XliffFormatter()], self::DICTIONARY);
        $memory->translator->addFile('xlf', 'm', self::v12(self::SOURCE_12), 'en');

        $this->assertStringContainsString(
            '<target state="needs-review-translation">' . self::TARGET_12 . '</target>',
            $memory->translator->getFile('xlf', 'm', 'ru'),
        );
        $this->assertSame(['Click {0}here{1} & {2}go {3}{4}now{5}'], $memory->machine->requests, 'native code and tags never reach a provider');
    }

    #[Test]
    public function aPluralWithMarkupStaysXml(): void
    {
        $memory = new InMemoryTranslator(['xlf' => new XliffFormatter()], self::DICTIONARY);
        $memory->translator->addFile('xlf', 'm', self::v12('{n, plural, one {<g id="1">#</g> file} other {<g id="1">#</g> files}}'), 'en');

        $this->assertStringContainsString(
            '<target state="needs-review-translation">{n, plural, one {<g id="1">#</g> файл} few {<g id="1">#</g> файлов} many {<g id="1">#</g> файлов} other {<g id="1">#</g> файлов}}</target>',
            $memory->translator->getFile('xlf', 'm', 'ru'),
        );
    }

    #[Test]
    public function aTargetWithOtherMarkupIsNotImported(): void
    {
        $memory = new InMemoryTranslator(['xlf' => new XliffFormatter()]);
        $result = $memory->translator->addFile('xlf', 'm', self::v12('Click <g id="1">here</g>', 'Нажмите <g id="2">здесь</g>'), 'en');

        $this->assertSame(['a'], $result->imported);
        $this->assertSame(['a' => 'the markup of the translation differs from the message: expected [</g>, <g id="1">], got [</g>, <g id="2">]'], $result->skipped);
    }

    #[Test]
    public function aUnitAddedToAFileKeepsItsMarkup(): void
    {
        $base = '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2">' . "\n"
            . '  <file source-language="en" target-language="ru" original="x">' . "\n"
            . "    <body>\n"
            . "    </body>\n"
            . "  </file>\n"
            . "</xliff>\n";

        $xml = (new XliffFormatter())->formatOver(
            new TranslationFile('en', ['en' => self::tree(['a' => '<g id="1">Hi</g>']), 'ru' => self::tree(['a' => '<g id="1">Привет</g>'])]),
            $base,
        );

        $this->assertStringContainsString('<source><g id="1">Hi</g></source>', $xml);
        $this->assertStringContainsString('<target><g id="1">Привет</g></target>', $xml);
    }

    #[Test]
    public function updatingAFileKeepsItsMarkup(): void
    {
        $base = self::v12(self::SOURCE_12, self::TARGET_12);
        $memory = new InMemoryTranslator(['xlf' => new XliffFormatter()]);
        $memory->translator->addFile('xlf', 'm', $base, 'en');

        $this->assertSame($base, $memory->translator->updateFile('xlf', 'm', $base));
    }
}
