<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Seo;

use Appolo\BoltSeo\Seo\Seo;
use Appolo\BoltSeo\Tests\Bolt\TaxonomyDatabase;
use Bolt\Configuration\Config;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Bolt answers any slug in the URL of a taxonomy with a page, also one that nobody ever used. The
 * visitor must not get to choose the title of a page that search engines may index.
 */
class TaxonomyTermTest extends SeoTestCase
{
    use TaxonomyDatabase;

    /**
     * Bolt has a second route for a site with several languages, and accepts the singular slug.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function urls(): iterable
    {
        yield 'plural' => ['taxonomy', 'skills'];
        yield 'singular' => ['taxonomy', 'skill'];
        yield 'localized' => ['taxonomy_locale', 'skills'];
    }

    #[DataProvider('urls')]
    public function testAnUnknownTermIsNotRepeatedAndNotIndexed(string $route, string $taxonomySlug): void
    {
        $seo = $this->taxonomyPage('buy-pills-at-evil-example', $route, $taxonomySlug);

        self::assertSame('My Site', $seo->title());
        self::assertSame('noindex, follow', $seo->robots());
    }

    /**
     * An option in taxonomy.yaml counts even when no record uses it yet.
     */
    #[DataProvider('urls')]
    public function testAConfiguredTermKeepsItsPage(string $route, string $taxonomySlug): void
    {
        $seo = $this->taxonomyPage('react', $route, $taxonomySlug);

        self::assertSame("Overview for 'react'", $seo->title());
        self::assertSame('index, follow', $seo->robots());
        self::assertSame([], $this->queries, 'The configuration is enough.');
    }

    /**
     * Tags have no options: an editor makes them up. An option that was removed from taxonomy.yaml
     * can still be in use as well.
     */
    #[DataProvider('urls')]
    public function testATermInTheDatabaseKeepsItsPage(string $route, string $taxonomySlug): void
    {
        $seo = $this->taxonomyPage('stored', $route, $taxonomySlug);

        self::assertSame("Overview for 'stored'", $seo->title());
        self::assertSame('index, follow', $seo->robots());
    }

    /**
     * The slug comes from the visitor.
     */
    #[TestWith(["' OR 1=1 -- "])]
    #[TestWith(["\xFF\xFE"])]
    #[TestWith(['%'])]
    #[TestWith([''])]
    public function testAnySlugCanBeLookedUp(string $slug): void
    {
        $seo = $this->taxonomyPage($slug);

        self::assertSame('My Site', $seo->title());
        self::assertSame('noindex, follow', $seo->robots());
        self::assertCount(1, $this->queries);
    }

    /**
     * Two taxonomies can have the same term. It exists only where it is used.
     */
    public function testATermOfAnotherTaxonomyIsUnknown(): void
    {
        self::assertSame('noindex, follow', $this->taxonomyPage('elsewhere')->robots());
        self::assertSame('index, follow', $this->taxonomyPage('elsewhere', taxonomySlug: 'tags')->robots());
    }

    /**
     * `options: ['2024']` has an integer as its key.
     */
    public function testATermCanBeANumber(): void
    {
        self::assertSame('index, follow', $this->taxonomyPage('2024')->robots());
    }

    #[TestWith(['noindex, nofollow', 'noindex, nofollow'])]
    #[TestWith(['none', 'none'])]
    #[TestWith(['index, nofollow', 'noindex, follow'])]
    #[TestWith(['', 'noindex, follow'])]
    public function testADefaultThatKeepsPagesOutOfSearchEnginesStays(string $default, string $expected): void
    {
        $seo = $this->taxonomyPage('made-up', config: ['default' => ['robots' => $default]]);

        self::assertSame($expected, $seo->robots());
    }

    public function testAnOverrideStillWins(): void
    {
        $seo = $this->taxonomyPage('made-up', config: [
            'override_default' => ['taxonomy' => ['title' => 'Skills', 'robots' => 'index, nofollow']],
        ]);

        self::assertSame('Skills', $seo->title());
        self::assertSame('index, nofollow', $seo->robots());
    }

    /**
     * The setup of the README asks for the title and all tags.
     */
    public function testTheDatabaseIsAskedOncePerPage(): void
    {
        $seo = $this->taxonomyPage('made-up');
        $seo->title();
        $seo->metatags();

        self::assertCount(1, $this->queries);
    }

    #[TestWith(['record'])]
    #[TestWith(['listing'])]
    #[TestWith(['homepage'])]
    public function testOtherPagesNeverAskTheDatabase(string $route): void
    {
        $seo = $this->taxonomyPage('made-up', $route);

        self::assertSame('index, follow', $seo->robots());
        $seo->title();
        self::assertSame([], $this->queries);
    }

    /**
     * bolt-sitemap's tests create the object like this.
     */
    public function testWithoutADatabaseEveryTermIsAccepted(): void
    {
        $seo = $this->makeSeo('taxonomy', translator: $this->translator(), request: $this->request('taxonomy', 'skills', 'made-up'));

        self::assertSame("Overview for 'made-up'", $seo->title());
        self::assertSame('index, follow', $seo->robots());
    }

    /**
     * @param array<string, mixed> $config
     */
    private function taxonomyPage(string $slug, string $route = 'taxonomy', string $taxonomySlug = 'skills', array $config = []): Seo
    {
        $boltConfig = $this->createMock(Config::class);
        $boltConfig->method('get')->willReturnCallback(static fn (string $path): ?string => $path === 'general/sitename' ? 'My Site' : null);
        $boltConfig->method('getTaxonomy')->willReturnCallback(static fn (string $name): ?Collection => \in_array($name, ['skills', 'skill'], true) ? new Collection([
            'slug' => 'skills',
            'singular_slug' => 'skill',
            'options' => new Collection(['react' => 'React', '2024' => '2024']),
        ]) : null);

        return $this->makeSeo(
            $route,
            $config,
            translator: $this->translator(),
            request: $this->request($route, $taxonomySlug, $slug),
            boltConfig: $boltConfig,
            // Bolt stores the plural slug, whichever one is in the URL.
            entityManager: $this->database(['skills' => ['stored'], 'tags' => ['elsewhere']]),
        );
    }

    private function request(string $route, string $taxonomySlug, string $slug): Request
    {
        $request = new Request(server: ['HTTP_HOST' => 'localhost']);
        $request->attributes->add(['_route' => $route, 'taxonomyslug' => $taxonomySlug, 'slug' => $slug]);

        return $request;
    }

    private function translator(): TranslatorInterface
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $parameters): string => "Overview for '{$parameters['%slug%']}'");

        return $translator;
    }
}
