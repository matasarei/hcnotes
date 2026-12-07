<?php

namespace App\Repository;

use App\Service\PlainText;
use PDO;

class ArticleRepository
{
    private PDO $pdo;

    public function __construct(string $databasePath)
    {
        $this->pdo = new PDO('sqlite:' . $databasePath);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->migrate();
    }

    private function migrate(): void
    {
        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS search_index (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT UNIQUE NOT NULL,
                title TEXT NOT NULL,
                content TEXT NOT NULL,
                description TEXT,
                tags TEXT DEFAULT \'\',
                date TEXT,
                embedding TEXT,
                pinned INTEGER NOT NULL DEFAULT 0,
                created_at TEXT DEFAULT (datetime(\'now\')),
                updated_at TEXT DEFAULT (datetime(\'now\'))
            )
        ');

        // CREATE TABLE IF NOT EXISTS leaves an index built before a column existed
        // untouched, so columns added later are added here when missing.
        $this->addColumnIfMissing('search_index', 'pinned', 'INTEGER NOT NULL DEFAULT 0');

        $this->migrateFts();

        // Passages of each article with their embeddings (float32, little-endian),
        // replaced as a whole on every sync. See App\Service\Chunker.
        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS search_chunks (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL,
                chunk_no INTEGER NOT NULL,
                text TEXT NOT NULL,
                embedding BLOB NOT NULL,
                UNIQUE (slug, chunk_no)
            )
        ');
    }

    /**
     * search_fts holds each article's title and plain-text body under the
     * article's id. It used to be an external-content table over the HTML: markup
     * was searchable and an edit never reached the index. That table is replaced
     * and refilled once.
     *
     * Every request runs this, so the check is lock-free. Only a migration takes
     * the write lock (BEGIN IMMEDIATE) and checks again under it, so two first
     * requests after a deploy cannot both drop and create the table.
     */
    private function migrateFts(): void
    {
        if (!$this->ftsNeedsMigration()) {
            return;
        }

        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            if ($this->ftsNeedsMigration()) {
                $this->pdo->exec('DROP TABLE IF EXISTS search_fts');
                $this->pdo->exec('CREATE VIRTUAL TABLE search_fts USING fts5(title, body)');
                foreach ($this->pdo->query('SELECT id, title, content FROM search_index')->fetchAll() as $row) {
                    $this->indexFts((int) $row['id'], $row['title'], $row['content']);
                }
            }
            $this->pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    /**
     * True when search_fts is missing or is the old external-content table.
     */
    private function ftsNeedsMigration(): bool
    {
        $sql = $this->pdo->query("SELECT sql FROM sqlite_master WHERE name = 'search_fts'")->fetchColumn();

        return $sql === false || str_contains($sql, 'content=search_index');
    }

    private function indexFts(int $id, string $title, string $html): void
    {
        $this->pdo->prepare('DELETE FROM search_fts WHERE rowid = ?')->execute([$id]);
        $this->pdo->prepare('INSERT INTO search_fts (rowid, title, body) VALUES (?, ?, ?)')
            ->execute([$id, $title, PlainText::fromHtml($html)]);
    }

    private function addColumnIfMissing(string $table, string $column, string $definition): void
    {
        $columns = array_column($this->pdo->query("PRAGMA table_info({$table})")->fetchAll(), 'name');
        if (!in_array($column, $columns, true)) {
            $this->pdo->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
        }
    }

    public function upsert(array $article): void
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO search_index (slug, title, content, description, tags, date, embedding, pinned)
            VALUES (:slug, :title, :content, :description, :tags, :date, :embedding, :pinned)
            ON CONFLICT(slug) DO UPDATE SET
                title = excluded.title,
                content = excluded.content,
                description = excluded.description,
                tags = excluded.tags,
                date = excluded.date,
                embedding = excluded.embedding,
                pinned = excluded.pinned,
                updated_at = datetime(\'now\')
        ');

        $this->pdo->beginTransaction();
        try {
            $stmt->execute([
                ':slug'        => $article['slug'],
                ':title'       => $article['title'],
                ':content'     => $article['content'],
                ':description' => $article['description'] ?? null,
                ':tags'        => $article['tags'] ?? '',
                ':date'        => $article['date'] ?? null,
                ':embedding'   => $article['embedding'] ?? null,
                ':pinned'      => empty($article['pinned']) ? 0 : 1,
            ]);

            // lastInsertId() is not set by the UPDATE branch of an upsert, so look the id up.
            $id = $this->pdo->prepare('SELECT id FROM search_index WHERE slug = ?');
            $id->execute([$article['slug']]);
            $this->indexFts((int) $id->fetchColumn(), $article['title'], $article['content']);

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * @param string $match a ready FTS5 expression: callers quote user input
     */
    public function searchFts(string $match, int $limit): array
    {
        $stmt = $this->pdo->prepare('
            SELECT a.id, a.slug, a.title, a.description, a.tags, a.date
            FROM search_fts
            JOIN search_index a ON a.id = search_fts.rowid
            WHERE search_fts MATCH :match
            ORDER BY bm25(search_fts, 5.0, 1.0)
            LIMIT :limit
        ');
        $stmt->bindValue(':match', $match);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * @param list<array{text: string, vector: list<float>}> $chunks
     */
    public function replaceChunks(string $slug, array $chunks): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM search_chunks WHERE slug = ?')->execute([$slug]);
            $insert = $this->pdo->prepare('INSERT INTO search_chunks (slug, chunk_no, text, embedding) VALUES (?, ?, ?, ?)');
            foreach (array_values($chunks) as $no => $chunk) {
                $insert->bindValue(1, $slug);
                $insert->bindValue(2, $no, PDO::PARAM_INT);
                $insert->bindValue(3, $chunk['text']);
                $insert->bindValue(4, pack('g*', ...$chunk['vector']), PDO::PARAM_LOB);
                $insert->execute();
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Every passage of every indexed article, with the article's metadata.
     * Passages of a slug no longer in the index are left out.
     *
     * @return list<array{id: int, slug: string, title: string, description: ?string, tags: string, date: ?string, text: string, vector: list<float>}>
     */
    public function allChunks(): array
    {
        $rows = $this->pdo->query('
            SELECT a.id, a.slug, a.title, a.description, a.tags, a.date, c.text, c.embedding
            FROM search_chunks c
            JOIN search_index a ON a.slug = c.slug
            ORDER BY a.slug, c.chunk_no
        ')->fetchAll();

        return array_map(function (array $row) {
            $row['vector'] = array_values(unpack('g*', $row['embedding']));
            unset($row['embedding']);
            return $row;
        }, $rows);
    }

    public function findAll(): array
    {
        $stmt = $this->pdo->query('
            SELECT id, slug, title, description, tags, date, pinned, updated_at
            FROM search_index
            ORDER BY date DESC, updated_at DESC
        ');

        return $stmt->fetchAll();
    }

    public function findPinned(): array
    {
        $stmt = $this->pdo->query('
            SELECT id, slug, title, description, tags, date, pinned, updated_at
            FROM search_index
            WHERE pinned = 1
            ORDER BY date DESC, updated_at DESC
        ');

        return $stmt->fetchAll();
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT count(*) FROM search_index')->fetchColumn();
    }

    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT * FROM search_index WHERE slug = :slug
        ');
        $stmt->execute([':slug' => $slug]);
        $result = $stmt->fetch();

        return $result ?: null;
    }

    public function tableExists(): bool
    {
        $stmt = $this->pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='search_index'");
        return (bool) $stmt->fetch();
    }
}
