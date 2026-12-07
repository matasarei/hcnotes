<?php

namespace App\Service;

/**
 * The words of an article without its markup: what search indexes and embeds.
 */
final class PlainText
{
    public static function fromHtml(string $html): string
    {
        // A space before every tag keeps "</p><p>" and "</li><li>" from gluing
        // the last word of one block to the first word of the next.
        $text = strip_tags(str_replace('<', ' <', $html));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
