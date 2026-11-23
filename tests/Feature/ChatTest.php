<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.openai.key' => 'test-key']);
        Http::preventStrayRequests();
    }

    public function test_a_chat_turn_is_saved_and_a_duplicate_does_not_call_openai_again(): void
    {
        Http::fake(['https://api.openai.com/v1/responses' => Http::response($this->reply())]);
        $turn = ['message' => 'What can you help me with?', 'turn_id' => Str::uuid()->toString()];

        $this->postJson('/chat/messages', $turn)->assertForbidden();
        $this->get('/')->assertOk();
        $this->postJson('/chat/messages', $turn)
            ->assertOk()
            ->assertJsonPath('messages.0.body', $turn['message'])
            ->assertJsonPath('messages.1.body', 'I can help with general luggage questions.');
        $this->postJson('/chat/messages', $turn)->assertOk()->assertJsonCount(2, 'messages');
        $this->postJson('/chat/messages', [...$turn, 'message' => 'Different message'])
            ->assertConflict();

        $this->get('/')->assertViewHas('initial', fn ($initial) => count($initial['messages']) === 2);
        $this->flushSession();
        $this->get('/')->assertViewHas('initial', fn ($initial) => $initial['messages'] === []);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('messages', 2);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer test-key')
            && $request['store'] === false
            && $request['input'][0]['content'] === $turn['message']);
    }

    public function test_a_failed_reply_preserves_the_customer_message_for_retry(): void
    {
        Http::fake(['https://api.openai.com/v1/responses' => Http::sequence()
            ->push(['error' => ['message' => 'Provider detail']], 429)
            ->push($this->reply())]);
        $turn = ['message' => 'Hello', 'turn_id' => Str::uuid()->toString()];

        $this->get('/')->assertOk();
        $this->postJson('/chat/messages', $turn)
            ->assertServiceUnavailable()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('message', 'The assistant is temporarily unavailable.');
        $this->get('/')->assertViewHas('initial', fn ($initial) => count($initial['messages']) === 1);
        $this->postJson('/chat/messages', $turn)->assertOk()->assertJsonCount(2, 'messages');

        $this->assertDatabaseCount('messages', 2);
        Http::assertSentCount(2);
    }

    public function test_chat_page_loads_with_chat_disabled_when_the_key_is_missing(): void
    {
        config(['services.openai.key' => null]);
        $this->get('/')->assertViewHas('initial', fn ($initial) => ! $initial['enabled']);
        $this->postJson('/chat/messages', ['message' => 'Hello', 'turn_id' => Str::uuid()->toString()])
            ->assertServiceUnavailable();

        $this->assertDatabaseCount('messages', 0);
        Http::assertNothingSent();
    }

    private function reply(): array
    {
        return [
            'status' => 'completed',
            'output' => [
                ['type' => 'reasoning'],
                ['type' => 'message', 'content' => [
                    ['type' => 'output_text', 'text' => 'I can help with general luggage questions.'],
                ]],
            ],
            'usage' => ['input_tokens' => 40, 'output_tokens' => 12],
        ];
    }
}
