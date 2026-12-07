<?php

namespace App\Service;

use App\Repository\ArticleRepository;

/**
 * Article search behind /articles?q= and /api/search.
 *
 * Full-text over title and plain-text body: every word must match, and when no
 * article has them all, any word may. User input never reaches FTS5 syntax: it
 * is reduced to words and each word is quoted.
 */
final class ArticleSearch
{
    public const MAX_QUERY_LENGTH = 200;

    public function __construct(private readonly ArticleRepository $repository)
    {
    }

    /**
     * @return list<array{slug: string, title: string, description: ?string, tags: string, date: ?string, snippet: ?string}>
     */
    public function search(string $query, int $limit = 20): array
    {
        $words = $this->words($query);
        if ($words === []) {
            return [];
        }

        $quoted = array_map(fn (string $word) => '"' . $word . '"', $words);
        $rows = $this->repository->searchFts(implode(' ', $quoted), $limit);
        if ($rows === [] && count($quoted) > 1) {
            $rows = $this->repository->searchFts(implode(' OR ', $quoted), $limit);
        }

        return array_map(fn (array $row) => $row + ['snippet' => null], $rows);
    }

    /**
     * Letters and digits only, the same split the FTS5 unicode61 tokenizer makes,
     * so a quoted word can never carry a quote, an operator or a column filter.
     *
     * @return list<string>
     */
    private function words(string $query): array
    {
        $query = mb_substr(trim($query), 0, self::MAX_QUERY_LENGTH);
        preg_match_all('/[\p{L}\p{N}]+/u', $query, $matches);

        return array_values(array_unique(array_map('mb_strtolower', $matches[0])));
    }
}
