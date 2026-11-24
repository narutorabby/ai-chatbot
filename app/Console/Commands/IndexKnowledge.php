<?php

namespace App\Console\Commands;

use App\Services\GeminiEmbeddings;
use App\Services\KnowledgeIndexer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class IndexKnowledge extends Command
{
    protected $signature = 'knowledge:index';

    protected $description = 'Generate embeddings for new or changed knowledge articles';

    public function handle(GeminiEmbeddings $embeddings, KnowledgeIndexer $indexer): int
    {
        if (! $embeddings->enabled()) {
            $this->error('Set GEMINI_API_KEY before indexing knowledge articles.');

            return self::FAILURE;
        }

        $indexed = 0;
        $failed = 0;
        foreach (DB::table('knowledge_articles')->where('status', 'published')->lazyById() as $article) {
            $result = $indexer->index($article);
            if ($result === 'indexed') {
                $indexed++;
            } elseif ($result !== 'current') {
                $this->warn("Could not index {$article->slug}.");
                $failed++;
            }
        }

        $this->info("Indexed {$indexed} articles.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
