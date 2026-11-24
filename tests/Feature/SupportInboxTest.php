<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class SupportInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_routes_require_an_admin(): void
    {
        $this->get('/support')->assertRedirect('/support/login');
        $this->get('/support/login')->assertOk();

        $user = User::factory()->create();
        $this->from('/support/login')->post('/support/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($user)->get('/support')->assertForbidden();
        $this->post('/support/'.Str::uuid().'/reply', ['message' => 'Unauthorized'])->assertForbidden();
    }

    public function test_created_admin_can_sign_in_and_out(): void
    {
        $email = 'inbox@example.test';
        $password = 'local-test-password';
        $this->artisan('support:create-admin', ['email' => $email])
            ->expectsQuestion('Password (12 to 72 bytes)', $password)
            ->assertSuccessful();

        $this->post('/support/login', ['email' => $email, 'password' => $password])->assertRedirect('/support');
        $this->assertAuthenticated();
        $this->get('/support')->assertOk();
        $this->post('/support/logout')->assertRedirect('/support/login');
        $this->assertGuest();
    }

    public function test_admin_can_reply_and_resolve_a_handoff_visible_to_the_original_customer(): void
    {
        config(['services.openai.key' => 'test-key']);
        Http::preventStrayRequests();
        $this->get('/')->assertOk();
        $this->sendCustomerMessage('If I return it, am I guaranteed a refund?')->assertOk()->assertJsonPath('needsHuman', true);
        $case = DB::table('conversations')->first();

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get('/support')->assertOk()->assertSee($case->public_id);
        $this->get("/support/{$case->public_id}")->assertOk()->assertSee('am I guaranteed a refund?');
        $this->post("/support/{$case->public_id}/reply", ['message' => 'We can review your return.'])
            ->assertRedirect("/support/{$case->public_id}");
        $this->assertDatabaseHas('messages', ['conversation_id' => $case->id, 'role' => 'support', 'author_id' => $admin->id]);
        $this->get('/')->assertViewHas('initial', fn ($chat) => $chat['messages'][2]->body === 'We can review your return.');
        $this->post("/support/{$case->public_id}/resolve")->assertRedirect("/support/{$case->public_id}");
        $this->post("/support/{$case->public_id}/reply", ['message' => 'Late reply'])->assertConflict();
        $this->get('/support')->assertOk()->assertDontSee($case->public_id);
        $this->get('/support?status=resolved')->assertOk()->assertSee($case->public_id);
        $this->get('/')->assertViewHas('initial', fn ($chat) => $chat['resolved']);
        $this->sendCustomerMessage('Late customer message')->assertConflict()->assertJsonPath('resolved', true);

        $this->post('/chat/new')->assertRedirect('/');
        $this->get('/')->assertViewHas('initial', fn ($chat) => $chat['messages'] === [] && ! $chat['resolved']);
        $this->assertDatabaseCount('messages', 3);
        Http::assertNothingSent();
    }

    private function sendCustomerMessage(string $message): TestResponse
    {
        return $this->postJson('/chat/messages', ['message' => $message, 'turn_id' => Str::uuid()->toString()]);
    }
}
