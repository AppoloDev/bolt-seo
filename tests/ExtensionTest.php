<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Tests;

use Appolo\BoltSeo\Extension;
use Appolo\BoltSeo\Tests\Bolt\TaxonomyDatabase;
use Appolo\BoltSeo\Widget\SeoInjectorWidget;
use Bolt\Configuration\Config;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class ExtensionTest extends TestCase
{
    use TaxonomyDatabase;

    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/bolt-seo-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    /**
     * Bolt calls it after every Composer update, so another version's copy has to be replaced. After
     * a downgrade that copy is the newer file.
     */
    #[TestWith(['-1 year'])]
    #[TestWith(['+1 year'])]
    public function testInstallPutsTheAssetsWhereTheWidgetLinksThem(string $age): void
    {
        $script = $this->projectDir . '/web/assets/seo/seo.js';
        (new Filesystem())->dumpFile($script, 'old');
        touch($script, (int) strtotime($age));

        $extension = $this->createPartialMock(Extension::class, ['getContainer']);
        $extension->method('getContainer')->willReturn(new Container(new ParameterBag([
            'kernel.project_dir' => $this->projectDir,
            'bolt.public_folder' => 'web',
        ])));
        $extension->install();

        foreach (['seo.js', 'seo.css'] as $file) {
            self::assertFileEquals(\dirname(__DIR__) . '/assets/seo/' . $file, $this->projectDir . '/web/assets/seo/' . $file);
        }
    }

    public function testThemesGetTheSeoObject(): void
    {
        self::assertSame('<title>Fish &amp; chips</title> index, follow', $this->renderTheme(Request::create('/')));
    }

    /**
     * The object can look up which taxonomy terms exist.
     */
    public function testAMadeUpTaxonomyPageIsNotIndexed(): void
    {
        $request = Request::create('/tags/buy-pills');
        $request->attributes->add(['_route' => 'taxonomy', 'taxonomyslug' => 'tags', 'slug' => 'buy-pills']);

        self::assertSame('<title>Fish &amp; chips</title> noindex, follow', $this->renderTheme($request));
    }

    private function renderTheme(Request $request): string
    {
        $twig = new Environment(new ArrayLoader([
            'theme' => '<title>{{ seo.title() }}</title> {{ seo.robots() }}',
        ]));
        $boltConfig = $this->createMock(Config::class);
        $boltConfig->method('get')->willReturnMap([['general/sitename', null, 'Fish & chips']]);
        $container = new Container();
        $container->set('translator', $this->createMock(TranslatorInterface::class));

        $extension = $this->createPartialMock(Extension::class, [
            'addTwigNamespace', 'addWidget', 'getContainer', 'getTwig', 'getConfig', 'getBoltConfig', 'getRequest', 'getObjectManager',
        ]);
        $extension->expects(self::once())->method('addTwigNamespace')->with('seo');
        $extension->expects(self::once())->method('addWidget')->with(self::isInstanceOf(SeoInjectorWidget::class));
        $extension->method('getContainer')->willReturn($container);
        $extension->method('getTwig')->willReturn($twig);
        $extension->method('getConfig')->willReturn(new Collection());
        $extension->method('getBoltConfig')->willReturn($boltConfig);
        $extension->method('getRequest')->willReturn($request);
        $extension->method('getObjectManager')->willReturn($this->database());
        $extension->initialize();

        return $twig->render('theme');
    }
}
