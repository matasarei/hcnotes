<?php

namespace App\Tests\Integration;

use App\Embedding\Embedder;
use App\Repository\ArticleRepository;
use App\Service\ArticleSearch;
use App\Tests\Fixtures\FakeEmbedder;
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

    /**
     * Full-text only: the embedder is unavailable, as on a host without the model.
     */
    private function search(string $query, ?Embedder $embedder = null): array
    {
        return (new ArticleSearch($this->repo, $embedder ?? FakeEmbedder::unavailable()))->search($query);
    }

    /**
     * Two articles whose words don't overlap a "vegetables" query, but whose
     * meaning does (axis 0), and one about fruit (axis 1).
     */
    private function withChunks(FakeEmbedder $embedder): void
    {
        $this->repo->upsert(['slug' => 'garden', 'title' => 'My Garden', 'content' => '<p>Growing tomatoes</p>', 'date' => '2026-02-01']);
        $this->repo->upsert(['slug' => 'orchard', 'title' => 'Orchard', 'content' => '<p>Apples and vegetables</p>', 'date' => '2026-02-02']);
        $this->repo->upsert(['slug' => 'fruit', 'title' => 'Fruit', 'content' => '<p>Apples</p>', 'date' => '2026-02-03']);

        foreach (['garden' => ['My Garden', 'Growing tomatoes'], 'orchard' => ['Orchard', 'Apples and vegetables'], 'fruit' => ['Fruit', 'Apples']] as $slug => $texts) {
            $this->repo->replaceChunks($slug, array_map(fn ($t) => ['text' => $t, 'vector' => $embedder->embed($t)], $texts));
        }
    }

    private function topicEmbedder(): FakeEmbedder
    {
        return new FakeEmbedder(['tomatoes' => 0, 'vegetables' => 0, 'apples' => 1, 'growing' => 2]);
    }

    public function testFindsArticlesByMeaningWithTheMatchedPassage(): void
    {
        $embedder = $this->topicEmbedder();
        $this->withChunks($embedder);

        $results = $this->search('tomatoes', $embedder);
        $bySlug = array_column($results, null, 'slug');

        $this->assertArrayHasKey('garden', $bySlug);
        $this->assertSame('Growing tomatoes', $bySlug['garden']['snippet'], 'The best-matching passage is the snippet');
        $this->assertArrayHasKey('orchard', $bySlug, 'Found by meaning: it never says "tomatoes"');
        $this->assertArrayNotHasKey('fruit', $bySlug, 'Unrelated articles stay out');
    }

    public function testAnArticleBothListsAgreeOnRanksFirst(): void
    {
        $embedder = $this->topicEmbedder();
        $this->withChunks($embedder);

        // "vegetables": orchard matches by word and by meaning, garden by meaning only.
        $this->assertSame(['orchard', 'garden'], array_column($this->search('vegetables', $embedder), 'slug'));
    }

    public function testFullTextStillAnswersWhenTheModelIsMissing(): void
    {
        $this->withChunks($this->topicEmbedder());

        $this->assertSame(['orchard'], array_column($this->search('vegetables', FakeEmbedder::unavailable()), 'slug'));
    }

    public function testChunksOfAnArticleNoLongerIndexedAreIgnored(): void
    {
        $embedder = $this->topicEmbedder();
        $this->repo->replaceChunks('gone', [['text' => 'tomatoes', 'vector' => $embedder->embed('tomatoes')]]);

        $this->assertNotContains('gone', array_column($this->search('tomatoes', $embedder), 'slug'));
    }

    public function testPassagesFromAModelOfOtherDimensionsAreIgnored(): void
    {
        $this->repo->upsert(['slug' => 'stale', 'title' => 'Stale', 'content' => '<p>x</p>']);
        // Indexed by an earlier 3-dim model; the query comes from the 4-dim one.
        $this->repo->replaceChunks('stale', [['text' => 'tomatoes', 'vector' => [1.0, 0.0, 0.0]]]);

        $this->assertNotContains('stale', array_column($this->search('tomatoes', $this->topicEmbedder()), 'slug'));
    }

    public function testOnlyTheCappedQueryIsEmbedded(): void
    {
        $embedder = $this->topicEmbedder();
        $this->withChunks($embedder);

        $query = str_repeat('x ', ArticleSearch::MAX_QUERY_LENGTH) . 'tomatoes';
        $this->assertSame([], $this->search($query, $embedder));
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
