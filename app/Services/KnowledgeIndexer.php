<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class KnowledgeIndexer
{
    public function __construct(private GeminiEmbeddings $embeddings) {}

    public function index(object $article): string
    {
        $text = KnowledgeRetriever::articleText($article);
        $hash = hash('sha256', $text);
        if ($article->embedding !== null && $article->embedding_model === GeminiEmbeddings::MODEL
            && $article->embedding_content_hash === $hash) {
            return 'current';
        }

        $embedding = $this->embeddings->embed($text, 'RETRIEVAL_DOCUMENT');
        if ($embedding === null) {
            return 'unavailable';
        }

        $updated = DB::table('knowledge_articles')->where('id', $article->id)
            ->where('title', $article->title)->where('body', $article->body)->where('status', $article->status)
            ->update([
                'embedding' => json_encode($embedding, JSON_THROW_ON_ERROR),
                'embedding_model' => GeminiEmbeddings::MODEL,
                'embedding_content_hash' => $hash,
            ]);

        return $updated === 1 ? 'indexed' : 'changed';
    }
}
