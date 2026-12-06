<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat conversations (for follow-up questions and the operator queue) and
 * their messages. Customer text is stored with personal data masked; the
 * contact e-mail of a handoff is stored encrypted. The widget only knows a
 * random token, the table keeps its SHA-256 hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_copilot_conversations', function (Blueprint $table) {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->string('locale', 8);
            $table->string('customer_type', 16)->default('anonymous');
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('order_reference', 32)->nullable();

            // Handoff to a human operator: null = none requested.
            $table->string('handoff_status', 16)->nullable()->index();
            $table->string('handoff_reason', 16)->nullable();
            $table->text('handoff_note')->nullable();
            $table->text('contact_email')->nullable();
            $table->timestamp('handoff_requested_at')->nullable();
            $table->unsignedBigInteger('assignee_id')->nullable();
            $table->string('assignee_name')->nullable();
            $table->timestamp('resolved_at')->nullable();

            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
        });

        Schema::create('support_copilot_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('support_copilot_conversations')->cascadeOnDelete();
            $table->string('role', 16);
            $table->text('content');
            $table->string('status', 32)->nullable();
            $table->string('author_name')->nullable();
            $table->jsonb('meta')->default('{}');
            $table->timestamp('created_at')->nullable();

            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_copilot_messages');
        Schema::dropIfExists('support_copilot_conversations');
    }
};
