<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Twig;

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
 * stubbed: the parent field and label templates, the `json` test, `json_decode`,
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

    /**
     * @param array<string, mixed> $config
     */
    private function createTwig(array $config = []): Environment
    {
        $twig = new Environment(new ChainLoader([
            new FilesystemLoader(\dirname(__DIR__, 2) . '/templates'),
            new ArrayLoader([
                '@bolt/_partials/fields/_base.html.twig' => '{% block field %}{% endblock %}',
                '@bolt/_partials/fields/_label.html.twig' => '',
            ]),
        ]));

        $twig->addTest(new TwigTest('string', is_string(...)));
        $twig->addFunction(new TwigFunction('seoDefaultRobots', static fn (): string => 'index, follow'));
        $twig->addFilter(new TwigFilter('json_decode', static fn (string $json): mixed => json_decode($json, true)));
        $twig->addTest(new TwigTest('json', static fn (): bool => true));
        $twig->addFunction(new TwigFunction('__', static fn (string $text): string => $text));
        $twig->addFunction(new TwigFunction('seoGetConfig', static fn (): array => $config));
        $twig->addFunction(new TwigFunction('seoValues', static fn (): array => []));
        $twig->addFunction(new TwigFunction('seoPreview', static fn (): array => []));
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
     * seo.js looks these elements up, and a screen reader reads them with the input.
     */
    public function testTheTitleAndTheDescriptionHaveACount(): void
    {
        $template = $this->createTwig()->load('seo.html.twig');

        foreach (['title', 'description'] as $key) {
            $html = $template->renderBlock('seo_' . $key, ['name' => 'fields[seo]']);

            self::assertStringContainsString('aria-describedby="seofields-' . $key . '-count"', $html);
            self::assertStringContainsString('<div id="seofields-' . $key . '-count" class="seo_count">', $html);
            self::assertStringContainsString('class="seo_count_value"', $html);
            self::assertSame($key === 'title' ? 1 : 0, mb_substr_count($html, 'class="seo_count_full" hidden'));
        }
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

    /**
     * A label must point to the id of its input. Otherwise clicking it doesn't
     * focus the input, and a screen reader doesn't announce the input's name.
     */
    public function testEveryInputHasALabel(): void
    {
        $html = $this->createTwig(['keywords_length' => 255])->load('seo.html.twig')->renderBlock('field', [
            'name' => 'fields[seo]',
            'id' => 'field-seo',
            'value' => '',
            'record' => ['definition' => ['singular_slug' => 'page', 'record_route' => 'record']],
        ]);

        preg_match_all('/id="(seofields-\w+)"/', $html, $inputs);
        preg_match_all('/<label for="(seofields-\w+)"/', $html, $labels);

        self::assertCount(6, $inputs[1]);
        self::assertSame($inputs[1], $labels[1]);
    }
}
