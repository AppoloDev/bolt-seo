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
        return $content->hasField($name) ? PlainText::fromHtml($content->getField($name)->__toString()) : '';
    }

    /**
     * Whether the content type has a field with this name, so the editor has an input for it. A new
     * record has no fields yet.
     */
    public static function isDefined(Content $content, string $name): bool
    {
        $fields = $content->getDefinition()?->get('fields');

        return $fields instanceof Collection && $fields->has($name);
    }
}
