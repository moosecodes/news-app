<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Talks to the Python ML service (ml/newsml/api.py) on the Docker network.
 * Every method throws on failure; callers decide how to degrade.
 */
class MlClient
{
    public function enabled(): bool
    {
        return (bool) config('services.ml.url');
    }

    /**
     * @param  string[]  $texts  at most 64
     * @return array{model: string, vectors: float[][]}
     */
    public function embed(array $texts, string $kind = 'passage', int $timeout = null): array
    {
        $response = $this->http($timeout)
            ->post('/embed', ['texts' => array_values($texts), 'kind' => $kind])
            ->throw();

        return ['model' => $response->json('model'), 'vectors' => $response->json('vectors')];
    }

    /**
     * @param  float[][]  $vectors
     * @return array{model: string, predictions: array<int, array{label: string, confidence: float}>}
     */
    public function classify(array $vectors): array
    {
        $response = $this->http()->post('/classify', ['vectors' => $vectors])->throw();

        return ['model' => $response->json('model'), 'predictions' => $response->json('predictions')];
    }

    public function health(): array
    {
        return $this->http(5)->get('/health')->throw()->json();
    }

    private function http(int $timeout = null): PendingRequest
    {
        return Http::baseUrl(config('services.ml.url'))
            ->acceptJson()
            ->connectTimeout(2)
            ->timeout($timeout ?? config('services.ml.timeout'));
    }
}
