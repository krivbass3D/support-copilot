<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The customer's rating of one answer (thumbs up / down, optional comment,
 * personal data masked). One row per answer; deleted with its request log row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_copilot_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->unique()->constrained('support_copilot_requests')->cascadeOnDelete();
            $table->string('rating', 8)->index();
            $table->text('comment')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_copilot_feedback');
    }
};
