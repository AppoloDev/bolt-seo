<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Twig;

use Appolo\BoltSeo\Seo\Seo;
use Bolt\Configuration\Config;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

/**
 * The Open Graph Type field of templates/seo.html.twig shows the site default as
 * its placeholder, so an editor knows what an empty field means.
 */
class SeoOgTypePlaceholderTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     */
    private static function renderOgType(array $config, string $stored = ''): string
    {
        // The other tests of this template stub `__()` as unsafe HTML. Twig reuses a
        // compiled template in the same process unless the options differ.
        $twig = new Environment(new ChainLoader([
            new FilesystemLoader(\dirname(__DIR__, 2) . '/templates'),
            new ArrayLoader([
                '@bolt/_partials/fields/_base.html.twig' => '{% block field %}{% endblock %}',
                '@bolt/_partials/fields/_label.html.twig' => '',
            ]),
        ]), ['strict_variables' => true]);

        $twig->addTest(new TwigTest('json', static fn (): bool => true));
        $twig->addTest(new TwigTest('string', is_string(...)));
        $twig->addFilter(new TwigFilter('json_decode', static fn (string $json): mixed => json_decode($json, true)));
        // Like Bolt's `__()`: its output isn't escaped.
        $twig->addFunction(new TwigFunction(
            '__',
            static fn (string $text, array $parameters = []): string => strtr($text, $parameters),
            ['is_safe' => ['html']]
        ));
        foreach (['seoGetConfig', 'seoDefaultRobots', 'seoFieldDefinition', 'seoFieldValue', 'canonical'] as $name) {
            $twig->addFunction(new TwigFunction($name, static fn (): string => ''));
        }

        return $twig->load('seo.html.twig')->renderBlock('seo_og', [
            'name' => 'fields[seo]',
            'seoconfig' => $config,
            'seovalues' => ['og' => $stored],
        ]);
    }

    /**
     * The same config is read by the page and by the editor, so both must agree.
     *
     * @param array<string, mixed> $config
     */
    #[DataProvider('defaultOgTypes')]
    public function testPlaceholderShowsTheDefaultThePageUses(array $config, string $expected): void
    {
        $seo = new Seo(
            $this->createMock(Environment::class),
            new Collection($config),
            $this->createMock(Config::class),
            new Request(),
            $this->createMock(TranslatorInterface::class),
        );

        self::assertSame($expected, $seo->ogtype());
        self::assertStringContainsString(
            'placeholder="Site default (' . $expected . ')"',
            self::renderOgType($config)
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function defaultOgTypes(): iterable
    {
        yield 'configured' => [['default' => ['ogtype' => 'article']], 'article'];
        yield 'number' => [['default' => ['ogtype' => 0]], '0'];
        yield 'empty' => [['default' => ['ogtype' => '']], 'website'];
        yield 'null' => [['default' => ['ogtype' => null]], 'website'];
        yield 'true' => [['default' => ['ogtype' => true]], 'website'];
        yield 'false' => [['default' => ['ogtype' => false]], 'website'];
        yield 'list' => [['default' => ['ogtype' => ['article']]], 'website'];
        yield 'missing key' => [['default' => ['title' => '']], 'website'];
        yield 'default is not a map' => [['default' => 'article'], 'website'];
        yield 'missing default block' => [[], 'website'];
    }

    /**
     * The placeholder must not be stored or look like the record's own value.
     */
    public function testTheDefaultIsNotTheValueOfTheField(): void
    {
        $config = ['default' => ['ogtype' => 'article']];

        self::assertStringContainsString('value=""', self::renderOgType($config));
        self::assertStringContainsString('value="profile"', self::renderOgType($config, 'profile'));
    }

    /**
     * Bolt's `__()` output isn't escaped.
     */
    public function testTheDefaultIsEscaped(): void
    {
        $html = self::renderOgType(['default' => ['ogtype' => '"><script>']]);

        self::assertStringContainsString('placeholder="Site default (&quot;&gt;&lt;script&gt;)"', $html);
    }
}
