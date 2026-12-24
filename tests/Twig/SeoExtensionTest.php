<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Twig;

use Appolo\BoltSeo\Extension;
use Appolo\BoltSeo\Seo\Seo;
use Appolo\BoltSeo\Twig\SeoExtension;
use Bolt\Configuration\Config;
use Bolt\Entity\Field;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Covers the Twig helpers used by the SEO field editor. For seoPreview(), see PreviewTest.
 */
class SeoExtensionTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     */
    private function makeExtension(
        array $config,
        ?TranslatorInterface $translator = null,
        ?Config $boltConfig = null,
    ): SeoExtension {
        $extension = $this->createMock(Extension::class);
        $extension->method('getConfig')->willReturn(new Collection($config));

        $registry = $this->getMockBuilder(\Bolt\Extension\ExtensionRegistry::class)
            ->disableOriginalConstructor()
            ->getMock();
        $registry->method('getExtension')->willReturn($extension);

        return new SeoExtension(
            $registry,
            $translator ?? $this->createMock(TranslatorInterface::class),
            $boltConfig ?? $this->createMock(Config::class),
        );
    }

    // --- seoGetConfig ------------------------------------------------------

    public function testSeoGetConfigReturnsConfigAsArray(): void
    {
        $config = [
            'title_postfix' => false,
            'fields' => [
                'title' => ['title'],
            ],
        ];
        $extension = $this->makeExtension($config);

        self::assertSame($config, $extension->seoGetConfig());
    }

    // --- seoValues ---------------------------------------------------------

    public function testSeoValuesAreAlwaysTheTextsOfTheSixInputs(): void
    {
        $extension = $this->makeExtension([]);
        $empty = ['title' => '', 'description' => '', 'keywords' => '', 'canonical' => '', 'robots' => '', 'og' => ''];

        self::assertSame($empty, $extension->seoValues(null));
        self::assertSame($empty, $extension->seoValues('[1, 2]'));
        self::assertSame(
            array_merge($empty, ['title' => 'Fish', 'keywords' => '2024']),
            $extension->seoValues('{"title":"Fish","keywords":2024,"og":["a"],"robots":true,"shortlink":"x"}')
        );
    }

    // --- seoDefaultRobots --------------------------------------------------

    /**
     * The editor must show the default that Seo::robots() outputs, so the same
     * config is read through both.
     *
     * @param array<string, mixed> $config
     */
    #[DataProvider('defaultRobotsConfigs')]
    public function testSeoDefaultRobotsMatchesThePage(array $config, string $expected): void
    {
        $seo = new Seo(
            $this->createMock(Environment::class),
            new Collection($config),
            $this->createMock(Config::class),
            new Request(),
            $this->createMock(TranslatorInterface::class),
        );

        self::assertSame($expected, $seo->robots());
        self::assertSame($expected, $this->makeExtension($config)->seoDefaultRobots());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function defaultRobotsConfigs(): iterable
    {
        yield 'configured' => [['default' => ['robots' => 'noindex, nofollow']], 'noindex, nofollow'];
        yield 'empty' => [['default' => ['robots' => '']], 'index, follow'];
        yield 'not text' => [['default' => ['robots' => true]], 'index, follow'];
        yield 'missing key' => [['default' => ['title' => '']], 'index, follow'];
        yield 'missing default block' => [[], 'index, follow'];
    }

    // --- getFunctions ------------------------------------------------------

    public function testGetFunctionsRegistersExpectedTwigFunctions(): void
    {
        $extension = $this->makeExtension([]);

        $names = array_map(
            static fn (\Twig\TwigFunction $function): string => $function->getName(),
            $extension->getFunctions()
        );

        self::assertSame(
            ['seoGetConfig', 'seoValues', 'seoPreview', 'seoDefaultRobots'],
            $names
        );
    }
}
