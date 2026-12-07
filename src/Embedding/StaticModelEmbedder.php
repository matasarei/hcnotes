<?php

namespace App\Embedding;

/**
 * A Model2Vec static embedding model (minishlab/potion-base-8M) run in plain
 * PHP: tokenize, look up one row of the embedding matrix per token, average,
 * scale to unit length. No neural network runs, so a query costs a few file
 * reads and stays on the CPU.
 *
 * Reads model.safetensors (one F32 tensor "embeddings", [vocab, dim]) and
 * vocab.txt from $modelDir. Rows are read with fseek on demand, so the 30 MB
 * matrix is never held in memory. Matches StaticModel.encode() of the model2vec
 * library: no special tokens, unknown tokens dropped, text cut to
 * MAX_TOKENS * median token length chars, then to MAX_TOKENS tokens.
 */
final class StaticModelEmbedder implements Embedder
{
    public const MAX_TOKENS = 512;
    private const MAX_HEADER_BYTES = 1 << 20;

    private ?WordPieceTokenizer $tokenizer = null;
    /** @var resource|null */
    private $matrix = null;
    private int $dataStart = 0;
    private int $dimensions = 0;
    private int $maxChars = 0;

    public function __construct(private readonly string $modelDir)
    {
    }

    public function dimensions(): int
    {
        $this->load();

        return $this->dimensions;
    }

    public function embed(string $text): array
    {
        $this->load();

        $text = mb_substr($text, 0, $this->maxChars, 'UTF-8');
        $ids = array_slice($this->tokenizer->ids($text), 0, self::MAX_TOKENS);

        $sum = array_fill(0, $this->dimensions, 0.0);
        foreach ($ids as $id) {
            foreach ($this->row($id) as $i => $value) {
                $sum[$i] += $value;
            }
        }

        // Model2Vec takes the mean, then normalises. Dividing by the token count
        // does not change the direction, so normalising the sum gives the same vector.
        $norm = sqrt(array_sum(array_map(fn (float $v) => $v * $v, $sum)));
        if ($norm == 0.0) {
            return $sum;
        }

        return array_map(fn (float $v) => $v / $norm, $sum);
    }

    /**
     * @return list<float>
     */
    private function row(int $id): array
    {
        fseek($this->matrix, $this->dataStart + $id * $this->dimensions * 4);
        $bytes = fread($this->matrix, $this->dimensions * 4);
        if ($bytes === false || strlen($bytes) !== $this->dimensions * 4) {
            throw new EmbedderUnavailable("Embedding row {$id} is truncated");
        }

        return array_values(unpack('g*', $bytes));
    }

    private function load(): void
    {
        if ($this->matrix !== null) {
            return;
        }

        $modelFile = $this->modelDir . '/model.safetensors';
        $vocabFile = $this->modelDir . '/vocab.txt';
        $handle = is_file($modelFile) && is_file($vocabFile) ? @fopen($modelFile, 'rb') : false;
        if ($handle === false) {
            throw new EmbedderUnavailable("No embedding model in {$this->modelDir}");
        }

        try {
            [$headerLength, $rows, $dimensions, $start] = $this->readHeader($handle, $modelFile);
            $tokenizer = WordPieceTokenizer::fromVocabFile($vocabFile);
            if ($tokenizer->size() !== $rows) {
                throw new EmbedderUnavailable("Vocabulary has {$tokenizer->size()} tokens, the matrix {$rows} rows");
            }
        } catch (EmbedderUnavailable $e) {
            fclose($handle);
            throw $e;
        }

        $this->tokenizer = $tokenizer;
        $this->dataStart = 8 + $headerLength + $start;
        $this->dimensions = $dimensions;
        $this->maxChars = self::MAX_TOKENS * $tokenizer->medianTokenLength();
        $this->matrix = $handle;
    }

    /**
     * Reads and checks the safetensors header: an 8-byte little-endian length,
     * then JSON whose "embeddings" entry must be an F32 [rows, dims] tensor that
     * fits in the file. Anything else is an unusable model, never a PHP error.
     *
     * @param resource $handle
     * @return array{int, int, int, int} header length, rows, dimensions, data start
     */
    private function readHeader($handle, string $modelFile): array
    {
        $size = filesize($modelFile);
        $lengthBytes = fread($handle, 8);
        $headerLength = is_string($lengthBytes) && strlen($lengthBytes) === 8 ? unpack('P', $lengthBytes)[1] : 0;
        if ($size === false || $headerLength <= 0 || $headerLength > self::MAX_HEADER_BYTES || 8 + $headerLength > $size) {
            throw new EmbedderUnavailable("{$modelFile} is not a safetensors file");
        }

        $header = json_decode((string) fread($handle, $headerLength), true);
        $tensor = is_array($header) ? ($header['embeddings'] ?? null) : null;
        $shape = is_array($tensor) ? ($tensor['shape'] ?? null) : null;
        $offsets = is_array($tensor) ? ($tensor['data_offsets'] ?? null) : null;
        if (($tensor['dtype'] ?? null) !== 'F32'
            || !is_array($shape) || !array_is_list($shape) || count($shape) !== 2
            || !is_int($shape[0]) || !is_int($shape[1]) || $shape[0] <= 0 || $shape[1] <= 0
            || !is_array($offsets) || !is_int($offsets[0] ?? null) || $offsets[0] < 0
            || 8 + $headerLength + $offsets[0] + $shape[0] * $shape[1] * 4 > $size
        ) {
            throw new EmbedderUnavailable("{$modelFile} has no usable F32 \"embeddings\" tensor");
        }

        return [$headerLength, $shape[0], $shape[1], $offsets[0]];
    }
}
