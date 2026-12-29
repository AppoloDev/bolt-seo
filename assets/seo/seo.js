// plainText() and shorten() do what src/Seo/PlainText.php does for the page. The cases in
// tests/fixtures are checked against both.
const BLOCK_TAGS = /<(?=\/?(?:address|article|aside|blockquote|br|dd|div|dl|dt|figcaption|figure|footer|h[1-6]|header|hr|li|main|nav|ol|p|pre|section|table|tbody|td|tfoot|th|thead|tr|ul)\b)/gi;
const TAGS = /<!--[\s\S]*?-->|<\/?[a-z](?:[^<>"']|"[^"]*"|'[^']*')*>|<\/?[a-z][^<>]*>/gi;

class SeoSnippet {
    constructor(container) {
        this.container = container;
        // The record's own fields, in the order in which they are tried, and what the page shows
        // when they are all empty. See SeoExtension::seoPreview().
        this.preview = JSON.parse(container.dataset.preview);
        this.targetElements = {
            url: document.querySelector('.seo_snippet span.url'),
            title: document.querySelector('.seo_snippet .title'),
            description: document.querySelector('.seo_snippet .description')
        };

        this.seoFieldsInputs = {
            title: document.querySelector('#seofields-title'),
            description: document.querySelector('#seofields-description'),
            keywords: document.querySelector('#seofields-keywords'),
            canonical: document.querySelector('#seofields-canonical'),
            robots: document.querySelector('#seofields-robots'),
            og: document.querySelector('#seofields-og'),
        }

        this.seoField = document.querySelector(`[name="${this.container.dataset.seoField}"]`);
        // An import can have stored `null`, a number or a list. The page ignores those as well.
        const stored = JSON.parse(this.seoField.value);
        this.seoData = stored !== null && typeof stored === 'object' && !Array.isArray(stored) ? stored : {};

        this.render();
        this.initEvents();
    }

    initEvents() {
        // Listen on `input` rather than `keyup` so the snippet preview and the
        // persisted JSON stay in sync for every way a value can change — not just
        // physical key presses, but also paste, browser autofill, and programmatic
        // updates (e.g. automated form filling), all of which fire `input` but not
        // `keyup`.
        Object.values(this.preview).forEach(({ fields }) => fields.forEach((field) => {
            field.element = document.querySelector(`[name="${field.input}"]`);
            if (field.element) {
                field.element.addEventListener('input', () => this.render());
            }
        }));

        Object.keys(this.seoFieldsInputs).forEach((key) => {
            // `robots` is a <select>; the rest are text inputs/areas. `change`
            // covers selects, `input` covers all text edits including paste/autofill.
            const eventName = key === 'robots' ? 'change' : 'input';

            this.seoFieldsInputs[key].addEventListener(eventName, () => {
                this.seoData[key] = this.stripHtml(this.seoFieldsInputs[key].value);
                this.persist();
                this.render();
            });
        })
    }

    render() {
        const { title, description, slug } = this.preview;

        // The postfix belongs to a title of the page's own. The default is a whole title.
        const ownTitle = this.plainText(this.seoFieldsInputs.title.value) || this.contentText(title);
        this.targetElements.title.textContent = ownTitle ? ownTitle + title.postfix : title.default;

        const ownDescription = this.plainText(this.seoFieldsInputs.description.value) || this.contentText(description);
        this.targetElements.description.textContent = this.shorten(ownDescription || description.default, description.length);

        this.targetElements.url.textContent = this.container.dataset.baseUrl
            .replace('REPLACE', () => this.contentText(slug) || slug.default);

        this.renderCount('title');
        this.renderCount('description');
    }

    // How much of the limit is used, counted like the browser counts for `maxlength`. A project's
    // own copy of the template can lack the element.
    renderCount(key) {
        const count = document.querySelector(`#seofields-${key}-count`);
        if (!count) {
            return;
        }

        const input = this.seoFieldsInputs[key];
        const { length } = input.value;
        // -1 when the input has no limit.
        const limit = input.maxLength;

        const value = count.querySelector('.seo_count_value');
        value.textContent = limit > 0 ? `${length} / ${limit}` : length;
        value.classList.toggle('is-near', limit > 0 && length >= limit * 0.9 && length <= limit);
        // Stored before the limit was lowered, or by an import.
        value.classList.toggle('is-over', limit > 0 && length > limit);

        // The limit does not include what the page adds to the title.
        const full = count.querySelector('.seo_count_full');
        if (full) {
            full.hidden = this.preview.title.postfix === '';
            full.title = this.preview.title.postfixName;
            // Keeps its place, so that the form doesn't move at the first character.
            full.style.visibility = this.plainText(input.value) === '' ? 'hidden' : 'visible';
            full.querySelector('span').textContent = this.targetElements.title.textContent.length;
        }
    }

    // The first of the record's fields that has a text. A field without an input in the form
    // keeps the text that the server read.
    contentText({ fields }) {
        for (const { element, text } of fields) {
            const value = element ? this.plainText(element.value) : text;
            if (value) {
                return value;
            }
        }

        return '';
    }

    // Strips HTML from every field on save (not just the edited one), so legacy
    // values stored before this sanitization existed are also cleaned and never
    // re-persisted with HTML.
    persist() {
        const clean = {};
        Object.keys(this.seoData).forEach((key) => {
            clean[key] = typeof this.seoData[key] === 'string'
                ? this.stripHtml(this.seoData[key])
                : this.seoData[key];
        });
        this.seoField.value = JSON.stringify(clean);
    }

    // Removes all HTML tags from a value (and decodes entities) using an inert
    // document, so stored SEO data stays plain text. DOMParser does not execute
    // scripts or load resources, unlike assigning to a detached element's innerHTML.
    // It would drop the end of `x<y`, so what is no tag is encoded first.
    stripHtml(value) {
        const text = value.replace(TAGS, '').replace(/</g, '&lt;');

        return new DOMParser().parseFromString(text, 'text/html').body.textContent || '';
    }

    // The text of a value on one line. The tag of a paragraph or a line break separates words.
    plainText(value) {
        return this.stripHtml(value.replace(BLOCK_TAGS, ' <')).replace(/[\s\p{Cc}]+/gu, ' ').trim();
    }

    // Cuts at `length` characters, the ellipsis included, without leaving one or two letters of a
    // word. 0 means no limit.
    shorten(text, length) {
        const characters = [...text];
        if (length <= 0 || characters.length <= length) {
            return text;
        }

        const short = characters.slice(0, length - 1);
        const lastSpace = short.lastIndexOf(' ');
        if (lastSpace !== -1 && characters[length - 1] !== ' ' && short.length - lastSpace < 3) {
            short.length = lastSpace;
        }

        return short.join('') + '…';
    }
}

document.addEventListener("DOMContentLoaded", (event) => {
    const seoSnippet = document.querySelector('.seo_snippet');
    if (seoSnippet) {
        new SeoSnippet(seoSnippet);
    }
});
