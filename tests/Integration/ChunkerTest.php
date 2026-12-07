<?php

namespace App\Tests\Integration;

use App\Service\Chunker;
use PHPUnit\Framework\TestCase;

class ChunkerTest extends TestCase
{
    private function words(int $n, string $word = 'word'): string
    {
        return implode(' ', array_fill(0, $n, $word));
    }

    private function wordCount(string $text): int
    {
        return count(preg_split('/\s+/', trim($text)));
    }

    public function testFirstChunkIsTitleAndDescription(): void
    {
        $chunks = (new Chunker())->chunks('My Title', 'What it is about.', '<p>Body</p>');

        $this->assertSame('My Title. What it is about.', $chunks[0]);
        $this->assertSame('Body', $chunks[1]);
    }

    public function testWithoutDescriptionOrBodyOnlyTheTitleIsLeft(): void
    {
        $this->assertSame(['Bare'], (new Chunker())->chunks('Bare', null, ''));
    }

    public function testBlocksDoNotGlueTogether(): void
    {
        $chunks = (new Chunker())->chunks('T', null, '<p>end</p><p>start</p><ul><li>one</li><li>two</li></ul>');

        $this->assertSame('end start one two', $chunks[1]);
    }

    public function testInlineMarkupAddsNoSpaceBeforePunctuation(): void
    {
        $chunks = (new Chunker())->chunks('T', null, '<p>My main, <a href="/x">Magazar</a>, is on my <em>about</em> page.</p>');

        $this->assertSame('My main, Magazar, is on my about page.', $chunks[1]);
    }

    public function testShortParagraphsAreGroupedUpToTheTarget(): void
    {
        $html = str_repeat('<p>' . $this->words(50) . '</p>', 6);   // 300 words
        $body = array_slice((new Chunker())->chunks('T', null, $html), 1);

        $this->assertCount(2, $body, 'Paragraphs join until a chunk reaches the minimum');
        foreach ($body as $chunk) {
            $this->assertGreaterThanOrEqual(Chunker::MIN_WORDS, $this->wordCount($chunk));
            $this->assertLessThanOrEqual(Chunker::MAX_WORDS, $this->wordCount($chunk));
        }
    }

    public function testALongParagraphIsSplitAtTheMaximum(): void
    {
        $body = array_slice((new Chunker())->chunks('T', null, '<p>' . $this->words(450) . '</p>'), 1);

        $this->assertSame([200, 200, 50], array_map(fn ($c) => $this->wordCount($c), $body));
    }

    public function testNoWordIsLost(): void
    {
        $html = '<h2>Head</h2><p>' . $this->words(130, 'a') . '</p><p>' . $this->words(90, 'b') . '</p><pre><code>x = 1</code></pre>';
        $body = array_slice((new Chunker())->chunks('T', null, $html), 1);

        $this->assertSame(1 + 130 + 90 + 3, array_sum(array_map(fn ($c) => $this->wordCount($c), $body)));
    }
}
