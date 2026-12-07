<?php

namespace App\Service;

use App\Embedding\Embedder;
use App\Repository\ArticleRepository;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Article search behind /articles?q= and /api/search: semantic and full-text,
 * merged by reciprocal rank fusion.
 *
 * - Semantic: the query is embedded by the local model and compared with every
 *   passage (App\Service\Chunker); an article scores its best passage, which
 *   becomes the snippet. Below MIN_SIMILARITY it is not a match.
 * - Full-text: every word must match, and when no article has them all, any word
 *   may. User input never reaches FTS5 syntax: it is reduced to words and each
 *   word is quoted.
 *
 * Without the model (or on any embedding error) the full-text list stands alone.
 */
final class ArticleSearch
{
    public const MAX_QUERY_LENGTH = 200;

    /**
     * Cosine floor for a semantic match with potion-base-8M, calibrated on the 16
     * articles of 2026-12: on-topic queries put the right article at 0.42-0.64
     * ("android keyboard" 0.61, "how web development changed" 0.64, "is ai
     * dangerous" 0.42) with related ones at 0.36-0.43, while the best passage
     * for an off-topic query stays at or under 0.27 ("tax return deadline" 0.27,
     * "chocolate cake recipe" 0.15). Static embeddings score lower than
     * transformer ones, so this is not a value to copy to another model.
     */
    public const MIN_SIMILARITY = 0.35;

    /**
     * The k of reciprocal rank fusion: 1 / (k + rank). 60 is the usual choice;
     * it keeps one list's top hit from drowning the other list.
     */
    private const RRF_K = 60;
    private const SNIPPET_CHARS = 240;

    public function __construct(
        private readonly ArticleRepository $repository,
        private readonly Embedder $embedder,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @return list<array{slug: string, title: string, description: ?string, tags: string, date: ?string, snippet: ?string}>
     */
    public function search(string $query, int $limit = 20): array
    {
        $query = mb_substr(trim($query), 0, self::MAX_QUERY_LENGTH);
        $words = $this->words($query);
        if ($words === []) {
            return [];
        }

        $scores = [];
        $rows = [];
        foreach ([$this->semantic($query, $limit), $this->fullText($words, $limit)] as $list) {
            foreach (array_values($list) as $rank => $row) {
                $slug = $row['slug'];
                $scores[$slug] = ($scores[$slug] ?? 0) + 1 / (self::RRF_K + $rank + 1);
                $rows[$slug] ??= $row;
            }
        }
        arsort($scores);

        return array_map(
            fn (string $slug) => $this->result($rows[$slug]),
            array_slice(array_keys($scores), 0, $limit),
        );
    }

    /**
     * Articles by their best passage, most similar first.
     */
    private function semantic(string $query, int $limit): array
    {
        try {
            $vector = $this->embedder->embed($query);
        } catch (\Throwable $e) {
            $this->logger->warning('Semantic search unavailable, using full-text only: {message}', ['message' => $e->getMessage()]);
            return [];
        }

        $best = [];
        $dimensions = count($vector);
        foreach ($this->repository->allChunks() as $chunk) {
            // A passage indexed by another model (before the next app:sync) cannot be compared.
            if (count($chunk['vector']) !== $dimensions) {
                continue;
            }
            $similarity = 0.0;
            foreach ($chunk['vector'] as $i => $value) {
                $similarity += $value * $vector[$i];
            }
            if ($similarity >= self::MIN_SIMILARITY && $similarity > ($best[$chunk['slug']]['similarity'] ?? -1)) {
                $best[$chunk['slug']] = $chunk + ['similarity' => $similarity, 'snippet' => $chunk['text']];
            }
        }
        uasort($best, fn (array $a, array $b) => $b['similarity'] <=> $a['similarity']);

        return array_slice($best, 0, $limit);
    }

    /**
     * @param list<string> $words
     */
    private function fullText(array $words, int $limit): array
    {
        $quoted = array_map(fn (string $word) => '"' . $word . '"', $words);
        $rows = $this->repository->searchFts(implode(' ', $quoted), $limit);
        if ($rows === [] && count($quoted) > 1) {
            $rows = $this->repository->searchFts(implode(' OR ', $quoted), $limit);
        }

        return $rows;
    }

    private function result(array $row): array
    {
        $snippet = $row['snippet'] ?? null;
        if ($snippet !== null && mb_strlen($snippet) > self::SNIPPET_CHARS) {
            $cut = mb_substr($snippet, 0, self::SNIPPET_CHARS);
            $snippet = rtrim(mb_substr($cut, 0, mb_strrpos($cut, ' ') ?: self::SNIPPET_CHARS), ' ,.;:') . '...';
        }

        return [
            'slug'        => $row['slug'],
            'title'       => $row['title'],
            'description' => $row['description'],
            'tags'        => $row['tags'],
            'date'        => $row['date'],
            'snippet'     => $snippet,
        ];
    }

    /**
     * Letters and digits only, the same split the FTS5 unicode61 tokenizer makes,
     * so a quoted word can never carry a quote, an operator or a column filter.
     *
     * @return list<string>
     */
    private function words(string $query): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $query, $matches);

        return array_values(array_unique(array_map('mb_strtolower', $matches[0])));
    }
}
