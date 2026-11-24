<?php

namespace App\Services;

use App\Jobs\DeliverSupportWebhook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

final class SupportWebhook
{
    public function recordEscalation(int $conversationId, string $reason): void
    {
        $eventId = Str::uuid()->toString();
        $configured = filled(config('services.support_webhook.url')) && filled(config('services.support_webhook.secret'));
        $type = 'support.escalated';
        $payload = json_encode([
            'id' => $eventId,
            'type' => $type,
            'conversation_id' => DB::table('conversations')->where('id', $conversationId)->value('public_id'),
            'reason' => $reason,
        ], JSON_THROW_ON_ERROR);

        DB::table('webhook_events')->insert([
            'id' => $eventId,
            'conversation_id' => $conversationId,
            'type' => $type,
            'payload' => $payload,
            'status' => $configured ? 'pending' : 'skipped',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($configured) {
            // The database queue uses the same connection, so the job commits with the event.
            Queue::connection('database')->push(new DeliverSupportWebhook($eventId));
        }
    }
}
