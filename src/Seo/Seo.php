<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Seo;

use Bolt\Configuration\Config;
use Bolt\Configuration\Content\ContentType;
use Bolt\Entity\Content;
use Bolt\Entity\Taxonomy;
use Bolt\Twig\ContentExtension;
use Bolt\Twig\HtmlExtension;
use Doctrine\ORM\EntityManagerInterface;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Markup;

/**
 * Priority:
 *  1. Override default
 *  2. Seo fields
 *  3. Content fields / ContentTypeSlug for listing && taxonomies
 *  4. Default title && payoff
 */
class Seo
{
    protected string $templateMetas = '@seo/_metatags.html.twig';
    protected ?Content $record = null;
    protected ?ContentType $contentType = null;
    protected ?string $routeType;

    /** @var array<mixed>|null */
    protected ?array $defaultsOverride = null;

    /** @var array<mixed> */
    protected array $seoData = [];

    /** The route without the suffix that Bolt gives to the localized one, like `listing_locale`. */
    private readonly string $baseRoute;

    private readonly SiteDefaults $defaults;

    /** @var array<string, string> the record's fields as plain text, by name */
    private array $fieldTexts = [];

    private ?bool $isUnknownTerm = null;

    /**
     * @param Collection<string, mixed> $config
     * @param EntityManagerInterface|null $entityManager without it, every taxonomy term is taken for a real one
     */
    public function __construct(
        private readonly Environment $twig,
        private readonly Collection $config,
        private readonly Config $boltConfig,
        private readonly Request $request,
        private readonly TranslatorInterface $translator,
        private readonly ?EntityManagerInterface $entityManager = null
    ) {
        // `templates.meta` must be a template name; anything else keeps the default.
        $templateMetas = ConfigValue::string(ConfigValue::array($this->config->get('templates'))['meta'] ?? null);
        if ($templateMetas !== null && $templateMetas !== '') {
            $this->templateMetas = $templateMetas;
        }

        // A `_route` that is not text is treated as no route, like a 404 page.
        $routeType = $this->request->attributes->get('_route');
        $this->routeType = is_string($routeType) ? $routeType : null;
        $this->baseRoute = (string) preg_replace('/_locale$/', '', $this->routeType ?? '');
        $this->defaults = new SiteDefaults($config, $boltConfig);
    }

    public function initialize(): void
    {
        // Every value is a route parameter. Without a content type slug there is no content type
        // to name the page after.
        $slug = $this->baseRoute === 'listing' ? $this->request->attributes->get('contentTypeSlug') : null;
        $slug = is_string($slug) ? $slug : null;

        if (! $this->defaultsOverride) {
            $overrides = ConfigValue::array($this->config->get('override_default'));
            // The first key that exists counts: the exact route, the content type slug of a
            // listing, and the route without `_locale`, so that one `homepage` entry (with an
            // optional `locales:` block) covers the default and the localized pages.
            foreach (array_filter([$this->routeType ?? '', $slug, $this->baseRoute], is_string(...)) as $key) {
                if (isset($overrides[$key])) {
                    // An entry that is not a map (e.g. `homepage: 'Home'`) sets nothing.
                    $this->defaultsOverride = $this->resolveLocaleOverride(ConfigValue::array($overrides[$key]));
                    break;
                }
            }
        }

        if ($slug !== null) {
            $this->contentType ??= $this->boltConfig->getContentType($slug);
        }

        // Also on a listing: Bolt serves a singleton on that route. It renders one record and has a
        // `record` global, just like a detail page. A real listing has `records`, so it keeps the
        // name of the content type.
        $this->loadRecordSeoFromTwig();
    }

    private function loadRecordSeoFromTwig(): void
    {
        if ($this->record instanceof Content) {
            return;
        }

        // A theme or another extension can set a `record` global that is not a
        // Content entity; it has no SEO data to offer, so ignore it.
        $record = $this->twig->getGlobals()['record'] ?? null;
        if (! $record instanceof Content) {
            return;
        }

        $this->record = $record;
        $this->seoData = $record->hasField('seo') ? ConfigValue::json($record->getField('seo')->__toString()) : [];
    }

