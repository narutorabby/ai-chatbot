<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SupportWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_handoff_without_a_configured_webhook_records_a_skipped_event(): void
    {
        config(['services.openai.key' => 'test-key']);
        Http::preventStrayRequests();

        $this->get('/')->assertOk();
        $this->postJson('/chat/messages', $this->turn())->assertOk()->assertJsonPath('needsHuman', true);

        $this->assertDatabaseHas('webhook_events', ['type' => 'support.escalated', 'status' => 'skipped', 'attempts' => 0]);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertNothingSent();
    }

    public function test_database_worker_retries_with_the_same_signed_payload(): void
    {
        config([
            'services.openai.key' => 'test-key',
            'services.support_webhook.url' => 'https://support.example.test/events',
            'services.support_webhook.secret' => 'test-signing-secret',
        ]);
        $this->freezeTime();
        Http::preventStrayRequests();
        Http::fake(['https://support.example.test/events' => Http::sequence()->pushStatus(503)->pushStatus(204)]);

        $this->get('/')->assertOk();
        $turn = $this->turn();
        $this->postJson('/chat/messages', $turn)->assertOk()->assertJsonPath('needsHuman', true);
        $this->postJson('/chat/messages', $turn)->assertOk();
        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseCount('jobs', 1);
        Http::assertNothingSent();

        $event = DB::table('webhook_events')->first();
        $this->assertSame([
            'id' => $event->id,
            'type' => 'support.escalated',
            'conversation_id' => DB::table('conversations')->value('public_id'),
            'reason' => 'refund_terms_unavailable',
        ], json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR));

        $this->artisan('queue:work database --once')->assertSuccessful();
        $this->assertDatabaseHas('webhook_events', ['id' => $event->id, 'status' => 'pending', 'attempts' => 1, 'last_http_status' => 503]);
        $this->travel(6)->seconds();
        $this->artisan('queue:work database --once')->assertSuccessful();
        $this->assertDatabaseHas('webhook_events', ['id' => $event->id, 'status' => 'delivered', 'attempts' => 2, 'last_http_status' => 204]);
        $this->assertDatabaseCount('jobs', 0);

        Http::assertSentCount(2);
        foreach (Http::recorded() as [$request]) {
            $this->assertSignedRequest($request, $event->id, $event->payload);
        }
    }

    private function assertSignedRequest(Request $request, string $eventId, string $payload): void
    {
        $timestamp = $request->header('X-Trailcase-Timestamp')[0];
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'test-signing-secret');

        $this->assertSame($payload, $request->body());
        $this->assertTrue($request->hasHeader('X-Trailcase-Event-Id', $eventId));
        $this->assertTrue($request->hasHeader('X-Trailcase-Signature', 'sha256='.$signature));
    }

    private function turn(): array
    {
        return ['message' => 'If I return it, am I guaranteed a refund?', 'turn_id' => Str::uuid()->toString()];
    }
}
