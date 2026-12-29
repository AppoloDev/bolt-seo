<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Seo;

use Appolo\BoltSeo\Seo\Seo;
use Bolt\Configuration\Config;
use Bolt\Configuration\Content\ContentType;
use Bolt\Entity\Content;
use Bolt\Entity\Field;
use Bolt\Twig\ContentExtension;
use Bolt\Twig\HtmlExtension;
use Doctrine\ORM\EntityManagerInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Shared scaffolding for Seo tests: builds a Seo instance with mocked Bolt/Twig
 * collaborators and provides helpers to fabricate content types and records.
 */
abstract class SeoTestCase extends TestCase
{
    private mixed $image = null;

    /**
     * @return array<string, mixed>
     */
    protected function defaultConfig(): array
    {
        return [
            'default' => [
                'title' => '',
                'description' => '',
                'keywords' => '',
            ],
            'fields' => [
                'slug' => ['slug'],
                'title' => ['title', 'name'],
                'description' => ['introduction', 'teaser', 'description', 'body'],
                'keywords' => [],
                'image' => ['image'],
            ],
            'description_length' => 158,
            'keywords_length' => 255,
            'title_postfix' => false,
            'title_separator' => '|',
        ];
    }

    /**
     * @param array<string, mixed> $config
     * @param bool $mergeDefaults When false, $config is used verbatim so a test can
     *                            assert on a config that is *missing* a key entirely.
     */
    protected function makeSeo(
        string $route,
        array $config = [],
        ?string $contentTypeSlug = null,
        ?ContentType $contentType = null,
        ?Content $record = null,
        mixed $siteName = 'My Site',
        mixed $payoff = 'Welcome',
        string $locale = 'en',
        ?TranslatorInterface $translator = null,
        ?Request $request = null,
        ?Environment $twig = null,
        bool $mergeDefaults = true,
        ?HtmlExtension $htmlExtension = null,
        ?Config $boltConfig = null,
        ?EntityManagerInterface $entityManager = null,
    ): Seo {
        if ($mergeDefaults) {
            $config = array_merge($this->defaultConfig(), $config);
        }

        if ($request === null) {
            $request = new Request(server: ['HTTP_HOST' => 'localhost']);
            $request->attributes->set('_route', $route);
            if ($contentTypeSlug !== null) {
                $request->attributes->set('contentTypeSlug', $contentTypeSlug);
            }
            $request->setLocale($locale);
        }

        if ($twig === null) {
            $twig = $this->createMock(Environment::class);
            $twig->method('getGlobals')->willReturn($record !== null ? ['record' => $record] : []);
            $extensions = array_filter([
                HtmlExtension::class => $htmlExtension,
                ContentExtension::class => $this->contentExtension(),
            ]);
            $twig->method('hasExtension')->willReturnCallback(static fn (string $class): bool => isset($extensions[$class]));
            $twig->method('getExtension')->willReturnCallback(static fn (string $class): mixed => $extensions[$class]);
        }

        return new Seo(
            $twig,
            new Collection($config),
            $boltConfig ?? $this->boltConfig($siteName, $payoff, $contentType),
            $request,
            $translator ?? $this->createMock(TranslatorInterface::class),
            $entityManager,
        );
    }

    protected function boltConfig(mixed $siteName, mixed $payoff, ?ContentType $contentType = null): Config
    {
        $boltConfig = $this->createMock(Config::class);
        $boltConfig->method('getContentType')->willReturn($contentType);
        $boltConfig->method('get')->willReturnCallback(static fn (string $path) => match ($path) {
            'general/sitename' => $siteName,
            'general/payoff' => $payoff,
            default => null,
        });

        return $boltConfig;
    }

    protected function contentType(string $name): ContentType
    {
        $contentType = $this->createMock(ContentType::class);
        $contentType->method('get')->willReturn($name);

        return $contentType;
    }

    /**
     * Build a Content mock whose fields render to the given values.
     *
     * @param array<string, string> $fields  field name => rendered string (e.g. ['title' => 'My Article'])
     * @param mixed $image the values of the first image Bolt finds in the record
     */
    protected function record(array $fields = [], mixed $image = null): Content
    {
        $content = $this->createMock(Content::class);
        $this->image = $image;
        $content->method('hasField')->willReturnCallback(
            static fn (string $name) => array_key_exists($name, $fields)
        );
        $content->method('getField')->willReturnCallback(function (string $name) use ($fields): Field {
            $field = $this->createMock(Field::class);
            $field->method('__toString')->willReturn((string) ($fields[$name] ?? ''));

            return $field;
        });
        // It builds the title, the excerpt and all links of the record.
        $content->expects(self::never())->method('getExtras');

        return $content;
    }

    /**
     * Bolt's own way to the first image of a record.
     */
    private function contentExtension(): ContentExtension
    {
        $extension = $this->createMock(ContentExtension::class);
        $extension->method('getImage')->willReturnCallback(fn (): mixed => $this->image);

        return $extension;
    }

    /**
     * Convenience: a record carrying a `seo` field with the given JSON-encoded SEO data.
     *
     * @param array<string, mixed> $seoData
     * @param array<string, string> $fields  additional plain fields
     */
    protected function recordWithSeoData(array $seoData, array $fields = []): Content
    {
        return $this->record(array_merge($fields, ['seo' => (string) json_encode($seoData)]));
    }
}
