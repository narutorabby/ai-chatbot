<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_articles', function (Blueprint $table) {
            $table->json('embedding')->nullable();
            $table->string('embedding_model')->nullable();
            $table->string('embedding_content_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_articles', function (Blueprint $table) {
            $table->dropColumn(['embedding', 'embedding_model', 'embedding_content_hash']);
        });
    }
};
