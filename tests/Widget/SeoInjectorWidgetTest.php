<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests\Widget;

use Appolo\BoltSeo\Widget\SeoInjectorWidget;
use Bolt\Extension\BaseExtension;
use Bolt\Extension\ExtensionInterface;
use Bolt\Widget\ResponseAwareInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * The widget injects the SEO field's CSS and JS only when a record's edit form is
 * shown. These tests cover the cases where it injects nothing.
 */
class SeoInjectorWidgetTest extends TestCase
{
    /** A project that has this package in its vendor folder. */
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/bolt-seo-' . bin2hex(random_bytes(6));
        (new Filesystem())->symlink(\dirname(__DIR__, 2), $this->projectDir . '/vendor/appolodev/bolt-seo');
    }

    protected function tearDown(): void
    {
        // The link first, so nothing follows it.
        unlink($this->projectDir . '/vendor/appolodev/bolt-seo');
        (new Filesystem())->remove($this->projectDir);
    }

    /**
     * Without a Bolt extension to get the request from, inject nothing. Calling
     * getRequest() on it used to be an Error.
     */
    public function testInjectsNothingWithoutABoltExtension(): void
    {
        $widget = new SeoInjectorWidget();
        $widget->injectExtension($this->createMock(ExtensionInterface::class));

        self::assertNull($widget->run());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function requestProvider(): array
    {
        return [
            'other route' => ['bolt_dashboard', 'GET'],
            'record deleted' => ['bolt_content_delete', 'POST'],
        ];
    }

    #[DataProvider('requestProvider')]
    public function testInjectsNothingOutsideTheEditForm(string $route, string $method): void
    {
        $request = Request::create('/bolt/edit/1', $method);
        $request->attributes->set('_route', $route);

        $extension = $this->createMock(BaseExtension::class);
        $extension->method('getRequest')->willReturn($request);

        $widget = new SeoInjectorWidget();
        $widget->injectExtension($extension);

        self::assertNull($widget->run());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function editFormProvider(): iterable
    {
        yield 'edit' => ['bolt_content_edit', 'GET'];
        yield 'new' => ['bolt_content_new', 'GET'];
        yield 'duplicate' => ['bolt_content_duplicate', 'GET'];
        // Bolt answers a save that fails validation with the form, not with a redirect.
        yield 'edit, not valid' => ['bolt_content_edit_post', 'POST'];
        yield 'new, not valid' => ['bolt_content_new', 'POST'];
        yield 'duplicate, not valid' => ['bolt_content_duplicate_post', 'POST'];
    }

    /**
     * Without the script, what an editor types into the SEO inputs is not saved.
     */
    #[DataProvider('editFormProvider')]
    public function testInjectsTheScriptWhereverTheEditFormIsShown(string $route, string $method): void
    {
        $html = $this->inject($route, $method);

        self::assertStringContainsString('/assets/seo/seo.js?v=', (string) $html);
        self::assertStringContainsString('/assets/seo/seo.css?v=', (string) $html);
    }

    public function testInjectsNothingIntoTheRedirectAfterASave(): void
    {
        self::assertNull($this->inject('bolt_content_edit_post', 'POST', new RedirectResponse('/bolt/edit/1')));
    }

    /**
     * The script and the template change together, so a cached old script must not be used with a
     * new template.
     */
    public function testUrlsChangeWithTheFiles(): void
    {
        $html = (string) $this->inject('bolt_content_edit', 'GET');

        foreach (['seo.js', 'seo.css'] as $file) {
            self::assertSame(1, preg_match('~' . preg_quote($file, '~') . '\?v=([0-9a-f]{8,})"~', $html, $match), $html);
            self::assertStringStartsWith($match[1], (string) hash_file('xxh128', \dirname(__DIR__, 2) . '/assets/seo/' . $file));
        }
    }

    private function inject(string $route, string $method, Response $response = new Response()): ?string
    {
        $request = Request::create('/bolt/edit/1', $method);
        $request->attributes->set('_route', $route);

        $files = new FilesystemLoader([], $this->projectDir);
        $files->addPath(\dirname(__DIR__, 2) . '/templates', 'seo');
        $twig = new Environment(new ChainLoader([$files]));
        $twig->addFunction(new TwigFunction('asset', static fn (string $path, string $package): string => '/' . $path));

        $extension = $this->createMock(BaseExtension::class);
        $extension->method('getRequest')->willReturn($request);
        $extension->method('getTwig')->willReturn($twig);

        $widget = new SeoInjectorWidget();
        $widget->injectExtension($extension);
        $widget->setTwig($twig);
        // Bolt sets the response on widgets that ask for it.
        if ($widget instanceof ResponseAwareInterface) {
            $widget->setResponse($response);
        }

        return $widget();
    }
}
