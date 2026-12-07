<?php

namespace App\Embedding;

/**
 * The model files are missing or unreadable: callers fall back to full-text search.
 */
final class EmbedderUnavailable extends \RuntimeException
{
}
