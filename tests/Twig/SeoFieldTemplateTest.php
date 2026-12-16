<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Twig;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

/**
 * Renders templates/seo.html.twig through a real Twig environment.
 *
 * The Bolt- and extension-provided pieces the template needs to compile are
 * stubbed: the parent field and label templates, the `json` and `string` tests, `json_decode`,
 * `__()`, the `seo*()` functions, and `canonical()`, which echoes the route and
 * parameters it was called with so the tests can assert on them.
 */
class SeoFieldTemplateTest extends TestCase
{
    private function renderSnippet(string $recordRoute, ?string $currentLocale = null): string
    {
        return $this->createTwig()->load('seo.html.twig')->renderBlock('seo_snippet', [
            'name' => 'fields[seo]',
            'record' => [
                'definition' => [
                    'singular_slug' => 'page',
                    'record_route' => $recordRoute,
                ],
            ],
            'currentlocale' => $currentLocale,
        ]);
    }

    private function createTwig(string $defaultRobots = 'index, follow'): Environment
    {
        $twig = new Environment(new ChainLoader([
            new FilesystemLoader(\dirname(__DIR__, 2) . '/templates'),
            new ArrayLoader([
                '@bolt/_partials/fields/_base.html.twig' => '{% block field %}{% endblock %}',
                '@bolt/_partials/fields/_label.html.twig' => '',
            ]),
        ]));

        $twig->addFilter(new TwigFilter('json_decode', static fn (string $json): mixed => json_decode($json, true)));
        $twig->addTest(new TwigTest('json', static fn (): bool => true));
        $twig->addTest(new TwigTest('string', is_string(...)));
        $twig->addFunction(new TwigFunction(
            '__',
            static fn (string $text, array $parameters = []): string => strtr($text, $parameters),
            ['is_safe' => ['html']]
        ));
        $twig->addFunction(new TwigFunction('seoDefaultRobots', static fn (): string => $defaultRobots));
        $twig->addFunction(new TwigFunction('seoGetConfig', static fn (): array => []));
        $twig->addFunction(new TwigFunction('seoFieldDefinition', static fn (): null => null));
        $twig->addFunction(new TwigFunction('seoFieldValue', static fn (): string => ''));
        $twig->addFunction(new TwigFunction(
            'canonical',
            static fn (string $route, array $params): string => $route . '?' . http_build_query($params)
        ));

        return $twig;
    }

    public function testFieldsAreRenderedInTheAdminOrder(): void
    {
        $html = $this->createTwig()->load('seo.html.twig')->renderBlock('field', [
            'name' => 'fields[seo]',
            'id' => 'field-seo',
            'value' => '',
            'record' => ['definition' => ['singular_slug' => 'page', 'record_route' => 'record']],
        ]);

        preg_match_all('/id="seofields-(\w+)"/', $html, $matches);

        self::assertSame(['title', 'description', 'keywords', 'robots', 'canonical', 'og'], $matches[1]);
    }

    /**
     * The option texts of the robots dropdown, and the text of the selected one.
     * Without a selected option, a browser shows the first.
     *
     * @return array{list<string>, string}
     */
    private function robotsDropdown(mixed $robots, string $default = 'noindex, nofollow'): array
    {
        $html = $this->createTwig($default)->load('seo.html.twig')->renderBlock('seo_robots', [
            'name' => 'fields[seo]',
            'seovalues' => ['robots' => $robots],
        ]);

        preg_match_all('~<option value="([^"]*)"\s*(selected)?>(.*?)</option>~s', $html, $matches);
        $texts = array_map(trim(...), $matches[3]);
        $selected = array_keys($matches[2], 'selected', true);

        self::assertSame('', $matches[1][0], 'The first option clears the value.');
        self::assertLessThanOrEqual(1, \count($selected));

        return [$texts, $texts[$selected[0] ?? 0]];
    }

    /**
     * A record without its own robots value must not look like it is set to
     * `index, follow`: the site default applies, and that can be `noindex`.
     */
    #[DataProvider('unsetRobotsValues')]
    public function testRobotsShowsTheSiteDefaultWhenTheRecordHasNoValue(mixed $robots): void
    {
        [$texts, $shown] = $this->robotsDropdown($robots);

        self::assertSame('Site default (noindex, nofollow)', $shown);
        self::assertCount(6, $texts);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unsetRobotsValues(): iterable
    {
        yield 'empty' => [''];
        yield 'missing' => [null];
        yield 'true' => [true];
        yield 'a list' => [['noindex']];
        yield 'an object' => [(object) ['a' => 'b']];
    }

    public function testRobotsShowsTheRecordsOwnValue(): void
    {
        [$texts, $shown] = $this->robotsDropdown('index, nofollow');

        self::assertSame('index, nofollow', $shown);
        self::assertCount(6, $texts);
    }

    /**
     * The page uses a stored value that isn't in the list, so showing the site
     * default for it would be wrong.
     */
    public function testRobotsShowsAStoredValueThatIsNotInTheList(): void
    {
        [$texts, $shown] = $this->robotsDropdown('none');

        self::assertSame('none', $shown);
        self::assertCount(7, $texts);
    }

    /**
     * Bolt's `__()` output isn't escaped.
     */
    public function testRobotsEscapesTheSiteDefault(): void
    {
        [, $shown] = $this->robotsDropdown('', '<b>noindex</b>');

        self::assertSame('Site default (&lt;b&gt;noindex&lt;/b&gt;)', $shown);
    }

    public function testSnippetUrlUsesTheContentTypeRecordRoute(): void
    {
        $html = $this->renderSnippet('content_seo', 'en');

        self::assertStringContainsString(
            'data-base-url="content_seo?contentTypeSlug=page&amp;slugOrId=REPLACE&amp;_locale=en"',
            $html
        );
    }

    public function testSnippetUrlUsesTheEditedLocale(): void
    {
        $html = $this->renderSnippet('record_locale', 'nl');

        self::assertStringContainsString(
            'data-base-url="record_locale?contentTypeSlug=page&amp;slugOrId=REPLACE&amp;_locale=nl"',
            $html
        );
    }
}
