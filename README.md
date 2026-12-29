Bolt SEO extension
==================

The Bolt SEO extension is an extension to help you improve the search engine
indexing of your Bolt website in a number of ways. It does this by:

  - Allowing you to specify the SEO title, meta description and (optionally)
    meta keywords for your records, with a Google snippet preview in the editor.
  - Generating the `<title>`, and the meta, Open Graph and Twitter tags for
    your pages.
  - Setting the `<meta name="robots">` tag and `og:type` per record.
  - Overriding the URL used in `og:url` and `twitter:url`, if you really want to.
  - Setting defaults per route or content type listing, optionally per locale.

## Compatibility

This extension supports different Bolt CMS versions depending on the major release:

- **Bolt CMS 6** → Bolt SEO extension **v2.x**
- **Bolt CMS 5** → Bolt SEO extension **v1.x**

This README documents usage for **Bolt CMS 6**.

Installation
-----

```bash
composer require appolodev/bolt-seo
```

Updating
-----

```bash
composer update appolodev/bolt-seo -W
```

The `-W` option lets Composer update Twig as well, in case the new version of
the extension needs a newer one. Without it, Composer can keep the version you
have, without showing an error.

Setup
-----

To use this extension, you should add a field to your contenttypes, and add the
tags to the header of your HTML templates.

In your contenttypes, you should add a single `seo` field. The extension will
use this to store the data for the different fields that show in the backend
when editing a record. Simply add it to your fields like this:

```yaml
pages:
    name: Pages
    singular_name: Page
    fields:
        [..]
        seo:
            type: seo
            group: "SEO settings"
```

On a site with several languages, add `localize: true` to this field, like to your
other translated fields. Without it, Bolt stores one title and one description
for all languages:

```yaml
        seo:
            type: seo
            localize: true
            group: "SEO settings"
```

You can assign the fields their own tab, using the `group: 'SEO settings'`, to
keep them organised in the backend.

After you've done this, it will look like this in the Bolt backend:

![](screenshots/screenshot.png)

To add the SEO title and Meta tags to your HTML, edit your templates (the
'master' or 'header') to have the following:

```HTML
    <title>{{ seo.title() }}</title>
    {{ seo.metatags() }}
```

When you've done this, all pages that make use of these templates will
automatically have the correct `<title>` tag and the meta- and OG-tags.

If your theme prints all fields of a record with Bolt's `_fields.twig` helper, like
the `record.twig` of the skeleton theme, leave this field out. Otherwise its data is
shown as text on the page:

```twig
{% set exclude = ['seo'] %}
{{ block('sub_fields', 'helpers/_fields.twig') }}
```

### Using individual values

Besides `seo.metatags()`, the `seo` object has a method for each value, so you
can output them separately or use them in your own tags:

| Method              | Returns                                                 |
|---------------------|---------------------------------------------------------|
| `seo.title()`       | The page title, as used in `<title>`                    |
| `seo.description()` | The meta description                                    |
| `seo.keywords()`    | The meta keywords                                       |
| `seo.image()`       | The URL of the image for `og:image`, or an empty string |
| `seo.robots()`      | The value for `<meta name="robots">`                    |
| `seo.ogtype()`      | The value for `og:type`                                 |
| `seo.canonical()`   | The URL for `og:url` and `twitter:url`                  |

```twig
<meta name="description" content="{{ seo.description() }}">
<meta property="og:image" content="{{ seo.image() }}">
```

Each value comes from the first of these that is set:

  1. the `override_default` entry for the current route;
  2. the record's SEO field, for every value except `image`, which the SEO field
     doesn't store;
  3. the record's own fields, as configured under `fields`, but only for
     `title`, `description` and `image`. The first field that isn't empty is used;
  4. the `default` values in `appolo-boltseo.yaml`.

If none of them is set, the title falls back to Bolt's `sitename` and the
description to Bolt's `payoff`. `canonical` falls back to the URL Bolt uses for
`<link rel="canonical">`, `ogtype` to `website`, and `robots` to
`index, follow`. `image` falls back to the record's image as Bolt finds it, or
else stays empty. A path in an image field gets the host of the canonical URL, and
a complete URL is used as it is.

The values are plain text: HTML tags are removed and entities decoded. Escape them
if you print them in PHP; Twig does it for you.

