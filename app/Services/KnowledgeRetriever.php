<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class KnowledgeRetriever
{
    public function __construct(private GeminiEmbeddings $embeddings) {}

    public static function articleText(object $article): string
    {
        return $article->title."\n\n".$article->body;
    }

    public function retrieve(string $question): ?array
    {
        if ($this->embeddings->enabled()) {
            $articles = DB::table('knowledge_articles')->where('status', 'published')->where('embedding_model', GeminiEmbeddings::MODEL)
                ->whereNotNull('embedding')->orderBy('id')->get()
                ->filter(fn ($article) => $article->embedding_content_hash === hash('sha256', self::articleText($article)));

            if ($articles->isNotEmpty() && ($query = $this->embeddings->embed($question, 'RETRIEVAL_QUERY')) !== null) {
                $best = null;
                $bestScore = config('services.gemini_embeddings.min_similarity');
                foreach ($articles as $article) {
                    $score = $this->cosineSimilarity($query, json_decode($article->embedding, true));
                    if ($score !== null && $score >= $bestScore && ($best === null || $score > $bestScore)) {
                        $best = ['slug' => $article->slug, 'title' => $article->title, 'body' => $article->body];
                        $bestScore = $score;
                    }
                }

                return $best;
            }
        }

        // This first checkpoint matches common phrases for the single seeded article.
        if (! preg_match('/\b(?:returns?|returning|send it back|send my luggage back)\b/i', $question)) {
            return null;
        }

        $article = DB::table('knowledge_articles')
            ->where('status', 'published')
            ->where('slug', 'returns-policy')
            ->first(['slug', 'title', 'body']);

        return $article === null ? null : (array) $article;
    }

    private function cosineSimilarity(array $query, ?array $document): ?float
    {
        if (count($query) !== count($document ?? [])) {
            return null;
        }

        $dot = $queryNorm = $documentNorm = 0.0;
        foreach ($query as $index => $value) {
            $component = $document[$index];
            $dot += $value * $component;
            $queryNorm += $value ** 2;
            $documentNorm += $component ** 2;
        }

        return $queryNorm > 0 && $documentNorm > 0 ? $dot / sqrt($queryNorm * $documentNorm) : null;
    }
}
