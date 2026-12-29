<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Bolt;

use Appolo\BoltSeo\Seo\Seo;
use Appolo\BoltSeo\Tests\Seo\SeoTestCase;
use Bolt\Configuration\Content\ContentType;
use Bolt\Entity\Content;
use Bolt\Entity\Field;
use Bolt\Entity\Field\ImageField;
use Bolt\Entity\Field\TextField;
use Bolt\Twig\ContentExtension;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * Bolt keeps the data of a field that was removed from contenttypes.yaml or renamed, and its
 * `hasField()` still finds it. Bolt's own classes are used here: a mock would hide that.
 *
 * @see https://github.com/AppoloDev/bolt-seo/issues/33
 */
class RemovedFieldTest extends SeoTestCase
{
    private const IMAGE = 'pages/2022/06/Apollo14.jpeg';
    private const IMAGE_URL = 'http://localhost/files/' . self::IMAGE;

    /**
     * What the tests below are about. If this fails, Bolt has changed and they prove nothing.
     */
    public function testBoltStillFindsARemovedField(): void
    {
        $record = $this->boltRecord(['title' => 'text'], ['image' => self::IMAGE]);

        self::assertTrue($record->hasField('image'));
        self::assertCount(0, $record->getFields());
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string>, string}>
     */
    public static function images(): iterable
    {
        yield 'removed' => [['title' => 'text'], ['image' => self::IMAGE], ''];
        yield 'renamed, the new field has no data yet' => [['photo' => 'image'], ['image' => self::IMAGE], ''];
        yield 'renamed, the new field is empty' => [['photo' => 'image'], ['image' => self::IMAGE, 'photo' => ''], ''];
        yield 'renamed, the new field has an image' => [['photo' => 'image'], ['image' => 'old.jpg', 'photo' => 'new.jpg'], 'http://localhost/files/new.jpg'];
        yield 'still there' => [['image' => 'image'], ['image' => self::IMAGE], self::IMAGE_URL];
        yield 'still there, but empty' => [['image' => 'image'], ['image' => ''], ''];
        yield 'content type without fields' => [[], ['image' => self::IMAGE], self::IMAGE_URL];
    }

    /**
     * @param array<string, string> $defined
     * @param array<string, string> $stored
     */
    #[DataProvider('images')]
    public function testImage(array $defined, array $stored, string $expected): void
    {
        self::assertSame($expected, $this->seo($this->boltRecord($defined, $stored))->image());
    }

    public function testWithoutAContentTypeEveryStoredFieldCounts(): void
    {
        self::assertSame(self::IMAGE_URL, $this->seo($this->boltRecord(null, ['image' => self::IMAGE]))->image());
    }

    public function testTheDefaultImageReplacesTheOneOfARemovedField(): void
    {
        $record = $this->boltRecord(['title' => 'text'], ['image' => self::IMAGE]);
        $seo = $this->seo($record, ['default' => ['image' => 'https://example.test/default.jpg']]);

        self::assertSame('https://example.test/default.jpg', $seo->image());
    }

    public function testTheNextFieldReplacesTheTextOfARemovedOne(): void
    {
        $record = $this->boltRecord(
            ['name' => 'text', 'body' => 'text'],
            ['title' => 'Old title', 'name' => 'Name', 'teaser' => 'Old teaser', 'body' => 'Body']
        );
        $seo = $this->seo($record);

        self::assertSame('Name', $seo->title());
        self::assertSame('Body', $seo->description());
    }

    public function testTheSiteDefaultReplacesTheTextOfARemovedField(): void
    {
        $record = $this->boltRecord(['photo' => 'image'], ['title' => 'Old title', 'teaser' => 'Old teaser']);
        $seo = $this->seo($record);

        self::assertSame('My Site', $seo->title());
        self::assertSame('Welcome', $seo->description());
    }

    /**
     * @param array<string, mixed> $config
     */
    private function seo(Content $record, array $config = []): Seo
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addGlobal('record', $record);
        // getImage() needs none of the services of its constructor.
        $twig->addExtension((new ReflectionClass(ContentExtension::class))->newInstanceWithoutConstructor());

        return $this->makeSeo('record', $config, twig: $twig);
    }

    /**
     * @param array<string, string>|null $defined the types of the fields in contenttypes.yaml, by name
     * @param array<string, string> $stored the data in the database, by name
     */
    private function boltRecord(?array $defined, array $stored): Content
    {
        $record = new Content();
        if ($defined !== null) {
            $record->setDefinition(new ContentType([
                'slug' => 'pages',
                'fields' => (new Collection($defined))->map(static fn (string $type): Collection => new Collection(['type' => $type])),
            ]));
        }

        foreach ($stored as $name => $value) {
            $isImage = in_array($name, ['image', 'photo'], true);
            $field = $isImage ? new ImageField() : new TextField();
            $field->setName($name);
            $field->setDefaultLocale('en');
            $field->setLocale('en');
            $field->setValue($isImage ? ['filename' => $value] : [$value]);
            // Without an id, Bolt takes a field for a new one.
            (new ReflectionProperty(Field::class, 'id'))->setValue($field, 1);
            $record->addField($field);
        }

        return $record;
    }
}
