<?php

declare(strict_types=1);

namespace Appolo\BoltSeo\Seo;

/**
 * Turns the value of a field into the text of a title or a meta tag.
 *
 * `plainText()` and `shorten()` in assets/seo/seo.js do the same for the preview in the editor.
 * The cases in tests/fixtures are checked against both.
 */
final class PlainText
{
    /**
     * Elements that start on a new line. Their tags separate words, the ones of `<b>` do not.
     */
    private const BLOCKS = 'address|article|aside|blockquote|br|dd|div|dl|dt|figcaption|figure|footer|h[1-6]|header|hr|li|main|nav|ol|p|pre|section|table|tbody|td|tfoot|th|thead|tr|ul';

    /**
     * Only what looks like a tag. strip_tags() also takes `<3` for one, and removes everything
     * that follows. The second half is for tags with a quote that is never closed.
     */
    private const TAG = '~<!--.*?-->|</?[a-z](?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+>|</?[a-z][^<>]*+>~is';

    /**
     * The result is text, not HTML: it can contain `<`, and has to be escaped.
     */
    public static function fromHtml(string $html): string
    {
        // preg_replace() returns null on malformed UTF-8 or a value that is too complex. That
        // must not take the page down, so the step is skipped then.
        $text = preg_replace('~<(?=/?(?:' . self::BLOCKS . ')\b)~i', ' <', $html) ?? $html;
        $text = preg_replace(self::TAG, '', $text) ?? strip_tags($text);
        // Rich-text fields store entities (`&nbsp;`, `&amp;`). The template would escape them
        // a second time.
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace(['/[\s\p{Cc}]+/u', '/^ | $/'], [' ', ''], $text) ?? $text;
    }

    /**
     * Cuts like Bolt's Html::trimText(), which can not be used here: it removes tags from text
     * that has none left, and with them everything after a `<`.
     *
     * @param int $length the number of characters, the ellipsis included; 0 or less is no limit
     */
    public static function shorten(string $text, int $length): string
    {
        if ($length <= 0 || mb_strlen($text) <= $length) {
            return $text;
        }

        $short = mb_substr($text, 0, $length - 1);
        $lastSpace = mb_strrpos($short, ' ');
        // Do not leave one or two letters of a word.
        if ($lastSpace !== false && mb_substr($text, $length - 1, 1) !== ' ' && mb_strlen($short) - $lastSpace < 3) {
            $short = mb_substr($short, 0, $lastSpace);
        }

        return $short . '…';
    }
}
