<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Krivbass3d\SupportCopilot\Http\AskController;

Route::get('/health', fn () => response()->json(['status' => 'ok']))->name('health');

// Question endpoint: read-only. It reads the signed-in user from the session
// but changes nothing, and other sites cannot read the JSON response (no CORS),
// so CSRF is not needed; abuse is limited by the "support-copilot" rate limiter.
Route::post('/ask', AskController::class)
    ->middleware('throttle:support-copilot')
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('ask');
