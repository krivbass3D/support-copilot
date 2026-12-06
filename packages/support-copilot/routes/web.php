<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Krivbass3d\SupportCopilot\Http\AskController;
use Krivbass3d\SupportCopilot\Http\AskStreamController;
use Krivbass3d\SupportCopilot\Http\ConversationController;
use Krivbass3d\SupportCopilot\Http\HandoffController;
use Krivbass3d\SupportCopilot\Http\WidgetScriptController;

Route::get('/health', fn () => response()->json(['status' => 'ok']))->name('health');

// Question endpoint: read-only. It reads the signed-in user from the session
// but changes nothing, and other sites cannot read the JSON response (no CORS),
// so CSRF is not needed; abuse is limited by the "support-copilot" rate limiter.
Route::post('/ask', AskController::class)
    ->middleware('throttle:support-copilot')
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('ask');

// The same answer as Server-Sent Events, for the chat widget.
Route::post('/ask/stream', AskStreamController::class)
    ->middleware('throttle:support-copilot')
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('ask.stream');

// Chat widget script (no build step in the host app).
Route::get('/widget.js', WidgetScriptController::class)->name('widget.js');

// Handoff to a human operator. Changes only the conversation behind the
// random token the widget holds (another site cannot know it), so CSRF is
// not needed here either.
Route::post('/handoff', HandoffController::class)
    ->middleware('throttle:support-copilot')
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('handoff');

// Handoff status and operator replies for the widget (token in the body, not the URL).
Route::post('/conversation', ConversationController::class)
    ->middleware('throttle:support-copilot-poll')
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('conversation');
