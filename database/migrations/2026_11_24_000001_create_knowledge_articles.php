<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_articles', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('body');
            $table->timestamps();
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->json('source')->nullable();
        });

        DB::table('knowledge_articles')->insert([
            'slug' => 'returns-policy',
            'title' => 'Trailcase Returns Policy',
            'body' => 'You can request a return within 30 calendar days of delivery. Luggage must be unused and in its original packaging. Contact Trailcase support with your order reference to start a return.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('source');
        });

        Schema::dropIfExists('knowledge_articles');
    }
};
