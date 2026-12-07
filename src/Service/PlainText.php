<?php

namespace App\Service;

/**
 * The words of an article without its markup: what search indexes and embeds.
 */
final class PlainText
{
    public static function fromHtml(string $html): string
    {
        // A space before every block tag keeps "</p><p>" and "</li><li>" from
        // gluing the last word of one block to the first word of the next.
        // Inline tags (a, em, code...) get none: "<a>word</a>," stays "word,".
        $text = preg_replace(
            '~<(?=/?(?:p|li|ul|ol|h[1-6]|blockquote|pre|table|tr|td|th|div|br|hr|figure|figcaption|dl|dd|dt|section|article)\b)~i',
            ' <',
            $html,
        );
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
