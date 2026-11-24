<?php

namespace App\Http\Controllers;

use App\Services\GeminiEmbeddings;
use App\Services\KnowledgeIndexer;
use App\Services\KnowledgeRetriever;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class SupportKnowledgeController extends Controller
{
    public function index(): View
    {
        return view('support.knowledge.index', [
            'articles' => DB::table('knowledge_articles')->orderBy('title')->orderBy('id')
                ->select('id', 'title', 'status', 'updated_at')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('support.knowledge.form', ['article' => null, 'embeddingStatus' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedArticle($request);
        $id = DB::table('knowledge_articles')->insertGetId([
            ...$data,
            'slug' => Str::uuid()->toString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return to_route('support.knowledge.edit', $id)->with('status', 'Article created.');
    }

    public function edit(int $article, GeminiEmbeddings $embeddings): View
    {
        $entry = $this->article($article);
        $current = $entry->embedding !== null && $entry->embedding_model === GeminiEmbeddings::MODEL
            && $entry->embedding_content_hash === hash('sha256', KnowledgeRetriever::articleText($entry));

        return view('support.knowledge.form', [
            'article' => $entry,
            'embeddingStatus' => $current ? 'Current' : 'Needs indexing',
            'canIndex' => $embeddings->enabled() && $entry->status === 'published',
        ]);
    }

    public function update(Request $request, int $article): RedirectResponse
    {
        $this->article($article);
        DB::table('knowledge_articles')->where('id', $article)->update([
            ...$this->validatedArticle($request),
            'updated_at' => now(),
        ]);

        return to_route('support.knowledge.edit', $article)->with('status', 'Article saved.');
    }

    public function reindex(int $article, GeminiEmbeddings $embeddings, KnowledgeIndexer $indexer): RedirectResponse
    {
        $entry = $this->article($article);
        if (! $embeddings->enabled() || $entry->status !== 'published') {
            return to_route('support.knowledge.edit', $article)
                ->withErrors(['embedding' => 'Indexing requires a published article and GEMINI_API_KEY.']);
        }

        $result = $indexer->index($entry);
        $redirect = to_route('support.knowledge.edit', $article);

        return match ($result) {
            'indexed' => $redirect->with('status', 'Embedding indexed.'),
            'current' => $redirect->with('status', 'The embedding is already current.'),
            'changed' => $redirect->withErrors(['embedding' => 'The article changed during indexing. Try again.']),
            default => $redirect->withErrors(['embedding' => 'The embedding service is temporarily unavailable. Try again.']),
        };
    }

    private function article(int $id): object
    {
        $article = DB::table('knowledge_articles')->where('id', $id)->first();
        abort_if($article === null, 404);

        return $article;
    }

    private function validatedArticle(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:2000'],
            'status' => ['required', 'in:draft,published,archived'],
        ]);
    }
}
