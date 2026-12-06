<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per question answered by the assistant: outcome, token usage and
 * estimated cost (for the daily budget). The question is stored with
 * personal data masked; the answer text, IP and user id are not stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_copilot_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->nullable()->constrained('support_copilot_conversations')->nullOnDelete();
            $table->string('channel', 8);
            $table->string('locale', 8);
            $table->string('customer_type', 16);
            $table->string('status', 32)->index();
            $table->string('reason', 48)->nullable();
            $table->text('question');
            $table->string('model')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('embedding_tokens')->default(0);
            $table->decimal('cost_eur', 12, 6)->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->jsonb('tools')->default('[]');
            $table->boolean('handoff_suggested')->default(false);
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_copilot_requests');
    }
};
