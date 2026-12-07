<?php

namespace App\Service;

/**
 * Splits an article into passages for semantic search. Averaging a whole
 * 2,000-word article into one vector blurs it; a paragraph or two keeps one
 * topic, and the best passage doubles as the snippet on the results page.
 *
 * Chunk 0 is the title and description; the body follows in groups of
 * paragraphs of MIN_WORDS to MAX_WORDS, and a longer paragraph is cut at
 * MAX_WORDS.
 */
final class Chunker
{
    public const MIN_WORDS = 120;
    public const MAX_WORDS = 200;

    /**
     * Block elements whose end is a passage boundary.
     */
    private const BLOCK_END = '~</(?:p|li|h[1-6]|blockquote|pre|tr|div|figcaption|dd|dt)\s*>|<br\s*/?>~i';

    /**
     * @return list<string>
     */
    public function chunks(string $title, ?string $description, string $html): array
    {
        $chunks = [trim($description ?? '') === '' ? $title : $title . '. ' . trim($description)];

        $current = [];
        foreach (preg_split(self::BLOCK_END, $html) as $block) {
            $words = preg_split('/\s+/u', PlainText::fromHtml($block), -1, PREG_SPLIT_NO_EMPTY);
            if ($words === []) {
                continue;
            }

            if (count($words) > self::MAX_WORDS) {
                $this->flush($chunks, $current);
                foreach (array_chunk($words, self::MAX_WORDS) as $slice) {
                    $chunks[] = implode(' ', $slice);
                }
                continue;
            }

            if (count($current) + count($words) > self::MAX_WORDS) {
                $this->flush($chunks, $current);
            }
            array_push($current, ...$words);
            if (count($current) >= self::MIN_WORDS) {
                $this->flush($chunks, $current);
            }
        }
        $this->flush($chunks, $current);

        return $chunks;
    }

    private function flush(array &$chunks, array &$words): void
    {
        if ($words !== []) {
            $chunks[] = implode(' ', $words);
            $words = [];
        }
    }
}
