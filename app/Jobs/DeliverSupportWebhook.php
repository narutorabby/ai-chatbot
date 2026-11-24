<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class DeliverSupportWebhook implements ShouldQueue
{
    use InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [5, 15];

    public function __construct(public string $eventId) {}

    public function handle(): void
    {
        $events = DB::table('webhook_events')->where('id', $this->eventId)->where('status', 'pending');
        $event = $events->first();
        if ($event === null) {
            return;
        }

        $url = config('services.support_webhook.url');
        $secret = config('services.support_webhook.secret');
        if (blank($secret) || ! filter_var($url, FILTER_VALIDATE_URL)
            || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            $this->fail(new RuntimeException('Support webhook configuration is invalid.'));

            return;
        }

        $events->increment('attempts', 1, ['last_http_status' => null, 'updated_at' => now()]);
        $timestamp = (string) now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$event->payload, $secret);

        try {
            $response = Http::withHeaders([
                'X-Trailcase-Event-Id' => $event->id,
                'X-Trailcase-Timestamp' => $timestamp,
                'X-Trailcase-Signature' => 'sha256='.$signature,
            ])->withoutRedirecting()->connectTimeout(3)->timeout(8)
                ->withBody($event->payload, 'application/json')->post($url);
        } catch (ConnectionException) {
            throw new RuntimeException('Support webhook connection failed.');
        }

        $status = $response->status();
        $events->update(['last_http_status' => $status, 'updated_at' => now()]);

        if ($response->successful()) {
            $events->update(['status' => 'delivered', 'delivered_at' => now()]);

            return;
        }

        $failure = new RuntimeException("Support webhook returned HTTP $status.");
        if ($status >= 500 || in_array($status, [408, 429], true)) {
            throw $failure;
        }

        $this->fail($failure);
    }

    public function failed(?Throwable $exception): void
    {
        DB::table('webhook_events')->where('id', $this->eventId)->where('status', 'pending')
            ->update(['status' => 'failed', 'updated_at' => now()]);
    }
}
