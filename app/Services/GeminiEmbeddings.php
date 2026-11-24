<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class GeminiEmbeddings
{
    public const MODEL = 'gemini-embedding-001';

    public function enabled(): bool
    {
        return filled(config('services.gemini_embeddings.key'));
    }

    public function embed(string $text, string $task): ?array
    {
        try {
            $response = Http::withHeader('x-goog-api-key', config('services.gemini_embeddings.key'))
                ->acceptJson()
                ->connectTimeout(2)
                ->timeout(4)
                ->post('https://generativelanguage.googleapis.com/v1beta/models/'.self::MODEL.':embedContent', [
                    'content' => ['parts' => [['text' => $text]]],
                    'taskType' => $task,
                ]);
        } catch (ConnectionException) {
            Log::warning('knowledge.embedding_connection_failed');

            return null;
        }

        $values = $response->json('embedding.values');
        if (! $response->successful() || ! is_array($values) || $values === []
            || array_any($values, fn ($value) => ! is_int($value) && ! is_float($value))
            || ! array_any($values, fn ($value) => $value != 0)) {
            Log::warning('knowledge.embedding_unavailable', ['http_status' => $response->status()]);

            return null;
        }

        return $values;
    }
}
