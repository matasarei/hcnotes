<?php

namespace App\Tests\Integration;

use App\Embedding\WordPieceTokenizer;
use PHPUnit\Framework\TestCase;

class WordPieceTokenizerTest extends TestCase
{
    private WordPieceTokenizer $tokenizer;

    protected function setUp(): void
    {
        $vocab = ['[PAD]', '[UNK]', 'don', "'", 't', '!', 'cafe', 'una', '##ffa', '##ble', '中', '文', 'code', '.', '202', '##6', 'a'];
        $this->tokenizer = new WordPieceTokenizer(array_flip($vocab));
    }

    /**
     * @dataProvider cases
     */
    public function testTokenizesLikeBertUncased(string $text, array $expected): void
    {
        $this->assertSame($expected, $this->tokenizer->tokenize($text));
    }

    public static function cases(): iterable
    {
        yield 'lowercase and accents' => ['CAFÉ Café', ['cafe', 'cafe']];
        yield 'punctuation splits' => ["Don't!", ['don', "'", 't', '!']];
        yield 'greedy subwords' => ['unaffable', ['una', '##ffa', '##ble']];
        yield 'subword needs a whole match' => ['2026', ['202', '##6']];
        yield 'unknown word' => ['zebra code', ['[UNK]', 'code']];
        yield 'unknown tail spoils the word' => ['unaffablex', ['[UNK]']];
        yield 'cjk is split per character' => ['中文', ['中', '文']];
        yield 'control chars removed, odd spaces split' => ["code\u{0000}\u{00A0}code\tcode.", ['code', 'code', 'code', '.']];
        yield 'word over 100 chars' => [str_repeat('a', 101), ['[UNK]']];
        yield 'empty' => ['', []];
    }

    public function testIdsDropUnknownTokens(): void
    {
        $this->assertSame([12, 13], $this->tokenizer->ids('zebra code.'));
    }

    public function testFromVocabFileNumbersTokensByLine(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'vocab');
        file_put_contents($file, "[PAD]\n[UNK]\nhello\n##s\n");
        try {
            $this->assertSame([2, 3], WordPieceTokenizer::fromVocabFile($file)->ids('hellos'));
        } finally {
            unlink($file);
        }
    }
}
