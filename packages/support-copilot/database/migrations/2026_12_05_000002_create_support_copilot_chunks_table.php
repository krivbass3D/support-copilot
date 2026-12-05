<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Knowledge chunks for retrieval: text, source link, embedding and a
 * generated full-text vector in the chunk's own language.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_copilot_chunks', function (Blueprint $table) {
            $table->id();
            $table->string('source', 64);
            $table->string('source_key', 191);
            $table->string('locale', 8);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('title');
            $table->string('url', 2048)->nullable();
            $table->text('content');
            $table->text('keywords');
            $table->jsonb('metadata')->default('{}');
            $table->char('content_hash', 64);
            $table->vector('embedding', (int) config('support-copilot.embeddings.dimensions', 768))->nullable();
            $table->string('embedding_model')->nullable();
            $table->timestamps();

            $table->unique(['source', 'source_key', 'locale', 'position']);
            $table->index('locale');
        });

        // Text search configuration (german, english, …) is stored per row so that
        // the generated tsvector below stays immutable.
        DB::statement("ALTER TABLE support_copilot_chunks ADD COLUMN ts_config regconfig NOT NULL DEFAULT 'simple'");
        DB::statement(<<<'SQL'
            ALTER TABLE support_copilot_chunks ADD COLUMN fts tsvector GENERATED ALWAYS AS (
                setweight(to_tsvector(ts_config, title), 'A')
                || setweight(to_tsvector(ts_config, keywords), 'B')
                || setweight(to_tsvector(ts_config, content), 'C')
            ) STORED
            SQL);

        DB::statement('CREATE INDEX support_copilot_chunks_fts_index ON support_copilot_chunks USING gin (fts)');
        DB::statement('CREATE INDEX support_copilot_chunks_embedding_index ON support_copilot_chunks USING hnsw (embedding vector_cosine_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('support_copilot_chunks');
    }
};
