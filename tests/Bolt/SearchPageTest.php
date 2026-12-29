<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Bolt;

use Appolo\BoltSeo\Tests\Seo\SeoTestCase;
use Bolt\Controller\Frontend\SearchController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Routing\AttributeRouteControllerLoader;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * Bolt's search page shows any text that is in its URL, so search engines must not index it. The
 * URLs are matched with the routes of Bolt's own controller, and the tags are those of a theme
 * that is set up like in the README.
 */
class SearchPageTest extends SeoTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function urls(): iterable
    {
        yield 'empty form' => ['/search', 'GET'];
        yield 'search term' => ['/search?searchTerm=buy-cheap-pills', 'GET'];
        yield 'short parameter and a next page' => ['/search?q=page&page=2', 'GET'];
        yield 'localized' => ['/nl/search?searchTerm=buy-cheap-pills', 'GET'];
        yield 'submitted with POST' => ['/search', 'POST'];
    }

    #[DataProvider('urls')]
    public function testSearchEnginesDoNotIndexTheSearchPage(string $url, string $method): void
    {
        self::assertSame(['noindex, follow'], $this->robotsTags($url, $method));
    }

    /**
     * As the README shows it.
     */
    #[DataProvider('urls')]
    public function testAnOverrideCanLetSearchEnginesIndexIt(string $url, string $method): void
    {
        self::assertSame(['index, follow'], $this->robotsTags($url, $method, [
            'override_default' => ['search' => ['robots' => 'index, follow']],
        ]));
    }

    public function testAnOverrideCanBeStricter(): void
    {
        self::assertSame(['noindex, nofollow'], $this->robotsTags('/search', 'GET', [
            'override_default' => ['search' => ['robots' => 'noindex, nofollow']],
        ]));
    }

    public function testAnOverrideForOneLocaleLeavesTheOthersAlone(): void
    {
        $config = ['override_default' => ['search' => ['locales' => ['nl' => ['robots' => 'index, follow']]]]];

        self::assertSame(['index, follow'], $this->robotsTags('/nl/search', 'GET', $config));
        self::assertSame(['noindex, follow'], $this->robotsTags('/de/search', 'GET', $config));
    }

    /**
     * An override that sets something else, or nothing, doesn't make the page indexable.
     */
    #[TestWith([['title' => 'Search']])]
    #[TestWith([['robots' => '']])]
    public function testAnOverrideWithoutRobotsKeepsThePageOut(array $override): void
    {
        self::assertSame(['noindex, follow'], $this->robotsTags('/search', 'GET', ['override_default' => ['search' => $override]]));
    }

    #[TestWith(['index, follow', 'noindex, follow'])]
    #[TestWith(['index, nofollow', 'noindex, follow'])]
    #[TestWith(['', 'noindex, follow'])]
    #[TestWith(['noindex, nofollow', 'noindex, nofollow'])]
    #[TestWith(['none', 'none'])]
    public function testOnlyADefaultThatKeepsPagesOutOfSearchEnginesStays(string $default, string $expected): void
    {
        self::assertSame([$expected], $this->robotsTags('/search', 'GET', ['default' => ['robots' => $default]]));
    }

    #[TestWith(['record'])]
    #[TestWith(['listing'])]
    #[TestWith(['homepage'])]
    #[TestWith(['research'])]
    public function testOtherPagesStayIndexable(string $route): void
    {
        self::assertSame('index, follow', $this->makeSeo($route)->robots());
    }

    /**
     * The content of every robots tag on the page.
     *
     * @param array<string, mixed> $config
     * @return list<string>
     */
    private function robotsTags(string $url, string $method, array $config = []): array
    {
        $request = Request::create($url, $method);
        $routes = (new AttributeRouteControllerLoader())->load(SearchController::class);
        $parameters = (new UrlMatcher($routes, (new RequestContext())->fromRequest($request)))->matchRequest($request);
        $request->attributes->add($parameters);
        $request->setLocale($parameters['_locale'] ?? 'en');

        $templates = new FilesystemLoader();
        $templates->addPath(\dirname(__DIR__, 2) . '/templates', 'seo');
        $twig = new Environment(new ChainLoader([
            $templates,
            new ArrayLoader(['search.twig' => '<head><title>{{ seo.title() }}</title>{{ seo.metatags() }}</head>']),
        ]), ['strict_variables' => true]);
        $twig->addFunction(new TwigFunction('htmllang', static fn (): string => $request->getLocale()));
        $twig->addGlobal('config', $this->boltConfig('My Site', 'Welcome'));
        $twig->addGlobal('seo', $this->makeSeo('', $config, request: $request, twig: $twig));

        preg_match_all('/<meta name="robots" content="([^"]*)"/', $twig->render('search.twig'), $tags);

        return $tags[1];
    }
}
