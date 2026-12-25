<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Seo;

use Bolt\Twig\HtmlExtension;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * `og:image` must be a complete URL, on the same host as `og:url`.
 */
class ImageUrlTest extends SeoTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function completeUrls(): iterable
    {
        yield 'https' => ['https://cdn.example.test/a.jpg'];
        yield 'http' => ['http://cdn.example.test/a.jpg'];
        yield 'uppercase scheme' => ['HTTPS://cdn.example.test/a.jpg'];
        yield 'without a scheme' => ['//cdn.example.test/a.jpg'];
    }

    #[DataProvider('completeUrls')]
    public function testACompleteUrlInTheImageFieldIsUsedAsItIs(string $url): void
    {
        $seo = $this->makeSeo('record', record: $this->record(['image' => $url]));

        self::assertSame($url, $seo->image());
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function hosts(): iterable
    {
        yield 'as set in general/canonical' => ['https://www.example.test/pages/one?x=1', 'https://www.example.test/files/a.jpg'];
        yield 'with a port' => ['https://www.example.test:8443/pages/one', 'https://www.example.test:8443/files/a.jpg'];
        yield 'no route, so no canonical URL' => [null, 'http://localhost/files/a.jpg'];
    }

    #[DataProvider('hosts')]
    public function testAPathGetsTheHostOfTheCanonicalUrl(?string $canonical, string $expected): void
    {
        $html = $this->createMock(HtmlExtension::class);
        $html->method('canonical')->willReturn($canonical);
        // The record's own canonical URL can be on another site.
        $record = $this->recordWithSeoData(['canonical' => 'https://elsewhere.test/'], ['image' => '/files/a.jpg']);

        self::assertSame($expected, $this->makeSeo('record', record: $record, htmlExtension: $html)->image());
    }

    /**
     * Bolt's own `url` has the scheme and the port of the request.
     */
    #[DataProvider('hosts')]
    public function testTheFirstImageOfTheRecordGetsThatHostToo(?string $canonical, string $expected): void
    {
        $html = $this->createMock(HtmlExtension::class);
        $html->method('canonical')->willReturn($canonical);
        $record = $this->record(image: ['path' => '/files/a.jpg', 'url' => 'http://www.example.test:8080/files/a.jpg']);

        self::assertSame($expected, $this->makeSeo('record', record: $record, htmlExtension: $html)->image());
    }

    public function testAPathWithoutASlashIsNotGluedToTheHost(): void
    {
        $seo = $this->makeSeo('record', record: $this->record(['image' => 'files/a.jpg']));

        self::assertSame('http://localhost/files/a.jpg', $seo->image());
    }
}
