<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class OpenAiClient
{
    public function enabled(): bool
    {
        return filled(config('services.openai.key'));
    }

    public function reply(array $input): string
    {
        $model = config('services.openai.model');
        $started = hrtime(true);

        try {
            $response = Http::withToken(config('services.openai.key'))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(20)
                ->post('https://api.openai.com/v1/responses', [
                    'model' => $model,
                    'instructions' => 'You assist visitors to Trailcase, a fictional luggage store. Keep replies brief. Identify yourself as a demo assistant. Do not invent company policies, product details, or order status.',
                    'input' => $input,
                    'reasoning' => ['effort' => 'low'],
                    'max_output_tokens' => 400,
                    'store' => false,
                ]);
        } catch (ConnectionException) {
            Log::warning('openai.connection_failed');
            throw new RuntimeException('The assistant is temporarily unavailable.');
        }

        $text = collect($response->json('output') ?? [])
            ->where('type', 'message')
            ->flatMap(fn (array $message) => $message['content'] ?? [])
            ->where('type', 'output_text')
            ->pluck('text')
            ->implode("\n");

        $metadata = [
            'model' => $model,
            'http_status' => $response->status(),
            'request_id' => $response->header('x-request-id'),
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            'input_tokens' => $response->json('usage.input_tokens'),
            'output_tokens' => $response->json('usage.output_tokens'),
        ];

        if (! $response->successful() || $response->json('status') !== 'completed' || blank($text)) {
            Log::warning('openai.reply_unavailable', $metadata);
            throw new RuntimeException('The assistant is temporarily unavailable.');
        }

        Log::info('openai.reply_received', $metadata);

        return trim($text);
    }
}