    public function title(): string
    {
        $this->initialize();

        $title = PlainText::fromHtml($this->overrideValue('title'));

        if ($title === '' && $this->baseRoute === 'taxonomy' && ! $this->isUnknownTerm()) {
            $title = PlainText::fromHtml($this->translator->trans('general.phrase.overview-for', [
                '%slug%' => $this->request->attributes->get('slug'),
            ]));
        }

        if ($title === '') {
            $title = PlainText::fromHtml($this->seoValue('title'));
        }

        if ($title === '') {
            $title = $this->fieldText('title');
        }

        return $title !== ''
            ? $title . $this->defaults->titlePostfix()
            : $this->defaults->title($this->contentType);
    }

    public function description(): string
    {
        $this->initialize();

        $description = PlainText::fromHtml($this->overrideValue('description'));

        if ($description === '') {
            $description = PlainText::fromHtml($this->seoValue('description'));
        }

        if ($description === '') {
            $description = $this->fieldText('description');
        }

        if ($description === '') {
            $description = $this->defaults->description();
        }

        return PlainText::shorten($description, $this->defaults->length('description_length'));
    }

    public function keywords(): string
    {
        $this->initialize();

        $keywords = PlainText::fromHtml($this->overrideValue('keywords'));

        if ($keywords === '') {
            $keywords = PlainText::fromHtml($this->seoValue('keywords'));
        }

        if ($keywords === '') {
            $keywords = PlainText::fromHtml($this->defaults->value('keywords'));
        }

        return PlainText::shorten($keywords, $this->defaults->length('keywords_length'));
    }

    public function ogtype(): string
    {
        $this->initialize();

        $ogtype = $this->overrideValue('ogtype');
        if ($ogtype !== '') {
            return $ogtype;
        }

        $ogtype = $this->seoValue('og');
        if ($ogtype !== '') {
            return PlainText::fromHtml($ogtype);
        }

        $ogtype = $this->defaults->value('ogtype');
        if ($ogtype !== '') {
            return PlainText::fromHtml($ogtype);
        }

        return 'website';
    }

    public function robots(): string
    {
        $this->initialize();

        $robots = $this->overrideValue('robots');
        if ($robots !== '') {
            return $robots;
        }

        $robots = $this->seoValue('robots');
        if ($robots !== '') {
            return PlainText::fromHtml($robots);
        }

        $robots = $this->defaults->value('robots');
        // Whoever links to a search page chooses the text on it, like that of a made-up term. A
        // default that already keeps pages out of search engines stays as it is.
        if (($this->baseRoute === 'search' || $this->isUnknownTerm()) && preg_match('/\b(?:noindex|none)\b/i', $robots) !== 1) {
            return 'noindex, follow';
        }

        if ($robots !== '') {
            return PlainText::fromHtml($robots);
        }
        return 'index, follow';
    }

    public function image(): string
    {
        $this->initialize();

        $image = $this->overrideValue('image');
        if ($image !== '') {
            return $image;
        }

        $image = $this->fieldText('image');
        if ($image !== '') {
            return $this->absoluteUrl($image);
        }

        $image = $this->defaults->value('image');
        if ($image !== '') {
            return PlainText::fromHtml($image);
        }

        // The first image that Bolt finds in the record. `record.extras.image` is the same one,
        // but it also builds the title, the excerpt and all links of the record.
        if ($this->record instanceof Content && $this->twig->hasExtension(ContentExtension::class)) {
            $image = $this->twig->getExtension(ContentExtension::class)->getImage($this->record, true);

            // Not its `url`: that has the scheme and the port of the request.
            $path = is_array($image) ? ConfigValue::string($image['path'] ?? null) ?? '' : '';

            return $path !== '' ? $this->absoluteUrl($path) : '';
        }

        return '';
    }

    public function canonical(): string
    {
        $this->initialize();

        $canonical = $this->overrideValue('canonical');
        if ($canonical !== '') {
            return $canonical;
        }

        $canonical = $this->seoValue('canonical');
        if ($canonical !== '') {
            return PlainText::fromHtml($canonical);
        }

        $canonical = $this->defaults->value('canonical');
        if ($canonical !== '') {
            return PlainText::fromHtml($canonical);
        }

        return $this->boltCanonical() ?? $this->request->getUri();
    }

