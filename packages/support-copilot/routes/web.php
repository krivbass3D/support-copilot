<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Krivbass3d\SupportCopilot\Http\AskController;
use Krivbass3d\SupportCopilot\Http\AskStreamController;
use Krivbass3d\SupportCopilot\Http\ConversationController;
use Krivbass3d\SupportCopilot\Http\FeedbackController;
use Krivbass3d\SupportCopilot\Http\HandoffController;
use Krivbass3d\SupportCopilot\Http\MetricsController;
use Krivbass3d\SupportCopilot\Http\WidgetConfigController;
use Krivbass3d\SupportCopilot\Http\WidgetScriptController;

Route::get('/health', fn () => response()->json(['status' => 'ok']))->name('health');

// Public quality page (eval metrics + request log aggregates); off via support-copilot.eval.metrics_page.
Route::get('/metrics/{locale?}', MetricsController::class)
    ->where('locale', implode('|', array_map(fn ($locale) => preg_quote((string) $locale, '/'), (array) config('support-copilot.locales', ['de']))))
    ->name('metrics');

// Question endpoint: read-only. It reads the signed-in user from the session
// but changes nothing, and other sites cannot read the JSON response (no CORS),
// so CSRF is not needed; abuse is limited by the "support-copilot" rate limiter
// (per minute) and "support-copilot-daily" (questions per visitor and day).
Route::post('/ask', AskController::class)
    ->middleware(['throttle:support-copilot', 'throttle:support-copilot-daily'])
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('ask');

// The same answer as Server-Sent Events, for the chat widget.
Route::post('/ask/stream', AskStreamController::class)
    ->middleware(['throttle:support-copilot', 'throttle:support-copilot-daily'])
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('ask.stream');

// Chat widget script (no build step in the host app) and, for the one-line
// embed without the Blade component, its config.
Route::get('/widget.js', WidgetScriptController::class)->name('widget.js');
Route::get('/widget/config', WidgetConfigController::class)
    ->middleware('throttle:support-copilot-poll')
    ->name('widget.config');

// Handoff to a human operator. Changes only the conversation behind the
// random token the widget holds (another site cannot know it), so CSRF is
// not needed here either.
Route::post('/handoff', HandoffController::class)
    ->middleware('throttle:support-copilot')
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('handoff');

// Thumbs up / down on an answer. Like the handoff, it changes only data
// behind the conversation token, so CSRF is not needed. Uses the poll
// limiter, so ratings never eat into the question quota.
Route::post('/feedback', FeedbackController::class)
    ->middleware('throttle:support-copilot-poll')
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('feedback');

// Handoff status and operator replies for the widget (token in the body, not the URL).
Route::post('/conversation', ConversationController::class)
    ->middleware('throttle:support-copilot-poll')
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('conversation');
