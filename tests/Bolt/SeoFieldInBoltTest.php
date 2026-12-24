<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Bolt;

use Appolo\BoltSeo\Field\SeoField;
use Appolo\BoltSeo\Twig\SeoExtension;
use Bolt\Configuration\Config;
use Bolt\Configuration\Content\FieldType;
use Bolt\Entity\Field;
use Bolt\Extension\ExtensionRegistry;
use Bolt\Twig\JsonExtension;
use Bolt\Twig\TokenParser\SetcontentTokenParser;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Squirrel\TwigPhpSyntax\PhpSyntaxExtension;
use Symfony\Bridge\Twig\AppVariable;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Stopwatch\Stopwatch;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The SEO field inside Bolt's own templates: what the other tests replace by stubs.
 */
class SeoFieldInBoltTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $config = ['keywords_length' => 255];

    /**
     * @return iterable<string, array{string|null, array<string, string>}>
     */
    public static function mustaches(): iterable
    {
        $payload = '{"title":"{{ 6*7 }}","description":"{{ 6*7 }}","keywords":"{{ 6*7 }}","canonical":"{{ 6*7 }}","og":"{{ 6*7 }}","robots":"{{ 6*7 }}"}';

        // Bolt prefills a new record from the query string, after it has defused the braces.
        yield 'link to a new record' => [null, ['field-seo' => $payload]];
        yield 'stored value' => [$payload, []];
        // JSON escapes hide the braces from Bolt.
        yield 'stored value with escaped braces' => [str_replace(['{{', '}}'], ['\u007b\u007b', '\u007d\u007d'], $payload), []];
    }

    /**
     * Bolt mounts Vue on the whole edit form, so Vue evaluates `{{ … }}` in every text of it,
     * a textarea's included, unless an element around it has `v-pre`.
     *
     * @param array<string, string> $query
     */
    #[DataProvider('mustaches')]
    public function testVueNeverEvaluatesAValueAsATemplate(?string $stored, array $query): void
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?><div id="editor">' . $this->renderEditor($stored, $query) . '</div>');
        $texts = (new DOMXPath($document))->query('//text()[contains(., "{") and contains(., "6*7")]');
        self::assertNotFalse($texts);
        self::assertGreaterThan(0, $texts->length, 'The payload is on the page.');

        foreach ($texts as $text) {
            $isProtected = false;
            for ($node = $text->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
                $isProtected = $isProtected || $node->hasAttribute('v-pre');
            }

            self::assertTrue($isProtected, 'Not protected: ' . $document->saveHTML($text->parentNode));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function oddValues(): iterable
    {
        yield 'list as a value' => ['{"title":["a"],"description":{"b":"c"},"keywords":["a"],"canonical":["a"],"robots":["a"],"og":["a"]}'];
        yield 'other types' => ['{"title":true,"description":null,"keywords":false,"canonical":true,"robots":true,"og":true}'];
        yield 'null' => ['null'];
        yield 'number' => ['5'];
        yield 'text' => ['"just a string"'];
        yield 'list' => ['["title", "description"]'];
        yield 'not json' => ['this is not json'];
    }

    /**
     * An import can store anything. The page treats these as "not set", and so must the editor.
     */
    #[DataProvider('oddValues')]
    public function testARecordWithAnOddValueCanBeEdited(string $stored): void
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>' . $this->renderEditor($stored, []));
        $xpath = new DOMXPath($document);

        foreach (['title', 'canonical', 'og'] as $key) {
            self::assertSame('', $xpath->evaluate("string(//input[@id='seofields-{$key}']/@value)"), $key);
        }
        foreach (['description', 'keywords'] as $key) {
            self::assertSame(1.0, $xpath->evaluate("count(//textarea[@id='seofields-{$key}'])"));
            self::assertSame('', $xpath->evaluate("string(//textarea[@id='seofields-{$key}'])"), $key);
        }
        self::assertSame(0.0, $xpath->evaluate("count(//select[@id='seofields-robots']/option[@selected])"));
    }

    public function testANumberIsShownAsText(): void
    {
        self::assertStringContainsString('value="2024"', $this->renderEditor('{"title":2024}', []));
    }

    /**
     * A length of 0 means no limit, not an input that accepts no text.
     */
    public function testALengthOfZeroSetsNoMaximum(): void
    {
        $this->config = ['title_length' => 0, 'description_length' => 0, 'keywords_length' => 255];
        $html = $this->renderEditor(null, []);

        self::assertStringNotContainsString('maxlength="0"', $html);
        self::assertStringNotContainsString('Limit the length to 0', $html);
        self::assertStringContainsString('maxlength="255"', $html);
    }

    /**
     * Bolt's theme helper prints every field type it does not know with `field.twigValue()`.
     */
    public function testStoredDataIsNoHtmlForAThemeThatPrintsAllFields(): void
    {
        $html = $this->renderTheme("{{ block('sub_fields', 'helpers/_fields.twig') }}");

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    /**
     * As the README shows it.
     */
    public function testAThemeCanLeaveTheFieldOut(): void
    {
        $html = $this->renderTheme("{% set exclude = ['seo'] %}{{ block('sub_fields', 'helpers/_fields.twig') }}");

        self::assertStringNotContainsString('script', $html);
    }

    private function renderTheme(string $template): string
    {
        $field = $this->field('{"title":"<script>alert(1)</script>"}');

        return $this->createTwig([])->createTemplate($template)->render([
            'record' => new class($field) {
                /** @var array<string, array<string, array<string, string>>> */
                public array $definition = ['fields' => ['seo' => ['slug' => 'seo']]];

                public function __construct(
                    private readonly SeoField $field
                ) {
                }

                public function hasField(string $name): bool
                {
                    return $name === 'seo';
                }

                public function field(string $name): SeoField
                {
                    return $this->field;
                }
            },
        ]);
    }

    /**
     * @param array<string, string> $query
     */
    private function renderEditor(?string $stored, array $query): string
    {
        return $this->createTwig($query)->render('@seo/seo.html.twig', [
            'field' => $this->field($stored),
            'record' => [
                'id' => $stored === null ? null : 1,
                'definition' => ['record_route' => 'record', 'singular_slug' => 'page'],
            ],
        ]);
    }

    /**
     * Bolt's own templates, with stubs for what needs a running Bolt.
     *
     * @param array<string, string> $query
     */
    private function createTwig(array $query): Environment
    {
        $bolt = \dirname(__DIR__, 2) . '/vendor/bolt/core/templates';
        $files = new FilesystemLoader([$bolt]);
        $files->addPath($bolt, 'bolt');
        $files->addPath(\dirname(__DIR__, 2) . '/templates', 'seo');
        $twig = new Environment(new ChainLoader([$files]));
        $twig->addExtension(new JsonExtension(new Serializer(), new Stopwatch()));
        $twig->addExtension(new PhpSyntaxExtension());
        $twig->addTokenParser(new SetcontentTokenParser());
        $twig->registerUndefinedFilterCallback(static fn (string $name): TwigFilter => new TwigFilter(
            $name,
            static fn (mixed $value = null): mixed => $name !== 'type' ? $value : ($value instanceof Field ? $value->getType() : \gettype($value))
        ));
        $extension = new SeoExtension(
            $this->createMock(ExtensionRegistry::class),
            $this->createMock(TranslatorInterface::class),
            $this->createMock(Config::class),
        );
        $twig->registerUndefinedFunctionCallback(fn (string $name): TwigFunction => new TwigFunction(
            $name,
            fn (mixed ...$arguments): mixed => match ($name) {
                '__' => strtr($arguments[0], $arguments[1] ?? []),
                'seoGetConfig' => $this->config,
                'seoValues' => $extension->seoValues($arguments[0]),
                'seoPreview' => [],
                default => '',
            },
            $name === '__' ? ['is_safe' => ['html']] : []
        ));

        $requests = new RequestStack();
        $requests->push(Request::create('/bolt/new/pages', 'GET', $query));
        $app = new AppVariable();
        $app->setRequestStack($requests);
        $twig->addGlobal('app', $app);

        return $twig;
    }

    private function field(?string $stored): SeoField
    {
        $field = new SeoField();
        $field->setName('seo');
        $field->setDefinition('seo', new FieldType(['type' => 'seo', 'label' => 'SEO']));
        $field->setDefaultLocale('en');
        if ($stored !== null) {
            $field->setValue($stored);
        }

        return $field;
    }
}
