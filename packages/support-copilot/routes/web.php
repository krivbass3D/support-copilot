<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Krivbass3d\SupportCopilot\Http\AskController;

Route::get('/health', fn () => response()->json(['status' => 'ok']))->name('health');

// Stateless question endpoint: no session data is read or changed, so CSRF is
// not needed; abuse is limited by the "support-copilot" rate limiter.
Route::post('/ask', AskController::class)
    ->middleware('throttle:support-copilot')
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->name('ask');
