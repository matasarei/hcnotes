<?php

namespace App\Tests\Integration;

use App\Embedding\StaticModelEmbedder;
use App\Embedding\WordPieceTokenizer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The PHP port against the Python library it copies: the vectors in
 * tests/Fixtures/model2vec-reference.json come from model2vec's
 * StaticModel.encode() on the same pinned model. The model is baked into the
 * php image, so a missing model fails here instead of skipping.
 */
class Model2VecReferenceTest extends KernelTestCase
{
    private static function reference(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/../Fixtures/model2vec-reference.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    private function modelDir(): string
    {
        self::bootKernel();

        return static::getContainer()->getParameter('embedding_model_dir');
    }

    public function testTokenizerMatchesTheHuggingFaceTokenizer(): void
    {
        $tokenizer = WordPieceTokenizer::fromVocabFile($this->modelDir() . '/vocab.txt');
        $reference = self::reference();

        foreach ($reference['sentences'] as $i => $sentence) {
            $this->assertSame($reference['tokens'][$i], $tokenizer->tokenize($sentence), $sentence);
        }
    }

    public function testVectorsMatchModel2Vec(): void
    {
        $embedder = new StaticModelEmbedder($this->modelDir());
        $reference = self::reference();

        $this->assertSame(256, $embedder->dimensions());
        foreach ($reference['sentences'] as $i => $sentence) {
            $vector = $embedder->embed($sentence);
            $cosine = array_sum(array_map(fn ($a, $b) => $a * $b, $vector, $reference['vectors'][$i]));
            $this->assertGreaterThanOrEqual(0.999, $cosine, $sentence);
        }
    }
}