    /**
     * The URL in Bolt's <link rel="canonical">, which honours `general/canonical` and
     * `remove_default_locale_on_canonical` and drops the query string. Bolt's Canonical service is
     * private, so it is reached through its public `canonical()` Twig function. It returns null
     * when no route has matched.
     */
    private function boltCanonical(): ?string
    {
        return $this->twig->hasExtension(HtmlExtension::class)
            ? $this->twig->getExtension(HtmlExtension::class)->canonical()
            : null;
    }

    /**
     * Puts the host of the canonical URL in front of a path. The one of the request can be another
     * name of the site, or `http` behind a proxy.
     */
    private function absoluteUrl(string $url): string
    {
        if (preg_match('~^(?:https?:)?//~i', $url) === 1) {
            return $url;
        }

        $isCanonical = preg_match('~^https?://[^/?#]+~i', $this->boltCanonical() ?? '', $match) === 1;

        return ($isCanonical ? $match[0] : $this->request->getSchemeAndHttpHost()) . (str_starts_with($url, '/') ? '' : '/') . $url;
    }

    /**
     * Whether this is the page of a taxonomy term that nobody made. Bolt answers any slug in such a
     * URL with an empty listing instead of a 404, so its text comes from the visitor: it must not
     * become the title of a page that search engines may index.
     */
    private function isUnknownTerm(): bool
    {
        return $this->isUnknownTerm ??= $this->baseRoute === 'taxonomy' && ! $this->termExists();
    }

    /**
     * A term is an option in taxonomy.yaml, or one that an editor gave to a record, like a tag.
     */
    private function termExists(): bool
    {
        $type = $this->request->attributes->get('taxonomyslug');
        $slug = $this->request->attributes->get('slug');
        if ($this->entityManager === null || ! is_string($type) || ! is_string($slug)) {
            return true;
        }

        // The URL can have the singular slug. Bolt stores the plural one.
        $taxonomy = $this->boltConfig->getTaxonomy($type);
        $options = $taxonomy?->get('options');
        if ($options instanceof Collection && $options->has($slug)) {
            return true;
        }

        // A plain query: counting with the entity's repository takes several times as long.
        return $this->entityManager->getConnection()->createQueryBuilder()
            ->select('1')
            ->from($this->entityManager->getClassMetadata(Taxonomy::class)->getTableName())
            ->where('type = :type', 'slug = :slug')
            ->setParameter('type', ConfigValue::string($taxonomy?->get('slug')) ?? $type)
            ->setParameter('slug', $slug)
            ->setMaxResults(1)
            ->fetchOne() !== false;
    }

    public function metatags(): Markup
    {
        $this->initialize();

        $vars = [
            'title' => $this->title(),
            'description' => $this->description(),
            'keywords' => $this->keywords(),
            'image' => $this->image(),
            'robots' => $this->robots(),
            'ogtype' => $this->ogtype(),
            'canonical' => $this->canonical(),
        ];

        $html = $this->twig->render($this->templateMetas, $vars);
        return new Markup($html, 'UTF-8');
    }

    /**
     * Merge an optional per-locale override (`locales: { en: { ... } }`) over the
     * base override for the current request locale. Locale values win; anything not
     * set for the locale falls back to the base values.
     *
     * @param array<mixed> $override
     * @return array<mixed>
     */
    private function resolveLocaleOverride(array $override): array
    {
        if (! isset($override['locales']) || ! is_array($override['locales'])) {
            return $override;
        }

        $locale = $this->request->getLocale();
        $localeOverride = $override['locales'][$locale] ?? [];
        unset($override['locales']);

        return array_merge($override, is_array($localeOverride) ? $localeOverride : []);
    }

    /*
     * The three sources of a meta value, read with the rules of ConfigValue: ''
     * means "not set here, try the next source".
     */

    private function overrideValue(string $key): string
    {
        return ConfigValue::string($this->defaultsOverride[$key] ?? null) ?? '';
    }

    private function seoValue(string $key): string
    {
        return ConfigValue::string($this->seoData[$key] ?? null) ?? '';
    }

    /**
     * The first of the fields configured for this value that has a text. Rendering a field can be
     * expensive (`allow_twig`), so it is done once.
     */
    private function fieldText(string $key): string
    {
        if ($this->record === null) {
            return '';
        }

        foreach (ConfigValue::fieldNames($this->config->get('fields'), $key) as $name) {
            $text = $this->fieldTexts[$name] ??= ContentField::text($this->record, $name);
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }
}
