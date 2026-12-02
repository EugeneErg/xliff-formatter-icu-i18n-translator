<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\XliffFormatterIcuI18nTranslator\XliffFormatter;
use EugeneErg\XliffFormatterIcuI18nTranslator\XliffVersion;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The state of a target says who made it: a machine's waits for review, a person's is done.
 *
 * @internal
 */
final class MachineMarkTest extends TestCase
{
    private const V12 = <<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2">
          <file source-language="en" target-language="fr" datatype="plaintext" original="a">
            <body>
              <trans-unit id="1" resname="a">
                <source>A</source>
                <target state="needs-review-translation">Á</target>
              </trans-unit>
              <trans-unit id="2" resname="b">
                <source>B</source>
                <target state="final">B́</target>
              </trans-unit>
              <trans-unit id="3" resname="c">
                <source>C</source>
                <target>Ć</target>
              </trans-unit>
            </body>
          </file>
        </xliff>
        XML;

    private const V20 = <<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en" trgLang="fr">
          <file id="f">
            <unit id="1" name="a">
              <segment state="translated"><source>A</source><target>Á</target></segment>
            </unit>
            <unit id="2" name="b">
              <segment state="reviewed"><source>B</source><target>B́</target></segment>
            </unit>
            <unit id="3" name="c">
              <segment><source>C</source><target>Ć</target></segment>
              <segment state="final"><source> D</source><target> D́</target></segment>
            </unit>
          </file>
        </xliff>
        XML;

    /**
     * @param array<string, array{string, bool|null}> $translations key => [text, machine]
     */
    private static function file(array $translations): TranslationFile
    {
        $parser = new Parser();
        $source = [];
        $target = [];

        foreach ($translations as $key => [$text, $machine]) {
            $source[$key] = new Message($parser->parse(strtoupper($key) . ($key === 'c' ? ' D' : '')));
            $target[$key] = new Message($parser->parse($text), machine: $machine);
        }

        return new TranslationFile('en', ['en' => new FilePathContainer($source), 'fr' => new FilePathContainer($target)]);
    }

    /**
     * @return array<array-key, bool|null>
     */
    private static function marks(TranslationFile $file): array
    {
        return array_map(static fn (FilePathContainer|Message $message): bool|null => $message instanceof Message ? $message->machine : null, $file->trees['fr']->children);
    }

    #[Test]
    public function statesAreRead(): void
    {
        $this->assertSame(['a' => true, 'b' => false, 'c' => null], self::marks((new XliffFormatter())->parse(self::V12, 'fr')));
        $this->assertSame(['a' => true, 'b' => false, 'c' => null], self::marks((new XliffFormatter())->parse(self::V20, 'fr')));
        $source = (new XliffFormatter())->parse(self::V12, 'fr')->trees['en']->children['a'] ?? null;
        $this->assertInstanceOf(Message::class, $source);
        $this->assertNull($source->machine, 'the source');
    }

    #[Test]
    public function marksChangeOnlyWhereTheyHaveTo12(): void
    {
        $xml = (new XliffFormatter())->formatOver(self::file(['a' => ['Á', false], 'b' => ['B́', true], 'c' => ['Ć', false]]), self::V12);

        $this->assertStringContainsString('<target state="translated">Á</target>', $xml, 'approved');
        $this->assertStringContainsString('<target state="needs-review-translation">B́</target>', $xml);
        $this->assertStringContainsString('<target>Ć</target>', $xml, 'no state: done as it is');
    }

    #[Test]
    public function marksChangeOnlyWhereTheyHaveTo20(): void
    {
        $xml = (new XliffFormatter())->formatOver(self::file(['a' => ['Á', false], 'b' => ['B́', true], 'c' => ['Ć D́', true]]), self::V20);

        $this->assertStringContainsString('<segment state="reviewed"><source>A</source>', $xml, 'approved');
        $this->assertStringContainsString('<segment state="translated"><source>B</source>', $xml);
        $this->assertStringContainsString('<segment state="translated"><source>C</source>', $xml);
        $this->assertStringContainsString('<segment state="translated"><source> D</source>', $xml);
    }

    #[Test]
    public function aRewrittenSegmentGetsItsMark(): void
    {
        $machine = (new XliffFormatter())->formatOver(self::file(['a' => ['Nouveau', true], 'b' => ['Neuf', false], 'c' => ['Ć D́', null]]), self::V20);

        $this->assertStringContainsString('<segment state="translated"><source>A</source><target>Nouveau</target></segment>', $machine);
        $this->assertStringContainsString('<segment state="reviewed"><source>B</source><target>Neuf</target></segment>', $machine);
    }

    #[Test]
    public function newFilesWriteTheMarks(): void
    {
        $file = self::file(['a' => ['Á', true], 'b' => ['B́', false], 'c' => ['Ć D́', null]]);

        $v12 = (new XliffFormatter())->format($file);
        $this->assertStringContainsString('<target state="needs-review-translation">Á</target>', $v12);
        $this->assertStringContainsString('<target state="translated">B́</target>', $v12);
        $this->assertStringContainsString('<target>Ć D́</target>', $v12);

        $v20 = (new XliffFormatter(version: XliffVersion::V20))->format($file);
        $this->assertStringContainsString('<segment state="translated">', $v20);
        $this->assertStringContainsString('<segment state="reviewed">', $v20);
    }
}
