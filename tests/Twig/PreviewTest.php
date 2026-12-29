<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Twig;

use Appolo\BoltSeo\Extension;
use Appolo\BoltSeo\Tests\Seo\SeoTestCase;
use Appolo\BoltSeo\Twig\SeoExtension;
use Bolt\Configuration\Content\ContentType;
use Bolt\Entity\Content;
use Bolt\Extension\ExtensionRegistry;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The preview in the editor shows the title and the description that the page will have.
 */
class PreviewTest extends SeoTestCase
{
    /**
     * @return iterable<string, array{array<string, string>, array<string, mixed>, mixed}>
     */
    public static function pages(): iterable
    {
        $record = [
            'title' => 'Fish &amp; <b>chips</b>',
            'introduction' => '<p>One.</p><p>Two&nbsp;<3</p>',
        ];

        yield 'own texts' => [$record, [], 'My Site'];
        yield 'first field empty' => [['title' => '', 'name' => 'Name', 'introduction' => '<p></p>', 'body' => 'Body'], [], 'My Site'];
        yield 'nothing at all' => [[], [], 'My Site'];
        yield 'nothing, with a postfix' => [[], ['title_postfix' => 'Acme'], 'My Site'];
        yield 'nothing, with defaults' => [[], ['title_postfix' => 'Acme', 'default' => ['title' => 'Default <b>title</b>', 'description' => 'Default description']], 'My Site'];
        yield 'defaults that are not text' => [[], ['default' => ['title' => ['a'], 'description' => true]], 'My Site'];
        yield 'long description' => [['body' => str_repeat('Fish and chips. ', 50)], ['description_length' => 100], 'My Site'];
        yield 'description without a limit' => [['body' => str_repeat('Fish and chips. ', 50)], ['description_length' => 0], 'My Site'];
        yield 'postfix' => [$record, ['title_postfix' => 'Acme', 'title_separator' => '-'], 'My Site'];
        yield 'postfix with markup' => [$record, ['title_postfix' => 'Fish &amp; Co', 'title_separator' => '&middot;'], 'My Site'];
        yield 'postfix from the site name' => [$record, ['title_postfix' => '', 'title_separator' => ''], 'My Site'];
        yield 'no site name' => [$record, ['title_postfix' => ''], ''];
        yield 'site name that is not text' => [$record, ['title_postfix' => ''], ['Acme']];
        yield 'no postfix' => [$record, ['title_postfix' => false], 'My Site'];
        yield 'postfix that is not text' => [$record, ['title_postfix' => true], 'My Site'];
        yield 'separator that is not text' => [$record, ['title_postfix' => 'Acme', 'title_separator' => true], 'My Site'];
        yield 'one field name' => [['headline' => 'Headline'], ['fields' => ['title' => 'headline', 'description' => 'headline']], 'My Site'];
        yield 'field names that are not text' => [['headline' => 'Headline'], ['fields' => ['title' => [5, null, 'headline']]], 'My Site'];
        yield 'no fields' => [$record, ['fields' => []], 'My Site'];
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, mixed> $config
     */
    #[DataProvider('pages')]
    public function testThePreviewEqualsThePage(array $fields, array $config, mixed $siteName): void
    {
        $record = $this->record($fields);
        $seo = $this->makeSeo('record', $config, record: $record, siteName: $siteName);

        [$title, $description] = $this->shown($record, $config, $siteName);

        self::assertSame($seo->title(), $title);
        self::assertSame($seo->description(), $description);
    }

    /**
     * The Pages of the content types in bolt/core have a `heading` instead of a `title`.
     *
     * @param array<string, string> $fields
     */
    #[TestWith([['heading' => 'About us', 'subheading' => 'Since 1999'], 'About us | My Site'])]
    #[TestWith([['title' => '', 'name' => '', 'heading' => 'About us'], 'About us | My Site'])]
    #[TestWith([['title' => 'Title', 'heading' => 'About us'], 'Title | My Site'])]
    #[TestWith([['name' => 'Name', 'heading' => 'About us'], 'Name | My Site'])]
    #[TestWith([['heading' => ''], 'My Site'])]
    #[TestWith([['subheading' => 'Since 1999'], 'My Site'])]
    public function testTheDefaultConfigurationFindsTheTitleOfARecord(array $fields, string $expected): void
    {
        /** @var array<string, mixed> $config */
        $config = Yaml::parseFile(\dirname(__DIR__, 2) . '/config/config.yaml');
        $record = $this->record($fields);

        self::assertSame($expected, $this->makeSeo('record', $config, record: $record)->title());
        self::assertSame($expected, $this->shown($record, $config, 'My Site')[0]);
    }

    /**
     * Bolt shows a singleton on the route of a listing.
     */
    public function testASingletonWithoutATitleShowsTheNameOfItsContentType(): void
    {
        $contentType = $this->definition(['name' => 'About us', 'singleton' => true]);
        $record = $this->record();
        $record->method('getDefinition')->willReturn($contentType);
        $config = ['title_postfix' => 'Acme'];
        $seo = $this->makeSeo('listing', $config, contentTypeSlug: 'about', contentType: $contentType, record: $record);

        self::assertSame('About us | Acme', $seo->title());
        self::assertSame('About us | Acme', $this->shown($record, $config, 'My Site')[0]);
    }

    /**
     * A new record has no fields yet, but the form has their inputs.
     */
    public function testANewRecordHasTheInputsOfItsContentType(): void
    {
        $record = $this->record();
        $record->method('getDefinition')->willReturn($this->definition([
            'fields' => new Collection(['title' => null, 'body' => null, 'slug' => null]),
        ]));

        $preview = $this->extension([], 'My Site')->seoPreview($record);

        self::assertSame([['input' => 'fields[title]', 'text' => '']], $preview['title']['fields']);
        self::assertSame([['input' => 'fields[body]', 'text' => '']], $preview['description']['fields']);
        self::assertSame([['input' => 'fields[slug]', 'text' => '']], $preview['slug']['fields']);
    }

    /**
     * What seo.js shows for this data while the SEO inputs are empty.
     *
     * @param array<string, mixed> $config
     * @return array{string, string}
     */
    private function shown(Content $record, array $config, mixed $siteName): array
    {
        $preview = $this->extension($config, $siteName)->seoPreview($record);
        $texts = [];
        foreach (['title', 'description'] as $key) {
            $own = array_filter(array_column((array) $preview[$key]['fields'], 'text'), static fn (string $text): bool => $text !== '');
            $texts[$key] = (string) reset($own);
        }

        return [
            $texts['title'] !== '' ? $texts['title'] . $preview['title']['postfix'] : $preview['title']['default'],
            \Appolo\BoltSeo\Seo\PlainText::shorten($texts['description'] !== '' ? $texts['description'] : $preview['description']['default'], $preview['description']['length']),
        ];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function extension(array $config, mixed $siteName): SeoExtension
    {
        $extension = $this->createMock(Extension::class);
        $extension->method('getConfig')->willReturn(new Collection(array_merge($this->defaultConfig(), $config)));
        $registry = $this->createMock(ExtensionRegistry::class);
        $registry->method('getExtension')->willReturn($extension);

        return new SeoExtension($registry, $this->createMock(TranslatorInterface::class), $this->boltConfig($siteName, 'Welcome'));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function definition(array $values): ContentType
    {
        $definition = $this->createMock(ContentType::class);
        $definition->method('get')->willReturnCallback(static fn (string $key): mixed => $values[$key] ?? null);

        return $definition;
    }
}
