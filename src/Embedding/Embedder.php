<?php

namespace App\Embedding;

/**
 * Turns text into a unit-length vector, so the dot product of two vectors is
 * their cosine similarity.
 */
interface Embedder
{
    /**
     * @return list<float> unit length, or all zeros when the text has no known tokens
     *
     * @throws EmbedderUnavailable when the model cannot be loaded
     */
    public function embed(string $text): array;

    /**
     * @throws EmbedderUnavailable when the model cannot be loaded
     */
    public function dimensions(): int;
}