A value left empty in the SEO field counts as not set. For the robots tag, that is
the "Site default" option in the dropdown, which shows the `default` value. An
`override_default` entry still wins over both.

On a content type listing, the title falls back to the name of the content
type instead of the `default` title. On a taxonomy page it is "Overview for …",
unless `override_default` sets one.

Bolt also shows a page for a taxonomy term that doesn't exist, like
`/tags/any-text`. Such a page gets the default title and `noindex, follow`, so that
nobody can put a text of their own in search results under your domain. A term
exists when it is an option in `taxonomy.yaml` or when a record has had it.

The search page, `/search`, gets `noindex, follow` too, because it shows whatever text
is in its URL. A `default` value for robots that contains `noindex` or `none` is used
as it is. To let search engines index the search page anyway, set this in
`appolo-boltseo.yaml`:

```yaml
override_default:
    search:
        robots: 'index, follow'
```

If crawlers put too much load on the search page, you can block it in `robots.txt`
instead. Search engines then no longer see the robots tag, so the URL alone can still
be listed.

In PHP, for example in your own Twig function, you don't create the `Seo` class
yourself. The same object is available as the `seo` Twig global:

```php
use Appolo\BoltSeo\Seo\Seo;
use Twig\Environment;
use Twig\TwigFunction;

public function getFunctions(): array
{
    return [
        new TwigFunction('my_description', $this->myDescription(...), ['needs_environment' => true]),
    ];
}

public function myDescription(Environment $twig): string
{
    /** @var Seo $seo */
    $seo = $twig->getGlobals()['seo'];

    return $seo->description();
}
```

### Configure the 'meta tags' output

By default, the output of the meta-tags is defined in the file
`vendor/appolodev/bolt-seo/templates/_metatags.html.twig`. If you'd like to
configure this output, you shouldn't edit this file directly. If you do,
changes will be overwritten on subsequent updates of this extension. Instead,
in `/config/extensions/appolo-boltseo.yaml` uncomment the following lines:

```yaml
templates:
    meta: _metatags.html.twig
```

Next, copy the file `_metatags.html.twig` to your theme folder, and the
extension will pick it up from there. The path is relative to your theme
folder, so to keep the file in a subfolder, include it in the path, for example
`meta: partials/seo/_metatags.html.twig`. The template receives the variables
`title`, `description`, `keywords`, `image`, `robots`, `ogtype` and `canonical`.

### Configuration

The first time the extension runs, Bolt copies its default configuration to
`config/extensions/appolo-boltseo.yaml`. Every option is documented in that
file, including:

  - the title separator and postfix, and the maximum lengths of the fields;
  - which of your content type fields are used as a fallback for the title,
    description and image;
  - the `default` values, used when a record doesn't set its own. The editor shows
    the default `ogtype` as the placeholder of the Open Graph Type field;
  - `override_default`, to set values per route or content type listing, with
    optional per-locale values.

Values are text. A number, like `title: 2024`, is used as text, and so is `0`.
`true`, `false` or a list where text is expected counts as not set, like an
empty string, so the next source in the order above is used. Under `fields`,
each entry is a list of field names tried in order; a single name, like
`title: headline`, also works. Bolt's own `sitename` and `payoff`, which the
title and description fall back to, are read the same way, and a
`title_postfix` that isn't text, like `true`, means no postfix.

`title_length` and `description_length` limit the inputs in the editor, and the
page shortens a longer description. `0` means no limit.

The meta keywords field in the editor is disabled by default. To enable it, set
`keywords_length` to a value above 0, for example `255`.

Bolt never updates this copy, also not when you update the extension. To see
options added in newer versions, compare your copy with
`vendor/appolodev/bolt-seo/config/config.yaml`.

**Note:** If you'd like to contribute, or have a good idea, feel free to open
an issue on the tracker at the [SEO Extension repository][gh] on GitHub.

[gh]: https://github.com/AppoloDev/bolt-seo/issues

### Contributors

* [AppoloDev](https://github.com/AppoloDev): author and maintainer of this extension
* [Tomáš Vondráček](https://github.com/Vondry): development for Bolt 6
* [Bob den Otter](https://github.com/bobdenotter): Thanks to him to allow me to use his original extension [Bolt SEO](https://github.com/bobdenotter/seo)
