<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\KnowledgeRetriever;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SupportKnowledgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_can_manage_articles(): void
    {
        $this->get('/support/knowledge')->assertRedirect('/support/login');
        $this->actingAs(User::factory()->create())->post('/support/knowledge', [
            'title' => 'Shipping', 'body' => 'Five days.', 'status' => 'published',
        ])->assertForbidden();
        $this->assertDatabaseMissing('knowledge_articles', ['title' => 'Shipping']);
    }

    public function test_article_publication_and_reindexing_control_retrieval(): void
    {
        config(['services.gemini_embeddings.key' => 'test-key']);
        Http::preventStrayRequests();
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-embedding-001:embedContent'
                => Http::response(['embedding' => ['values' => [1, 0]]]),
        ]);
        $article = ['title' => 'Shipping', 'body' => 'Five days.', 'status' => 'draft'];
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get('/support/knowledge/new')->assertOk();
        $this->post('/support/knowledge', $article)->assertRedirect();
        $id = DB::table('knowledge_articles')->where('title', 'Shipping')->value('id');
        $path = "/support/knowledge/$id";
        $this->get($path)->assertOk()->assertSee('Needs indexing');
        $this->post("$path/index")->assertSessionHasErrors('embedding');
        Http::assertNothingSent();

        $article['status'] = 'published';
        $this->put($path, $article)->assertRedirect($path);
        $this->post("$path/index")->assertSessionHas('status', 'Embedding indexed.');
        $retriever = app(KnowledgeRetriever::class);
        $this->assertSame('Five days.', $retriever->retrieve('When will my package arrive?')['body']);

        $article['body'] = 'Ten days.';
        $this->put($path, $article)->assertRedirect($path);
        $this->get($path)->assertSee('Needs indexing');
        $this->assertNull($retriever->retrieve('When will my package arrive?'));
        $this->post("$path/index")->assertSessionHas('status', 'Embedding indexed.');
        $this->assertSame('Ten days.', $retriever->retrieve('When will my package arrive?')['body']);

        $article['status'] = 'archived';
        $this->put($path, $article)->assertRedirect($path);
        $this->assertNull($retriever->retrieve('When will my package arrive?'));
        Http::assertSentCount(4);
    }

    public function test_archiving_the_seed_article_also_disables_its_phrase_match(): void
    {
        DB::table('knowledge_articles')->where('slug', 'returns-policy')->update(['status' => 'archived']);

        $this->assertNull(app(KnowledgeRetriever::class)->retrieve('What is your returns policy?'));
    }
}
