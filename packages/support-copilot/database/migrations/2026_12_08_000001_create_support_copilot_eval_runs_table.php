<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Results of `copilot:eval`: metrics, thresholds and per-case results of
 * each run (questions come from the eval set, no customer data).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_copilot_eval_runs', function (Blueprint $table) {
            $table->id();
            $table->string('mode', 8);
            $table->string('model')->nullable();
            $table->unsignedSmallInteger('cases');
            $table->unsignedSmallInteger('passed');
            $table->boolean('thresholds_passed');
            $table->jsonb('metrics');
            $table->jsonb('thresholds');
            $table->jsonb('results');
            $table->string('git_ref', 64)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_copilot_eval_runs');
    }
};
