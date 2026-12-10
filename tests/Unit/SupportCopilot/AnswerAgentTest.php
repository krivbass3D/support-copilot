<?php

use Krivbass3d\SupportCopilot\Answering\AnswerAgent;

it('answers in the language of the question and falls back to the shop locale', function (string $locale, string $fallback) {
    $instructions = (new AnswerAgent(locale: $locale))->instructions();

    expect($instructions)->toContain("Write in the language of the customer's question")
        ->and($instructions)->toContain("write in {$fallback}");
})->with([
    'German shop' => ['de', 'German'],
    'English shop' => ['en', 'English'],
    'unknown locale' => ['fr', 'English'],
]);
