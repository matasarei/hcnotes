<?php

namespace App\Embedding;

use Normalizer;

/**
 * BERT uncased WordPiece, as the Hugging Face tokenizer.json of bge-base-en-v1.5
 * configures it: BertNormalizer (clean text, split CJK ideographs, strip accents,
 * lowercase), BertPreTokenizer (whitespace, punctuation) and greedy longest-match
 * WordPiece with "##" continuations. No special tokens are added.
 */
final class WordPieceTokenizer
{
    public const UNK = '[UNK]';
    private const MAX_WORD_CHARS = 100;

    /**
     * Unicode CJK ideograph blocks BERT puts spaces around.
     */
    private const CJK = '\x{4E00}-\x{9FFF}\x{3400}-\x{4DBF}\x{20000}-\x{2A6DF}\x{2A700}-\x{2B73F}'
        . '\x{2B740}-\x{2B81F}\x{2B820}-\x{2CEAF}\x{F900}-\x{FAFF}\x{2F800}-\x{2FA1F}';

    /**
     * @param array<string, int> $vocab token => id
     */
    public function __construct(private readonly array $vocab)
    {
    }

    /**
     * vocab.txt: one token per line, the line number (from 0) is the id.
     */
    public static function fromVocabFile(string $path): self
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new EmbedderUnavailable("Cannot read vocabulary {$path}");
        }
        if ($lines !== [] && end($lines) === '') {
            array_pop($lines);
        }

        return new self(array_flip($lines));
    }

    public function size(): int
    {
        return count($this->vocab);
    }

    /**
     * int(np.median(token lengths)), the factor Model2Vec cuts long text by.
     */
    public function medianTokenLength(): int
    {
        $lengths = array_map(fn ($token) => mb_strlen((string) $token, 'UTF-8'), array_keys($this->vocab));
        sort($lengths);
        $n = count($lengths);
        if ($n === 0) {
            return 0;
        }
        $middle = intdiv($n, 2);

        return (int) ($n % 2 === 1 ? $lengths[$middle] : ($lengths[$middle - 1] + $lengths[$middle]) / 2);
    }

    /**
     * Token ids with unknown tokens dropped, as Model2Vec does before pooling.
     *
     * @return list<int>
     */
    public function ids(string $text): array
    {
        $ids = [];
        foreach ($this->tokenize($text) as $token) {
            if ($token !== self::UNK) {
                $ids[] = $this->vocab[$token];
            }
        }

        return $ids;
    }

    /**
     * @return list<string>
     */
    public function tokenize(string $text): array
    {
        $tokens = [];
        foreach ($this->words($this->normalize($text)) as $word) {
            array_push($tokens, ...$this->wordPiece($word));
        }

        return $tokens;
    }

    private function normalize(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        // clean_text: drop NUL, U+FFFD and control/format chars (tabs and newlines
        // are whitespace), then every Unicode space becomes a plain space.
        $text = preg_replace('/\x{FFFD}|(?![\t\n\r])\p{C}/u', '', $text);
        $text = preg_replace('/[\t\n\r\x{0B}\f \x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]/u', ' ', $text);
        $text = preg_replace('/([' . self::CJK . '])/u', ' $1 ', $text);
        // strip_accents (on, because lowercase is on and it is unset): NFD, drop Mn.
        $text = preg_replace('/\p{Mn}/u', '', Normalizer::normalize($text, Normalizer::FORM_D));

        return mb_strtolower($text, 'UTF-8');
    }

    /**
     * Whitespace separates words; every punctuation char (ASCII punctuation or
     * Unicode P*) is a word of its own.
     *
     * @return list<string>
     */
    private function words(string $text): array
    {
        $words = [];
        foreach (explode(' ', $text) as $chunk) {
            if ($chunk === '') {
                continue;
            }
            $parts = preg_split('/([!-\/:-@\[-`{-~]|\p{P})/u', $chunk, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
            array_push($words, ...$parts);
        }

        return $words;
    }

    /**
     * @return list<string>
     */
    private function wordPiece(string $word): array
    {
        $chars = mb_str_split($word, 1, 'UTF-8');
        $length = count($chars);
        if ($length > self::MAX_WORD_CHARS) {
            return [self::UNK];
        }

        $pieces = [];
        $start = 0;
        while ($start < $length) {
            $piece = null;
            for ($end = $length; $end > $start; $end--) {
                $candidate = ($start > 0 ? '##' : '') . implode('', array_slice($chars, $start, $end - $start));
                if (isset($this->vocab[$candidate])) {
                    $piece = $candidate;
                    break;
                }
            }
            if ($piece === null) {
                return [self::UNK];
            }
            $pieces[] = $piece;
            $start = $end;
        }

        return $pieces;
    }
}
