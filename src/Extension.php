<?php

declare(strict_types=1);

namespace Appolo\BoltSeo;

use Appolo\BoltSeo\Seo\Seo;
use Appolo\BoltSeo\Widget\SeoInjectorWidget;
use Bolt\Extension\BaseExtension;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;

class Extension extends BaseExtension
{
    public function getName(): string
    {
        return 'Bolt Seo';
    }

    public function initialize(): void
    {
        $this->addTwigNamespace('seo');
        // This Injector Widget is used to insert CSS and JS for a field type
        // Therefore it is only inserted once even if you have multiple fields of this field type
        $this->addWidget(new SeoInjectorWidget());

        /** @var TranslatorInterface $translator */
        $translator = $this->getContainer()->get('translator');

        $seo = new Seo(
            $this->getTwig(),
            $this->getConfig(),
            $this->getBoltConfig(),
            $this->getRequest(),
            $translator,
            $this->getObjectManager()
        );
        $this->getTwig()->addGlobal('seo', $seo);
    }

    /**
     * Copies /assets/ to the assets folder in the project's public folder,
     * `public/assets/seo/` by default. Bolt calls it after every Composer install and update.
     */
    public function install(): void
    {
        $container = $this->getContainer();
        $projectDir = $container->getParameter('kernel.project_dir');
        $public = $container->getParameter('bolt.public_folder');

        if (! \is_string($projectDir) || ! \is_string($public)) {
            throw new RuntimeException('The "kernel.project_dir" and "bolt.public_folder" container parameters must be strings.');
        }

        $source = \dirname(__DIR__) . '/assets/';
        $destination = $projectDir . '/' . $public . '/assets/';

        $filesystem = new Filesystem();
        // A file that is newer than ours is replaced too: it is from the version before a downgrade.
        $filesystem->mirror($source, $destination, null, ['override' => true]);
    }
}
