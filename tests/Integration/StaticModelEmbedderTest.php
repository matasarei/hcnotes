<?php

namespace App\Tests\Integration;

use App\Embedding\EmbedderUnavailable;
use App\Embedding\StaticModelEmbedder;
use PHPUnit\Framework\TestCase;

class StaticModelEmbedderTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = TinyModel::write([
            '[PAD]' => [0, 0, 0, 0],
            '[UNK]' => [9, 9, 9, 9],
            'red'   => [1, 0, 0, 0],
            'blue'  => [0, 3, 0, 0],
            'green' => [0, 0, 2, 2],
        ]);
    }

    protected function tearDown(): void
    {
        TinyModel::remove($this->dir);
    }

    public function testMeanOfTokenRowsThenUnitLength(): void
    {
        $vector = (new StaticModelEmbedder($this->dir))->embed('red blue');

        // mean = [0.5, 1.5, 0, 0]; |mean| = sqrt(2.5)
        $this->assertEqualsWithDelta([0.5 / sqrt(2.5), 1.5 / sqrt(2.5), 0.0, 0.0], $vector, 1e-6);
    }

    public function testUnknownTokensDoNotCount(): void
    {
        $embedder = new StaticModelEmbedder($this->dir);
        $this->assertEqualsWithDelta($embedder->embed('green'), $embedder->embed('green zebra'), 1e-9);
    }

    public function testTextWithoutKnownTokensIsTheZeroVector(): void
    {
        $this->assertSame([0.0, 0.0, 0.0, 0.0], (new StaticModelEmbedder($this->dir))->embed('zebra ???'));
    }

    public function testTokensPastTheLimitAreIgnored(): void
    {
        $embedder = new StaticModelEmbedder($this->dir);
        $text = str_repeat('red ', StaticModelEmbedder::MAX_TOKENS) . str_repeat('blue ', 50);

        $this->assertEqualsWithDelta($embedder->embed('red'), $embedder->embed($text), 1e-9);
    }

    public function testReportsItsDimensions(): void
    {
        $this->assertSame(4, (new StaticModelEmbedder($this->dir))->dimensions());
    }

    public function testMissingModelIsUnavailableOnUseNotOnConstruction(): void
    {
        $embedder = new StaticModelEmbedder($this->dir . '/nope');

        $this->expectException(EmbedderUnavailable::class);
        $embedder->embed('red');
    }

    public function testCorruptModelIsUnavailable(): void
    {
        file_put_contents($this->dir . '/model.safetensors', 'garbage');

        $this->expectException(EmbedderUnavailable::class);
        (new StaticModelEmbedder($this->dir))->embed('red');
    }

    /**
     * @dataProvider malformedHeaders
     */
    public function testMalformedHeaderIsUnavailableNotAPhpError(string $header): void
    {
        $header = str_pad($header, (int) ceil(strlen($header) / 8) * 8, ' ');
        file_put_contents($this->dir . '/model.safetensors', pack('P', strlen($header)) . $header . str_repeat("\0", 80));

        $this->expectException(EmbedderUnavailable::class);
        (new StaticModelEmbedder($this->dir))->embed('red');
    }

    public static function malformedHeaders(): iterable
    {
        yield 'tensor is a string' => ['{"embeddings":"x"}'];
        yield 'shape is a string' => ['{"embeddings":{"dtype":"F32","shape":"5x4","data_offsets":[0,80]}}'];
        yield 'shape has one axis' => ['{"embeddings":{"dtype":"F32","shape":[5],"data_offsets":[0,80]}}'];
        yield 'shape is not ints' => ['{"embeddings":{"dtype":"F32","shape":["5","4"],"data_offsets":[0,80]}}'];
        yield 'offsets missing' => ['{"embeddings":{"dtype":"F32","shape":[5,4]}}'];
        yield 'offset is a string' => ['{"embeddings":{"dtype":"F32","shape":[5,4],"data_offsets":["0",80]}}'];
        yield 'header is a list' => ['[1,2]'];
    }

    public function testModelPathThatIsADirectoryIsUnavailable(): void
    {
        unlink($this->dir . '/model.safetensors');
        mkdir($this->dir . '/model.safetensors');

        try {
            $this->expectException(EmbedderUnavailable::class);
            (new StaticModelEmbedder($this->dir))->embed('red');
        } finally {
            rmdir($this->dir . '/model.safetensors');
        }
    }
}
