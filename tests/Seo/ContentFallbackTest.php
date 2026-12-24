<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Seo;

use Bolt\Entity\Content;
use Bolt\Entity\Field;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * How the text of a record's own fields becomes the title and the description.
 */
class ContentFallbackTest extends SeoTestCase
{
    /**
     * The same cases are used for the editor's preview, see tests/js/seo.test.mjs.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function plainTexts(): iterable
    {
        /** @var list<array{name: string, html: string, text: string}> $cases */
        $cases = json_decode((string) file_get_contents(\dirname(__DIR__) . '/fixtures/plain-text.json'), true);
        foreach ($cases as $case) {
            yield $case['name'] => [$case['html'], $case['text']];
        }
    }

    #[DataProvider('plainTexts')]
    public function testHtmlOfAFieldBecomesPlainText(string $html, string $text): void
    {
        $seo = $this->makeSeo('record', record: $this->record(['title' => $html, 'body' => $html]));

        self::assertSame($text === '' ? 'My Site' : $text, $seo->title());
        self::assertSame($text === '' ? 'Welcome' : $text, $seo->description());
    }

    #[DataProvider('plainTexts')]
    public function testValuesOfTheSeoFieldBecomePlainText(string $html, string $text): void
    {
        $seo = $this->makeSeo('record', record: $this->recordWithSeoData(['title' => $html, 'description' => $html]));

        self::assertSame($text === '' ? 'My Site' : $text, $seo->title());
        self::assertSame($text === '' ? 'Welcome' : $text, $seo->description());
    }

    /**
     * The title lost its end, so it lost the site name as well.
     */
    public function testALessThanSignDoesNotRemoveThePostfix(): void
    {
        $seo = $this->makeSeo('record', [
            'title_postfix' => 'Acme',
        ], record: $this->recordWithSeoData(['title' => 'I <3 cats']));

        self::assertSame('I <3 cats | Acme', $seo->title());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emptyValues(): iterable
    {
        yield 'nothing' => [''];
        yield 'spaces' => ['  '];
        yield 'empty editor markup' => ['<p></p>'];
        yield 'empty line in an editor' => ['<p>&nbsp;</p>'];
    }

    /**
     * `fields` lists names that are tried in order.
     */
    #[DataProvider('emptyValues')]
    public function testAnEmptyFieldIsSkipped(string $empty): void
    {
        $seo = $this->makeSeo('record', [
            'fields' => ['title' => ['title', 'name'], 'description' => ['introduction', 'body'], 'image' => ['image', 'photo']],
        ], record: $this->record([
            'title' => $empty,
            'name' => 'Real name',
            'introduction' => $empty,
            'body' => 'Body text',
            'image' => $empty,
            'photo' => '/files/photo.jpg',
        ]));

        self::assertSame('Real name', $seo->title());
        self::assertSame('Body text', $seo->description());
        self::assertSame('http://localhost/files/photo.jpg', $seo->image());
    }

    #[DataProvider('emptyValues')]
    public function testAnEmptySeoValueIsSkipped(string $empty): void
    {
        $seo = $this->makeSeo('record', record: $this->recordWithSeoData(
            ['title' => $empty, 'description' => $empty],
            ['title' => 'Title', 'body' => 'Body text']
        ));

        self::assertSame('Title', $seo->title());
        self::assertSame('Body text', $seo->description());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function noLimit(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
    }

    #[DataProvider('noLimit')]
    public function testALengthOfZeroOrLessIsNoLimit(int $length): void
    {
        $description = str_repeat('A normal description of the page. ', 20) . 'End.';
        $seo = $this->makeSeo('record', [
            'description_length' => $length,
        ], record: $this->record(['body' => $description]));

        self::assertSame($description, $seo->description());
    }

    /**
     * With `allow_twig`, rendering a field can run queries.
     */
    public function testEachFieldIsRenderedOncePerPage(): void
    {
        $rendered = ['title' => 0, 'body' => 0, 'image' => 0];
        $content = $this->createMock(Content::class);
        $content->method('hasField')->willReturnCallback(static fn (string $name): bool => isset($rendered[$name]));
        $content->method('getField')->willReturnCallback(function (string $name) use (&$rendered): Field {
            $field = $this->createMock(Field::class);
            $field->method('__toString')->willReturnCallback(static function () use ($name, &$rendered): string {
                ++$rendered[$name];

                return "/{$name}";
            });

            return $field;
        });
        $seo = $this->makeSeo('record', record: $content);

        // The setup of the README.
        $seo->title();
        $seo->metatags();

        self::assertSame(['title' => 1, 'body' => 1, 'image' => 1], $rendered);
    }
}
