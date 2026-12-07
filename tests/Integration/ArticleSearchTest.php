<?php

namespace App\Tests\Integration;

use App\Repository\ArticleRepository;
use App\Service\ArticleSearch;
use PHPUnit\Framework\TestCase;

class ArticleSearchTest extends TestCase
{
    private string $dbPath;
    private ArticleRepository $repo;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/aicmf_search_' . uniqid() . '.db';
        $this->repo = new ArticleRepository($this->dbPath);

        $this->repo->upsert(['slug' => 'php-tips', 'title' => 'PHP Tips', 'content' => '<p>Learn <strong>PHP</strong> effectively</p>', 'description' => 'php', 'tags' => 'php', 'date' => '2026-01-01']);
        $this->repo->upsert(['slug' => 'go-intro', 'title' => 'Intro to Go', 'content' => '<p>Learn Go effectively</p><p>Some <code>main()</code> here</p>', 'tags' => 'go', 'date' => '2026-01-02']);
    }

    protected function tearDown(): void
    {
        @unlink($this->dbPath);
    }

    private function search(string $query): array
    {
        return (new ArticleSearch($this->repo))->search($query);
    }

    public function testFindsArticlesByWordsInTitleAndBody(): void
    {
        $this->assertSame(['php-tips'], array_column($this->search('php'), 'slug'));
        $this->assertSame(['php-tips'], array_column($this->search('learn PHP'), 'slug'), 'All words must match when some article has them all');
    }

    public function testFallsBackToAnyWordWhenNoArticleHasThemAll(): void
    {
        $slugs = array_column($this->search('php golang go'), 'slug');
        sort($slugs);
        $this->assertSame(['go-intro', 'php-tips'], $slugs);
    }

    public function testMarkupIsNotSearchable(): void
    {
        $this->assertSame([], $this->search('strong'), 'An HTML tag name is not a word of the article');
        $this->assertSame([], $this->search('code'));
    }

    public function testResultsCarryTheFieldsTheTemplatesNeed(): void
    {
        $first = $this->search('php')[0];
        foreach (['slug', 'title', 'description', 'tags', 'date', 'snippet'] as $key) {
            $this->assertArrayHasKey($key, $first);
        }
    }

    /**
     * @dataProvider hostileQueries
     */
    public function testFts5SyntaxInTheQueryNeverThrows(string $query): void
    {
        $this->assertIsArray($this->search($query));
    }

    public static function hostileQueries(): iterable
    {
        foreach (['"', '"php', '*', 'php*', 'NEAR(', 'NEAR(php go)', '-php', 'AND', 'php OR', '(', ')', "'", 'title:php', '^php', '{php}', '', '   '] as $q) {
            yield $q === '' ? 'empty' : $q => [$q];
        }
    }

    public function testQueryIsCappedBeforeSearching(): void
    {
        $query = str_repeat('x ', ArticleSearch::MAX_QUERY_LENGTH) . 'php';
        $this->assertSame([], $this->search($query), 'Words past the length cap are ignored');
    }
}
