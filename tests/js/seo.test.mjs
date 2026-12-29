/**
 * Behaviour tests for assets/seo/seo.js, the admin "Google snippet preview".
 *
 * The real script is evaluated in a jsdom page that mirrors the markup of
 * templates/seo.html.twig: the SEO inputs, the hidden JSON field, the snippet
 * container with its data attributes, and the record's own content fields that
 * `fields.title`, `fields.description` and `fields.slug` point to.
 *
 * Tests marked `todo` describe known bugs. They run and are reported, but do
 * not fail the suite until the linked issue is fixed.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { JSDOM } from 'jsdom';

const script = readFileSync(new URL('../../assets/seo/seo.js', import.meta.url), 'utf8');

const fixture = (name) => JSON.parse(readFileSync(new URL(`../fixtures/${name}.json`, import.meta.url), 'utf8'));

const ISSUE_14 = 'https://github.com/AppoloDev/bolt-seo/issues/14';

const EMPTY_SEO = { title: '', description: '', keywords: '', canonical: '', robots: '', og: '' };

async function mount({
    seo = {},
    // The value of the hidden field, when it is not an object like `seo`.
    stored = null,
    descriptionFields = [{ input: 'fields[body]', text: '' }],
    descriptionValue = '',
    descriptionLength = 0,
    titleValue = '',
    // A second field in the `fields.title` setting that has no input of its own.
    name = '',
    postfix = ' | Site',
    // The `maxlength` of the inputs. An input without a limit has none.
    titleLimit = 60,
    descriptionLimit = 158,
    // A project can have its own, older copy of the template.
    counts = true,
} = {}) {
    const dom = new JSDOM(`<!doctype html><body>
        <textarea name="fields[title]"></textarea>
        <textarea name="fields[body]"></textarea>
        <input name="fields[slug]">
        <input id="seofields-title" ${titleLimit ? `maxlength="${titleLimit}"` : ''}>
        <textarea id="seofields-description" ${descriptionLimit ? `maxlength="${descriptionLimit}"` : ''}></textarea>
        ${counts ? `
        <div id="seofields-title-count"><div class="seo_count_value"></div><div class="seo_count_full" hidden>With site name: <span></span></div></div>
        <div id="seofields-description-count"><div class="seo_count_value"></div></div>` : ''}
        <textarea id="seofields-keywords"></textarea>
        <input id="seofields-canonical">
        <select id="seofields-robots"><option value=""></option><option value="noindex, follow">noindex, follow</option></select>
        <input id="seofields-og">
        <div class="seo_snippet">
            <div class="url"><span class="url"></span></div>
            <div class="title"></div>
            <div class="description"></div>
        </div>
        <input type="hidden" name="fields[seo]">
    </body>`, { runScripts: 'outside-only' });

    const { window } = dom;
    const { document } = window;
    const storedSeo = { ...EMPTY_SEO, ...seo };

    Object.assign(document.querySelector('.seo_snippet').dataset, {
        baseUrl: 'https://example.test/page/REPLACE',
        seoField: 'fields[seo]',
        // What the Twig function seoPreview() returns.
        preview: JSON.stringify({
            title: {
                fields: [{ input: 'fields[title]', text: titleValue }, { input: 'fields[name]', text: name }],
                default: 'Site',
                postfix,
                postfixName: 'Site',
            },
            description: { fields: descriptionFields, default: 'Site description', length: descriptionLength },
            slug: { fields: [{ input: 'fields[slug]', text: 'record-slug' }], default: 'default-title' },
        }),
    });
    document.querySelector('[name="fields[seo]"]').value = stored ?? JSON.stringify(storedSeo);
    for (const key of Object.keys(EMPTY_SEO)) {
        document.querySelector(`#seofields-${key}`).value = storedSeo[key] ?? '';
    }
    document.querySelector('[name="fields[title]"]').value = titleValue;
    document.querySelector('[name="fields[body]"]').value = descriptionValue;
    document.querySelector('[name="fields[slug]"]').value = 'record-slug';

    // Evaluate the script while the document is still loading, then let jsdom
    // fire DOMContentLoaded itself, exactly like a browser.
    window.eval(script);
    await new Promise((resolve) => document.addEventListener('DOMContentLoaded', resolve));

    return {
        window,
        document,
        preview: {
            title: () => document.querySelector('.seo_snippet .title').textContent,
            description: () => document.querySelector('.seo_snippet .description').textContent,
            url: () => document.querySelector('.seo_snippet span.url').textContent,
        },
        // The number of characters under an input, and the class that gives it a color.
        count(key) {
            const value = document.querySelector(`#seofields-${key}-count .seo_count_value`);

            return [value.textContent, value.className.replace('seo_count_value', '').trim()];
        },
        // The length with the site name, or null when it is not shown.
        fullCount() {
            const full = document.querySelector('.seo_count_full');

            return full.hidden || full.style.visibility === 'hidden' ? null : full.textContent;
        },
        storedSeo: () => JSON.parse(document.querySelector('[name="fields[seo]"]').value),
        // A user typing, pasting or autofilling: the value changes and `input` fires.
        type(selector, value) {
            const element = document.querySelector(selector);
            element.value = value;
            element.dispatchEvent(new window.Event('input', { bubbles: true }));
        },
        // A rich-text editor (Redactor, Article, Bolt's HTML field) copying its
        // content into the hidden <textarea> from script: no event fires.
        editorWrites(value) {
            document.querySelector('[name="fields[body]"]').value = value;
        },
    };
}

// --- initial render ------------------------------------------------------------

test('shows what a page without any text gets: the site name without a postfix, and the site description', async () => {
    const page = await mount();

    assert.equal(page.preview.title(), 'Site');
    assert.equal(page.preview.description(), 'Site description');
    assert.equal(page.preview.url(), 'https://example.test/page/record-slug');
});

test('shows the stored SEO title and description instead of the defaults', async () => {
    const page = await mount({ seo: { title: 'SEO title', description: 'SEO description' } });

    assert.equal(page.preview.title(), 'SEO title | Site');
    assert.equal(page.preview.description(), 'SEO description');
});

// An import or an API write can store SEO data without every key, or with null.
for (const missing of [undefined, null]) {
    test(`shows the defaults when the stored ones are ${missing}`, async () => {
        const page = await mount({ seo: { title: missing, description: missing } });

        assert.equal(page.preview.title(), 'Site');
        assert.equal(page.preview.description(), 'Site description');
    });
}

// --- SEO inputs ------------------------------------------------------------------

test('typing an SEO title shows it with the postfix and persists it', async () => {
    const page = await mount({ titleValue: 'Record title' });

    page.type('#seofields-title', 'SEO title');

    assert.equal(page.preview.title(), 'SEO title | Site');
    assert.equal(page.storedSeo().title, 'SEO title');
});

test('typing an SEO description shows it and persists it', async () => {
    const page = await mount({ descriptionValue: 'Body text' });

    page.type('#seofields-description', 'SEO description');

    assert.equal(page.preview.description(), 'SEO description');
    assert.equal(page.storedSeo().description, 'SEO description');
});

test('strips HTML from SEO input values before showing and persisting them', async () => {
    const page = await mount();

    page.type('#seofields-description', 'My <b>SEO</b> description');

    assert.equal(page.preview.description(), 'My SEO description');
    assert.equal(page.storedSeo().description, 'My SEO description');
});

for (const key of ['keywords', 'canonical', 'og']) {
    test(`typing in the SEO ${key} input persists it`, async () => {
        const page = await mount();

        page.type(`#seofields-${key}`, `${key} value`);

        assert.equal(page.storedSeo()[key], `${key} value`);
    });
}

test('keeps a previously stored shortlink value, which has no input anymore', async () => {
    const page = await mount({ seo: { shortlink: 'https://example.test/s/1' } });

    page.type('#seofields-title', 'SEO title');

    assert.equal(page.storedSeo().shortlink, 'https://example.test/s/1');
});

test('changing the robots select persists it', async () => {
    const page = await mount();
    const robots = page.document.querySelector('#seofields-robots');

    robots.value = 'noindex, follow';
    robots.dispatchEvent(new page.window.Event('change', { bubbles: true }));

    assert.equal(page.storedSeo().robots, 'noindex, follow');
});

test('strips HTML from previously stored values on the next save', async () => {
    const page = await mount({ seo: { keywords: 'legacy <b>keywords</b>' } });

    page.type('#seofields-title', 'SEO title');

    assert.equal(page.storedSeo().keywords, 'legacy keywords');
});

// --- content fields used as fallbacks ------------------------------------------

test('follows typing in the title field while the SEO title is empty', async () => {
    const page = await mount();

    page.type('[name="fields[title]"]', 'Record title');

    assert.equal(page.preview.title(), 'Record title | Site');
});

test('follows typing in a plain-text description field while the SEO description is empty', async () => {
    const page = await mount();

    page.type('[name="fields[body]"]', 'Typed teaser');

    assert.equal(page.preview.description(), 'Typed teaser');
});

test('the SEO description wins over the description field', async () => {
    const page = await mount({ seo: { description: 'SEO description' } });

    page.type('[name="fields[body]"]', 'Typed teaser');

    assert.equal(page.preview.description(), 'SEO description');
});

test('clearing the SEO description shows the description field instead', async () => {
    const page = await mount({ seo: { description: 'SEO description' }, descriptionValue: 'Teaser text' });

    page.type('#seofields-description', '');

    assert.equal(page.preview.description(), 'Teaser text');
});

test('clearing the SEO description shows the default description when the description field is empty', async () => {
    const page = await mount({ seo: { description: 'SEO description' } });

    page.type('#seofields-description', '');

    assert.equal(page.preview.description(), 'Site description');
});

test('shows a rich-text description field as plain text, not as HTML markup', async () => {
    const page = await mount({ seo: { description: 'SEO description' }, descriptionValue: '<p>Intro with <strong>markup</strong></p>' });

    page.type('#seofields-description', '');

    assert.equal(page.preview.description(), 'Intro with markup');
});

test('decodes HTML entities from a rich-text description field', async () => {
    const page = await mount({ seo: { description: 'SEO description' }, descriptionValue: '<p>Fish&nbsp;and chips &amp; peas</p>' });

    page.type('#seofields-description', '');

    assert.equal(page.preview.description(), 'Fish and chips & peas');
});

test('shows the default description when the description field holds only empty editor markup', async () => {
    const page = await mount({ seo: { description: 'SEO description' }, descriptionValue: '<p><br></p>' });

    page.type('#seofields-description', '');

    assert.equal(page.preview.description(), 'Site description');
});

test('shows the title field as plain text', async () => {
    const page = await mount();

    page.type('[name="fields[title]"]', 'Fish &amp; <b>Chips</b>');

    assert.equal(page.preview.title(), 'Fish & Chips | Site');
});

test('does not store the stripped description field in the SEO data', async () => {
    const page = await mount({ descriptionValue: '<p>Body</p>' });

    page.type('#seofields-description', '');

    assert.equal(page.storedSeo().description, '');
});

test('works when no content field is mapped to the description', async () => {
    const page = await mount({ descriptionFields: [] });

    page.type('#seofields-description', 'SEO description');
    assert.equal(page.preview.description(), 'SEO description');

    page.type('#seofields-description', '');
    assert.equal(page.preview.description(), 'Site description');
});

test('typing in the slug field updates the preview URL', async () => {
    const page = await mount();

    page.type('[name="fields[slug]"]', 'new-slug');

    assert.equal(page.preview.url(), 'https://example.test/page/new-slug');
});

// --- the same text as on the page ----------------------------------------------

for (const { name, html, text } of fixture('plain-text')) {
    test(`shows a content field as the page does: ${name}`, async () => {
        const page = await mount();

        page.type('[name="fields[title]"]', html);
        page.type('[name="fields[body]"]', html);

        assert.equal(page.preview.title(), text === '' ? 'Site' : `${text} | Site`);
        assert.equal(page.preview.description(), text === '' ? 'Site description' : text);
    });
}

for (const { name, text, length, short } of fixture('shorten')) {
    test(`shortens the description as the page does: ${name}`, async () => {
        const page = await mount({ descriptionLength: length });

        page.type('#seofields-description', text);

        assert.equal(page.preview.description(), short);
        assert.equal(page.storedSeo().description, text);
    });
}

test('shows the next configured field when the first one is empty', async () => {
    const page = await mount({ titleValue: '', name: 'Real name' });
    assert.equal(page.preview.title(), 'Real name | Site');

    page.type('[name="fields[title]"]', 'Record title');
    assert.equal(page.preview.title(), 'Record title | Site');

    page.type('[name="fields[title]"]', '');
    assert.equal(page.preview.title(), 'Real name | Site');
});

test('keeps the text after a less-than sign when it stores a value', async () => {
    const page = await mount();

    page.type('#seofields-title', 'Is x<y?');

    assert.equal(page.storedSeo().title, 'Is x<y?');
});

// Seo.php reads such a value as "no SEO data", so an import can have left it there.
for (const stored of ['null', '5', '"text"', '["title"]']) {
    test(`stores edits when the stored value is ${stored}`, async () => {
        const page = await mount({ stored, titleValue: 'Record title' });
        assert.equal(page.preview.title(), 'Record title | Site');

        page.type('#seofields-title', 'SEO title');

        assert.equal(page.preview.title(), 'SEO title | Site');
        assert.deepEqual(page.storedSeo(), { title: 'SEO title' });
    });
}

// --- number of characters -----------------------------------------------------------

test('counts the characters of the stored title and description', async () => {
    const page = await mount({ seo: { title: 'SEO title', description: 'SEO description' } });

    assert.deepEqual(page.count('title'), ['9 / 60', '']);
    assert.deepEqual(page.count('description'), ['15 / 158', '']);
    assert.equal(page.fullCount(), 'With site name: 16');
});

test('shows the name of the site when hovering over the length with it', async () => {
    const page = await mount({ seo: { title: 'SEO title' } });

    assert.equal(page.document.querySelector('.seo_count_full').title, 'Site');
});

test('counts nothing for empty inputs, also when the record has its own texts', async () => {
    const page = await mount({ titleValue: 'Record title', descriptionValue: 'Record text' });

    assert.deepEqual(page.count('title'), ['0 / 60', '']);
    assert.deepEqual(page.count('description'), ['0 / 158', '']);
    assert.equal(page.fullCount(), null);
});

for (const [key, limit] of [['title', 60], ['description', 158]]) {
    test(`counts while typing the ${key}, and warns near the limit`, async () => {
        const page = await mount();
        const near = Math.ceil(limit * 0.9);

        for (const [length, state] of [[1, ''], [near - 1, ''], [near, 'is-near'], [limit, 'is-near'], [limit + 1, 'is-over'], [0, '']]) {
            page.type(`#seofields-${key}`, 'x'.repeat(length));

            assert.deepEqual(page.count(key), [`${length} / ${limit}`, state]);
        }
    });
}

test('counts without a limit', async () => {
    const page = await mount({ titleLimit: 0, descriptionLimit: 0 });

    page.type('#seofields-title', 'x'.repeat(500));
    page.type('#seofields-description', 'x'.repeat(500));

    assert.deepEqual(page.count('title'), ['500', '']);
    assert.deepEqual(page.count('description'), ['500', '']);
});

test('shows no length with the site name when nothing is added to the title', async () => {
    const page = await mount({ postfix: '', seo: { title: 'SEO title' } });

    assert.equal(page.fullCount(), null);
});

test('works with a template that has no counts', async () => {
    const page = await mount({ counts: false });

    page.type('#seofields-title', 'SEO title');

    assert.equal(page.preview.title(), 'SEO title | Site');
    assert.equal(page.storedSeo().title, 'SEO title');
});

// --- known bugs ------------------------------------------------------------------

test('follows a rich-text description field, which is written from script without an input event', { todo: ISSUE_14 }, async () => {
    const page = await mount({ descriptionValue: '<p>Original intro</p>' });

    page.editorWrites('<p>Edited intro</p>');

    assert.equal(page.preview.description(), 'Edited intro');
});
