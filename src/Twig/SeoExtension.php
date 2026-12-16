<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Twig;

use Appolo\BoltSeo\Extension;
use Appolo\BoltSeo\Seo\ConfigValue;
use Appolo\BoltSeo\Seo\ContentField;
use Bolt\Configuration\Config;
use Bolt\Configuration\Content\ContentType;
use Bolt\Entity\Content;
use Bolt\Entity\Field;
use Bolt\Extension\ExtensionInterface;
use Bolt\Extension\ExtensionRegistry;
use Bolt\Utils\Html;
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
            new TwigFunction('seoFieldValue', $this->seoFieldValue(...)),
            new TwigFunction('seoFieldDefinition', $this->seoFieldDefinition(...)),
            new TwigFunction('seoField', $this->seoField(...)),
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

    public function seoField(Content $content, string $field): ?string
    {
        $field = ContentField::getField($content, $this->fieldNames($field));

        if (! $field instanceof Field) {
            return null;
        }

        // Decode entities and collapse whitespace like Seo::cleanUp() does: the
        // snippet preview shows this text, and Twig escapes it again when it is
        // rendered. A decoded `&nbsp;` becomes a normal space, as on the live page;
        // inside an HTML attribute, Bolt's Vue editor would otherwise turn it back
        // into the literal text `&nbsp;`.
        $text = html_entity_decode(Html::trimText($field->__toString(), 300), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/\s+/u', ' ', $text) ?? $text;
    }

    public function seoFieldValue(Content $content, string $field): string
    {
        switch ($field) {
            case 'slug':
                $seoField = $this->seoField($content, 'slug');

                return $seoField ?: $this->translator->trans('default-title');
            case 'title':
                $seoField = $this->seoField($content, 'title');

                return $seoField ?: $this->translator->trans('Default title');
            case 'description':
                $description = '
                    Lorem ipsum dolor sit amet, consectetur adipiscing elit.
                    Sed cursus purus lacus, eget commodo quam finibus luctus. Aliquam odio nibh, commodo sit amet dui in.
                ';
                $seoField = $this->seoField($content, 'description');

                return $seoField ?: $description;
            case 'postfix':
                // Mirror Seo::postfixTitle() exactly so the admin preview matches the
                // live <title>: an empty separator falls back to `|` (not `-`), and an
                // empty postfix falls back to the sitename. When the resolved postfix
                // is empty (no postfix and no sitename) the separator is omitted too —
                // there is nothing to separate.
                $titlePostfix = $this->getExtensionConfig()->get('title_postfix');
                if ($titlePostfix !== false) {
                    // Like Seo::postfixTitle(): a postfix or sitename that is not text
                    // means no postfix.
                    $titlePostfix = ConfigValue::string(
                        $titlePostfix !== '' ? $titlePostfix : $this->config->get('general/sitename')
                    );

                    if ($titlePostfix === null || $titlePostfix === '') {
                        return '';
                    }

                    // A separator that is not text is left out, like in Seo::postfixTitle().
                    $titleSeparator = ConfigValue::string($this->getExtensionConfig()->get('title_separator'));
                    if ($titleSeparator === '') {
                        $titleSeparator = '|';
                    }

                    return " {$titleSeparator} {$titlePostfix}";
                }

                return '';
        }

        return '';
    }

    public function seoFieldDefinition(Content $content, string $field): ?ContentType
    {
        return ContentField::getFieldDefinition($content, $this->fieldNames($field));
    }

    /**
     * @return array<int, string>
     */
    private function fieldNames(string $field): array
    {
        return ConfigValue::fieldNames($this->getExtensionConfig()->get('fields'), $field);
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
