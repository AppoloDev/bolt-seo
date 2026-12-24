<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Widget;

use Bolt\Extension\BaseExtension;
use Bolt\Widget\BaseWidget;
use Bolt\Widget\Injector\RequestZone;
use Bolt\Widget\Injector\Target;
use Bolt\Widget\ResponseAwareInterface;
use Bolt\Widget\ResponseTrait;
use Bolt\Widget\TwigAwareInterface;

class SeoInjectorWidget extends BaseWidget implements TwigAwareInterface, ResponseAwareInterface
{
    use ResponseTrait;

    /**
     * Where Bolt shows the edit form. That includes the answer to a save that fails validation:
     * without the script, what is typed into the SEO inputs then would not be saved.
     */
    private const ROUTES = [
        'bolt_content_edit',
        'bolt_content_edit_post',
        'bolt_content_new',
        'bolt_content_duplicate',
        'bolt_content_duplicate_post',
    ];

    protected $name = 'Seo Injector Widget';
    protected $target = Target::AFTER_JS;
    protected $zone = RequestZone::BACKEND;
    protected $templateFolder = 'vendor/appolodev/bolt-seo/templates/';
    protected $template = '@seo/injector.html.twig';
    protected $priority = 200;

    /**
     * @param array<string, mixed> $params
     */
    public function run(array $params = []): ?string
    {
        // Without a Bolt extension to get the request from, inject nothing.
        $extension = $this->getExtension();
        if (! $extension instanceof BaseExtension) {
            return null;
        }

        if (! \in_array($extension->getRequest()->attributes->get('_route'), self::ROUTES, true) || $this->getResponse()->isRedirection()) {
            return null;
        }

        return parent::run($params + [
            'scriptVersion' => $this->version('seo.js'),
            'styleVersion' => $this->version('seo.css'),
        ]);
    }

    /**
     * Part of the URL, so a browser or a CDN never combines an old file with the current template.
     */
    private function version(string $file): string
    {
        return mb_substr((string) hash_file('xxh128', \dirname(__DIR__, 2) . '/assets/seo/' . $file), 0, 12);
    }
}
