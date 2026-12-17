<?php

namespace App\Support;

/**
 * Embedding vectors are stored as packed little-endian float32 (4 bytes per
 * dimension) and are L2-normalized, so cosine similarity is a dot product.
 */
class Vector
{
    /** @param  float[]  $vector */
    public static function pack(array $vector): string
    {
        return pack('g*', ...$vector);
    }

    /** @return float[] */
    public static function unpack(string $binary): array
    {
        return array_values(unpack('g*', $binary));
    }

    /**
     * @param  float[]  $a
     * @param  float[]  $b
     */
    public static function dot(array $a, array $b): float
    {
        $sum = 0.0;
        foreach ($a as $i => $value) {
            $sum += $value * $b[$i];
        }

        return $sum;
    }
}
