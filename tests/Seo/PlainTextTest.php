<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Seo;

use Appolo\BoltSeo\Seo\PlainText;
use Bolt\Utils\Html;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlainTextTest extends TestCase
{
    /**
     * The same cases are used for the editor's preview, see tests/js/seo.test.mjs.
     *
     * @return iterable<string, array{string, int, string}>
     */
    public static function shortTexts(): iterable
    {
        /** @var list<array{name: string, text: string, length: int, short: string}> $cases */
        $cases = json_decode((string) file_get_contents(\dirname(__DIR__) . '/fixtures/shorten.json'), true);
        foreach ($cases as $case) {
            yield $case['name'] => [$case['text'], $case['length'], $case['short']];
        }
    }

    #[DataProvider('shortTexts')]
    public function testShorten(string $text, int $length, string $short): void
    {
        self::assertSame($short, PlainText::shorten($text, $length));
    }

    /**
     * Text without a `<` is cut as it always was.
     */
    public function testShortensLikeBolt(): void
    {
        $text = 'A Czech pub near the river, open daily; to eat: svíčková, guláš & a few vegetarian dishes. Bring your dog!';

        for ($length = 1; $length <= mb_strlen($text) + 1; ++$length) {
            self::assertSame(Html::trimText($text, $length), PlainText::shorten($text, $length), "Length {$length}");
        }
    }

    /**
     * One bad byte from an old import must not take the page down.
     */
    public function testMalformedUtf8IsNoError(): void
    {
        self::assertStringContainsString('chips', PlainText::fromHtml("<p>Fish \xE9 chips</p>"));
    }

    public function testALongValueWithManyTagsIsNoError(): void
    {
        $html = str_repeat('<p class="a" title=\'b > c\'>Fish <3 chips</p>', 20000) . '<img alt="' . str_repeat('x', 200000);

        self::assertStringStartsWith('Fish <3 chips Fish <3 chips', PlainText::fromHtml($html));
    }
}
