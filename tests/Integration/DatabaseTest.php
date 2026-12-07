<?php

namespace App\Tests\Integration;

use App\Repository\ArticleRepository;
use PHPUnit\Framework\TestCase;

class DatabaseTest extends TestCase
{
    private ArticleRepository $repo;
    private string $dbPath;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/aicmf_test_' . uniqid() . '.db';
        $this->repo = new ArticleRepository($this->dbPath);
    }

    protected function tearDown(): void
    {
        if (file_exists($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testTableIsCreatedOnConnection(): void
    {
        $this->assertTrue($this->repo->tableExists(), 'search_index table must exist after construction');
    }

    public function testUpsertInsertsNewArticle(): void
    {
        $this->repo->upsert([
            'slug'        => 'test-article',
            'title'       => 'Test Article',
            'content'     => '<p>Hello world</p>',
            'description' => 'A test',
            'tags'        => 'php,test',
            'date'        => '2026-01-01',
            'embedding'   => null,
        ]);

        $article = $this->repo->findBySlug('test-article');

        $this->assertNotNull($article);
        $this->assertSame('Test Article', $article['title']);
        $this->assertSame('php,test', $article['tags']);
    }

    public function testUpsertUpdatesExistingArticle(): void
    {
        $this->repo->upsert([
            'slug'    => 'update-me',
            'title'   => 'Original Title',
            'content' => '<p>Original</p>',
            'tags'    => '',
            'date'    => null,
            'embedding' => null,
        ]);

        $this->repo->upsert([
            'slug'    => 'update-me',
            'title'   => 'Updated Title',
            'content' => '<p>Updated</p>',
            'tags'    => 'updated',
            'date'    => null,
            'embedding' => null,
        ]);

        $article = $this->repo->findBySlug('update-me');
        $this->assertSame('Updated Title', $article['title']);
    }

    public function testSearchReturnsMatchingArticles(): void
    {
        $this->repo->upsert([
            'slug'    => 'php-tips',
            'title'   => 'PHP Tips and Tricks',
            'content' => '<p>Learn PHP effectively</p>',
            'tags'    => 'php',
            'date'    => null,
            'embedding' => null,
        ]);

        $this->repo->upsert([
            'slug'    => 'golang-intro',
            'title'   => 'Introduction to Go',
            'content' => '<p>Learn Go effectively</p>',
            'tags'    => 'go',
            'date'    => null,
            'embedding' => null,
        ]);

        $results = $this->repo->searchFts('"PHP"', 20);
        $this->assertCount(1, $results);
        $this->assertSame('php-tips', $results[0]['slug']);
    }

    public function testFindAllReturnsAllArticles(): void
    {
        $this->repo->upsert(['slug' => 'a', 'title' => 'A', 'content' => 'c', 'tags' => '', 'date' => null, 'embedding' => null]);
        $this->repo->upsert(['slug' => 'b', 'title' => 'B', 'content' => 'c', 'tags' => '', 'date' => null, 'embedding' => null]);

        $all = $this->repo->findAll();
        $this->assertCount(2, $all);
    }

    public function testPinnedFlagRoundTripsAndFindPinnedListsOnlyPinned(): void
    {
        $this->repo->upsert(['slug' => 'old-pin', 'title' => 'Old pin', 'content' => 'c', 'date' => '2026-01-01', 'pinned' => 1]);
        $this->repo->upsert(['slug' => 'new-pin', 'title' => 'New pin', 'content' => 'c', 'date' => '2026-02-01', 'pinned' => 1]);
        $this->repo->upsert(['slug' => 'plain', 'title' => 'Plain', 'content' => 'c', 'date' => '2026-03-01']);

        $this->assertSame(1, (int) $this->repo->findBySlug('new-pin')['pinned']);
        $this->assertSame(0, (int) $this->repo->findBySlug('plain')['pinned'], 'Articles are unpinned by default');
        $this->assertSame(['new-pin', 'old-pin'], array_column($this->repo->findPinned(), 'slug'), 'Pinned articles, newest first');

        $this->repo->upsert(['slug' => 'new-pin', 'title' => 'New pin', 'content' => 'c', 'date' => '2026-02-01', 'pinned' => 0]);
        $this->assertSame(['old-pin'], array_column($this->repo->findPinned(), 'slug'), 'An upsert can unpin');
    }

    public function testExistingDatabaseWithoutPinnedColumnIsMigrated(): void
    {
        $legacyPath = sys_get_temp_dir() . '/aicmf_legacy_' . uniqid() . '.db';
        $pdo = new \PDO('sqlite:' . $legacyPath);
        $pdo->exec("CREATE TABLE search_index (
            id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT UNIQUE NOT NULL, title TEXT NOT NULL,
            content TEXT NOT NULL, description TEXT, tags TEXT DEFAULT '', date TEXT, embedding TEXT,
            created_at TEXT DEFAULT (datetime('now')), updated_at TEXT DEFAULT (datetime('now')))");
        $pdo->exec("INSERT INTO search_index (slug, title, content) VALUES ('legacy', 'Legacy', 'c')");
        unset($pdo);

        try {
            $repo = new ArticleRepository($legacyPath);
            $this->assertSame(0, (int) $repo->findBySlug('legacy')['pinned'], 'Existing rows read as unpinned');

            $repo->upsert(['slug' => 'legacy', 'title' => 'Legacy', 'content' => 'c', 'pinned' => 1]);
            $this->assertSame(['legacy'], array_column($repo->findPinned(), 'slug'));
        } finally {
            @unlink($legacyPath);
        }
    }

    public function testEditedArticleIsFoundByItsNewWordsOnly(): void
    {
        $this->repo->upsert(['slug' => 'edited', 'title' => 'Edited', 'content' => '<p>alpha bravo</p>']);
        $this->repo->upsert(['slug' => 'edited', 'title' => 'Edited', 'content' => '<p>charlie delta</p>']);

        $this->assertSame(['edited'], array_column($this->repo->searchFts('"charlie"', 20), 'slug'));
        $this->assertSame([], $this->repo->searchFts('"alpha"', 20), 'Removed words must leave the index');
    }

    public function testLegacyExternalContentFtsIsReplacedAndRebuilt(): void
    {
        $legacyPath = sys_get_temp_dir() . '/aicmf_legacy_fts_' . uniqid() . '.db';
        $pdo = new \PDO('sqlite:' . $legacyPath);
        $pdo->exec("CREATE TABLE search_index (
            id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT UNIQUE NOT NULL, title TEXT NOT NULL,
            content TEXT NOT NULL, description TEXT, tags TEXT DEFAULT '', date TEXT, embedding TEXT,
            created_at TEXT DEFAULT (datetime('now')), updated_at TEXT DEFAULT (datetime('now')))");
        $pdo->exec('CREATE VIRTUAL TABLE search_fts USING fts5(slug, title, content, content=search_index, content_rowid=id)');
        $pdo->exec("INSERT INTO search_index (slug, title, content) VALUES ('legacy', 'Legacy', '<p>fresh <em>words</em></p>')");
        // The stale token an edit used to leave behind:
        $pdo->exec("INSERT INTO search_fts (rowid, slug, title, content) VALUES (1, 'legacy', 'Legacy', 'stale')");
        unset($pdo);

        try {
            $repo = new ArticleRepository($legacyPath);
            $this->assertSame(['legacy'], array_column($repo->searchFts('"fresh"', 20), 'slug'));
            $this->assertSame([], $repo->searchFts('"stale"', 20));
            $this->assertSame([], $repo->searchFts('"em"', 20), 'Markup is not indexed');
        } finally {
            @unlink($legacyPath);
        }
    }
}
