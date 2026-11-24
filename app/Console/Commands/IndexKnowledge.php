<?php

namespace App\Console\Commands;

use App\Services\GeminiEmbeddings;
use App\Services\KnowledgeRetriever;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class IndexKnowledge extends Command
{
    protected $signature = 'knowledge:index';

    protected $description = 'Generate embeddings for new or changed knowledge articles';

    public function handle(GeminiEmbeddings $embeddings): int
    {
        if (! $embeddings->enabled()) {
            $this->error('Set GEMINI_API_KEY before indexing knowledge articles.');

            return self::FAILURE;
        }

        $indexed = 0;
        $failed = 0;
        foreach (DB::table('knowledge_articles')->lazyById() as $article) {
            $text = KnowledgeRetriever::articleText($article);
            $hash = hash('sha256', $text);
            if ($article->embedding !== null && $article->embedding_model === GeminiEmbeddings::MODEL
                && $article->embedding_content_hash === $hash) {
                continue;
            }

            $embedding = $embeddings->embed($text, 'RETRIEVAL_DOCUMENT');
            if ($embedding === null) {
                $this->warn("Embedding unavailable for {$article->slug}.");
                $failed++;

                continue;
            }

            $indexed += DB::table('knowledge_articles')->where('id', $article->id)
                ->where('title', $article->title)->where('body', $article->body)->update([
                    'embedding' => json_encode($embedding, JSON_THROW_ON_ERROR),
                    'embedding_model' => GeminiEmbeddings::MODEL,
                    'embedding_content_hash' => $hash,
                ]);
        }

        $this->info("Indexed {$indexed} articles.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
