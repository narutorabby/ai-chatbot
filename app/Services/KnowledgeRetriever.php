<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class KnowledgeRetriever
{
    public function retrieve(string $question): ?array
    {
        // This first checkpoint matches common phrases for the single seeded article.
        if (! preg_match('/\b(?:returns?|returning|send it back|send my luggage back)\b/i', $question)) {
            return null;
        }

        $article = DB::table('knowledge_articles')
            ->where('slug', 'returns-policy')
            ->first(['slug', 'title', 'body']);

        return $article === null ? null : (array) $article;
    }
}
