<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Seo;

use Bolt\Configuration\Config;
use Bolt\Configuration\Content\ContentType;
use Illuminate\Support\Collection;

/**
 * What the configuration adds to a page's own values, or puts in their place. The page and its
 * preview in the editor both read it here, so they agree.
 */
final readonly class SiteDefaults
{
    /**
     * @param Collection<string, mixed> $config
     */
    public function __construct(
        private Collection $config,
        private Config $boltConfig
    ) {
    }

    /**
     * A value of `default`, or '' when it is not set.
     */
    public function value(string $key): string
    {
        return ConfigValue::string(ConfigValue::array($this->config->get('default'))[$key] ?? null) ?? '';
    }

    /**
     * The whole title of a page that has none of its own.
     *
     * @param ContentType|null $listing the content type whose listing the page is
     */
    public function title(?ContentType $listing = null): string
    {
        if ($listing !== null) {
            return PlainText::fromHtml((ConfigValue::string($listing->get('name')) ?? '') . $this->titlePostfix());
        }

        $title = PlainText::fromHtml($this->value('title'));

        // Bolt's sitename and payoff are read like this extension's config: a number
        // (`sitename: 2024`) is text, and anything else that is not text is empty.
        return $title !== '' ? $title : PlainText::fromHtml($this->boltText('general/sitename'));
    }

    /**
     * The description of a page that has none of its own, not shortened yet.
     */
    public function description(): string
    {
        $description = PlainText::fromHtml($this->value('description'));

        return $description !== '' ? $description : PlainText::fromHtml($this->boltText('general/payoff'));
    }

    /**
     * What follows a page's own title, with the separator: ` | Acme`.
     */
    public function titlePostfix(): string
    {
        $postfix = $this->titlePostfixName();
        if ($postfix === '') {
            return '';
        }

        // A separator that is not text is left out, like a missing `title_separator`.
        $separator = $this->config->get('title_separator');
        $separator = PlainText::fromHtml($separator === '' ? '|' : ConfigValue::string($separator) ?? '');

        return $separator === '' ? " {$postfix}" : " {$separator} {$postfix}";
    }

    /**
     * The same without the separator: `Acme`. It is the name of the site, unless `title_postfix`
     * sets another text.
     */
    public function titlePostfixName(): string
    {
        $postfix = $this->config->get('title_postfix');

        // A postfix that is not text, like `true` or `false`, means no postfix.
        return PlainText::fromHtml($postfix === '' ? $this->boltText('general/sitename') : ConfigValue::string($postfix) ?? '');
    }

    /**
     * A `*_length` option. 0 means that there is no limit.
     *
     * Bolt copies the default config to config/extensions/ once and never merges it again, so
     * any key can be missing.
     */
    public function length(string $key): int
    {
        $value = $this->config->get($key);

        return is_numeric($value) ? max(0, (int) $value) : 0;
    }

    private function boltText(string $path): string
    {
        return ConfigValue::string($this->boltConfig->get($path)) ?? '';
    }
}
