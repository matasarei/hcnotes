<?php

namespace App\Tests\Integration;

/**
 * Writes a Model2Vec-shaped model (vocab.txt + model.safetensors) small enough
 * to check the maths by hand.
 */
final class TinyModel
{
    /**
     * @param array<string, list<float>> $rows token => vector, in vocab order
     */
    public static function write(array $rows): string
    {
        $dir = sys_get_temp_dir() . '/aicmf_tiny_model_' . uniqid();
        mkdir($dir);

        file_put_contents($dir . '/vocab.txt', implode("\n", array_keys($rows)) . "\n");

        $dim = count(reset($rows));
        $data = '';
        foreach ($rows as $vector) {
            $data .= pack('g*', ...$vector);
        }
        $header = json_encode(['embeddings' => [
            'dtype' => 'F32',
            'shape' => [count($rows), $dim],
            'data_offsets' => [0, strlen($data)],
        ]]);
        $header = str_pad($header, (int) ceil(strlen($header) / 8) * 8, ' ');
        file_put_contents($dir . '/model.safetensors', pack('P', strlen($header)) . $header . $data);

        return $dir;
    }

    public static function remove(string $dir): void
    {
        array_map('unlink', glob($dir . '/*') ?: []);
        @rmdir($dir);
    }
}
