<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Seo;

use Bolt\Entity\Content;
use Illuminate\Support\Collection;

class ContentField
{
    /**
     * The text of a field, or '' when the record does not have it.
     */
    public static function text(Content $content, string $name): string
    {
        return self::exists($content, $name) && $content->hasField($name)
            ? PlainText::fromHtml($content->getField($name)->__toString())
            : '';
    }

    /**
     * Whether the content type has a field with this name, so the editor has an input for it. A new
     * record has no fields yet.
     *
     * Bolt keeps the data of a field that was removed from the content type or renamed, and
     * `hasField()` still finds it. An editor can neither see nor change it, so it does not count.
     * Like in Bolt's `getFields()`, every stored field counts when the content type has none.
     */
    public static function exists(Content $content, string $name): bool
    {
        $fields = $content->getDefinition()?->get('fields');

        return $fields instanceof Collection && $fields->isNotEmpty()
            ? $fields->has($name)
            : $content->hasField($name);
    }
}
