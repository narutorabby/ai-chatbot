<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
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
        $turn = ['message' => 'What is your return policy?', 'turn_id' => Str::uuid()->toString()];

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
        $turn = ['message' => 'What is your return policy?', 'turn_id' => Str::uuid()->toString()];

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

    public function test_invalid_turns_are_rejected_before_writing_or_calling_openai(): void
    {
        $this->get('/')->assertOk();
        $this->postJson('/chat/messages', ['message' => str_repeat('x', 1001), 'turn_id' => 'invalid'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message', 'turn_id']);
        $this->postJson('/chat/messages', ['message' => '   ', 'turn_id' => Str::uuid()->toString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message']);

        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('messages', 0);
        Http::assertNothingSent();
    }

    public function test_openai_receives_only_the_six_latest_previous_messages_in_order(): void
    {
        Http::fake(['https://api.openai.com/v1/responses' => Http::response($this->reply())]);
        $this->get('/')->assertOk();

        for ($number = 1; $number <= 5; $number++) {
            $this->postJson('/chat/messages', [
                'message' => "Return question $number",
                'turn_id' => Str::uuid()->toString(),
            ])->assertOk();
        }

        $requests = Http::recorded();
        $input = $requests->last()[0]['input'];

        $this->assertCount(5, $requests);
        $this->assertSame(['user', 'assistant', 'user', 'assistant', 'user', 'assistant', 'user'], array_column($input, 'role'));
        $this->assertSame(
            ['Return question 2', 'Return question 3', 'Return question 4', 'Return question 5'],
            array_values(array_column(array_filter($input, fn (array $message) => $message['role'] === 'user'), 'content')),
        );
        $this->assertDatabaseCount('messages', 10);
    }

    public function test_ninth_turn_within_a_minute_is_rate_limited_before_calling_openai(): void
    {
        $this->freezeTime();
        Http::fake(['https://api.openai.com/v1/responses' => Http::response($this->reply())]);
        $this->get('/')->assertOk();

        for ($number = 1; $number <= 8; $number++) {
            $this->postJson('/chat/messages', [
                'message' => "Return question $number",
                'turn_id' => Str::uuid()->toString(),
            ])->assertOk();
        }

        $this->postJson('/chat/messages', ['message' => 'One more', 'turn_id' => Str::uuid()->toString()])
            ->assertTooManyRequests();

        $this->assertDatabaseCount('messages', 16);
        Http::assertSentCount(8);
    }

    public function test_incomplete_openai_output_is_never_saved_as_an_assistant_reply(): void
    {
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            ...$this->reply(),
            'status' => 'incomplete',
            'incomplete_details' => ['reason' => 'max_output_tokens'],
        ])]);
        $this->get('/')->assertOk();

        $this->postJson('/chat/messages', ['message' => 'Can I return this?', 'turn_id' => Str::uuid()->toString()])
            ->assertServiceUnavailable()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.role', 'customer')
            ->assertJsonPath('messages.0.body', 'Can I return this?');

        $this->assertDatabaseCount('messages', 1);
        Http::assertSentCount(1);
    }

    public function test_groq_uses_its_own_key_and_responses_endpoint(): void
    {
        config(['services.chat_provider' => 'groq', 'services.groq.key' => 'groq-test-key']);
        Http::fake(['https://api.groq.com/openai/v1/responses' => Http::response($this->reply())]);
        $this->get('/')->assertOk();
        $this->postJson('/chat/messages', ['message' => 'Can I return this?', 'turn_id' => Str::uuid()->toString()])
            ->assertOk()
            ->assertJsonPath('messages.1.role', 'assistant');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.groq.com/openai/v1/responses'
            && $request->hasHeader('Authorization', 'Bearer groq-test-key')
            && $request['model'] === 'openai/gpt-oss-20b'
            && ! array_key_exists('store', $request->data()));
    }

    public function test_returns_paraphrase_includes_the_policy_and_preserves_its_source_on_refresh(): void
    {
        Http::fake(['https://api.openai.com/v1/responses' => Http::response($this->reply())]);
        $this->get('/')->assertOk();

        $response = $this->postJson('/chat/messages', [
            'message' => 'How long do I have to send it back?',
            'turn_id' => Str::uuid()->toString(),
        ])->assertOk()
            ->assertJsonPath('messages.0.source', null)
            ->assertJsonPath('messages.1.source.slug', 'returns-policy')
            ->assertJsonPath('messages.1.source.title', 'Trailcase Returns Policy');

        $source = $response->json('messages.1.source');
        $this->assertStringContainsString('30 calendar days', $source['body']);
        Http::assertSent(fn (Request $request) => str_contains($request['instructions'], $source['body']));

        DB::table('knowledge_articles')->where('slug', 'returns-policy')->update(['body' => 'Edited policy.']);
        $this->get('/')->assertViewHas('initial', fn ($initial) => $initial['messages'][1]->source === $source);
    }

    public function test_indexed_vectors_rank_articles_for_questions_outside_the_phrase_matcher(): void
    {
        config(['services.gemini_embeddings.key' => 'embedding-test-key']);
        DB::table('knowledge_articles')->insert([
            'slug' => 'shipping-policy',
            'title' => 'Shipping Policy',
            'body' => 'Standard shipping takes five days.',
        ]);
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-embedding-001:embedContent' => function (Request $request) {
                $this->assertTrue($request->hasHeader('x-goog-api-key', 'embedding-test-key'));
                $text = $request['content']['parts'][0]['text'];
                $vector = match (true) {
                    str_contains($text, 'Trailcase Returns Policy') => [1, 0],
                    str_contains($text, 'Shipping Policy') => [0, 1],
                    $text === 'Can I give the suitcase back after delivery?' => [2, 0.1],
                    default => [-1, -1],
                };
                $this->assertSame(str_contains($text, 'Policy') ? 'RETRIEVAL_DOCUMENT' : 'RETRIEVAL_QUERY', $request['taskType']);

                return Http::response(['embedding' => ['values' => $vector]]);
            },
            'https://api.openai.com/v1/responses' => Http::response($this->reply()),
        ]);

        $this->artisan('knowledge:index')->expectsOutput('Indexed 2 articles.')->assertSuccessful();
        $this->artisan('knowledge:index')->expectsOutput('Indexed 0 articles.')->assertSuccessful();
        Http::assertSentCount(2);

        $this->get('/')->assertOk();
        $this->postJson('/chat/messages', ['message' => 'Can I give the suitcase back after delivery?', 'turn_id' => Str::uuid()->toString()])
            ->assertOk()->assertJsonPath('messages.1.source.slug', 'returns-policy');
        $this->postJson('/chat/messages', ['message' => 'Can you recommend a restaurant?', 'turn_id' => Str::uuid()->toString()])
            ->assertOk()->assertJsonPath('messages.3.source', null)->assertJsonPath('needsHuman', true);

        Http::assertSentCount(5);
    }

    public function test_refund_handoff_is_saved_once_and_later_messages_skip_the_model(): void
    {
        Http::fake();
        $this->get('/')->assertOk();
        $turn = ['message' => 'If I return it, am I guaranteed a refund?', 'turn_id' => Str::uuid()->toString()];

        $this->postJson('/chat/messages', $turn)->assertOk()
            ->assertJsonPath('needsHuman', true)
            ->assertJsonPath('messages.1.source.slug', 'returns-policy')
            ->assertJsonPath('messages.1.body', 'The returns policy explains how to request a return. Support will need to confirm whether a refund applies.');
        $this->postJson('/chat/messages', $turn)->assertOk()->assertJsonCount(2, 'messages');
        $this->get('/')->assertViewHas('initial', fn ($initial) => $initial['needsHuman']);
        $this->postJson('/chat/messages', ['message' => 'Can I return it?', 'turn_id' => Str::uuid()->toString()])
            ->assertOk()->assertJsonCount(3, 'messages')->assertJsonPath('needsHuman', true);

        $this->assertDatabaseHas('conversations', ['escalation_reason' => 'refund_terms_unavailable']);
        Http::assertNothingSent();
    }

    public function test_the_model_can_report_that_the_retrieved_article_is_insufficient(): void
    {
        $reply = $this->reply();
        $reply['output'][1]['content'][0]['text'] = 'NEEDS_HUMAN';
        Http::fake(['https://api.openai.com/v1/responses' => Http::response($reply)]);
        $this->get('/')->assertOk();

        $this->postJson('/chat/messages', ['message' => 'Who pays for return shipping?', 'turn_id' => Str::uuid()->toString()])
            ->assertOk()->assertJsonPath('needsHuman', true)
            ->assertJsonPath('messages.1.source.slug', 'returns-policy');

        $this->assertDatabaseHas('conversations', ['escalation_reason' => 'source_insufficient']);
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
