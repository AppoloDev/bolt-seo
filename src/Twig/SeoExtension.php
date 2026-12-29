<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Twig;

use Appolo\BoltSeo\Extension;
use Appolo\BoltSeo\Seo\ConfigValue;
use Appolo\BoltSeo\Seo\ContentField;
use Appolo\BoltSeo\Seo\SiteDefaults;
use Bolt\Configuration\Config;
use Bolt\Entity\Content;
use Bolt\Extension\ExtensionInterface;
use Bolt\Extension\ExtensionRegistry;
use Illuminate\Support\Collection;
use RuntimeException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class SeoExtension extends AbstractExtension
{
    public function __construct(
        private readonly ExtensionRegistry $extensionRegistry,
        private readonly TranslatorInterface $translator,
        private readonly Config $config
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('seoGetConfig', $this->seoGetConfig(...)),
            new TwigFunction('seoValues', $this->seoValues(...)),
            new TwigFunction('seoPreview', $this->seoPreview(...)),
            new TwigFunction('seoDefaultRobots', $this->seoDefaultRobots(...)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function seoGetConfig(): array
    {
        return $this->getExtensionConfig()->toArray();
    }

    /**
     * The robots value Seo::robots() uses when neither an override nor the record
     * sets one.
     */
    public function seoDefaultRobots(): string
    {
        $default = ConfigValue::array($this->getExtensionConfig()->get('default'));
        $robots = ConfigValue::string($default['robots'] ?? null) ?? '';

        return $robots !== '' ? $robots : 'index, follow';
    }

    /**
     * The stored values for the inputs of the editor, read like the page reads them.
     *
     * @return array<string, string>
     */
    public function seoValues(mixed $value): array
    {
        $stored = ConfigValue::json($value);

        $values = [];
        foreach (['title', 'description', 'keywords', 'canonical', 'robots', 'og'] as $key) {
            $values[$key] = ConfigValue::string($stored[$key] ?? null) ?? '';
        }

        return $values;
    }

    /**
     * What seo.js needs to show the title and the description that the page will have: the record's
     * own fields in the order in which they are tried, and what is used when all are empty.
     *
     * @return array<string, array<string, mixed>>
     */
    public function seoPreview(Content $content): array
    {
        $config = $this->getExtensionConfig();
        $defaults = new SiteDefaults($config, $this->config);
        // A singleton is shown on the route of a listing, where the name of the content type is
        // the title.
        $definition = $content->getDefinition();
        $listing = $definition?->get('singleton') === true ? $definition : null;

        return [
            'title' => [
                'fields' => $this->previewFields($content, 'title'),
                'default' => $defaults->title($listing),
                'postfix' => $defaults->titlePostfix(),
                'postfixName' => $defaults->titlePostfixName(),
            ],
            'description' => [
                'fields' => $this->previewFields($content, 'description'),
                'default' => $defaults->description(),
                'length' => $defaults->length('description_length'),
            ],
            'slug' => [
                'fields' => $this->previewFields($content, 'slug'),
                'default' => $this->translator->trans('default-title'),
            ],
        ];
    }

    /**
     * @return list<array{input: string, text: string}>
     */
    private function previewFields(Content $content, string $key): array
    {
        $fields = [];
        foreach (ConfigValue::fieldNames($this->getExtensionConfig()->get('fields'), $key) as $name) {
            if ($content->hasField($name) || ContentField::isDefined($content, $name)) {
                $fields[] = [
                    'input' => "fields[{$name}]",
                    'text' => ContentField::text($content, $name),
                ];
            }
        }

        return $fields;
    }

    private function getExtension(): ExtensionInterface
    {
        $extension = $this->extensionRegistry->getExtension('Appolo\\BoltSeo');
        if ($extension === null) {
            throw new RuntimeException('The "Appolo\\BoltSeo" extension is not registered.');
        }

        return $extension;
    }

    /**
     * @return Collection<string, mixed>
     */
    private function getExtensionConfig(): Collection
    {
        /** @var Extension $extension */
        $extension = $this->getExtension();

        return $extension->getConfig();
    }
}
