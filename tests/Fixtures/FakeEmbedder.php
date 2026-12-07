<?php

namespace App\Tests\Fixtures;

use App\Embedding\Embedder;
use App\Embedding\EmbedderUnavailable;

/**
 * A stand-in for the real model: each listed word lights up one axis, so tests
 * can say which texts are "about the same thing" without the 30 MB model.
 */
final class FakeEmbedder implements Embedder
{
    public int $calls = 0;

    /**
     * @param array<string, int> $axes word => axis
     */
    public function __construct(private readonly array $axes = [], private readonly bool $unavailable = false)
    {
    }

    public static function unavailable(): self
    {
        return new self([], true);
    }

    public function dimensions(): int
    {
        return 4;
    }

    public function embed(string $text): array
    {
        $this->calls++;
        if ($this->unavailable) {
            throw new EmbedderUnavailable('No model in this test');
        }

        $vector = [0.0, 0.0, 0.0, 0.0];
        preg_match_all('/[a-z]+/', strtolower($text), $words);
        foreach ($words[0] as $word) {
            if (isset($this->axes[$word])) {
                $vector[$this->axes[$word]] += 1.0;
            }
        }
        $norm = sqrt(array_sum(array_map(fn ($v) => $v * $v, $vector)));

        return $norm == 0.0 ? $vector : array_map(fn ($v) => $v / $norm, $vector);
    }
}
