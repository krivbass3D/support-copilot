<?php

use Krivbass3d\SupportCopilot\Answering\AnswerAgent;
use Laravel\Ai\PendingStep;
use Laravel\Ai\ToolChoice;

it('answers in the language of the question and falls back to the shop locale', function (string $locale, string $fallback) {
    $instructions = (new AnswerAgent(locale: $locale))->instructions();

    expect($instructions)->toContain("Write in the language of the customer's question")
        ->and($instructions)->toContain("write in {$fallback}");
})->with([
    'German shop' => ['de', 'German'],
    'English shop' => ['en', 'English'],
    'unknown locale' => ['fr', 'English'],
]);

/*
| Regression: with several order tools Flash-Lite repeated tool calls until
| the step limit and answered nothing. After $toolRounds steps, or on the
| last step, the agent must forbid tools so the model has to answer.
| See docs/BUG_RULES.md, row 3.
*/
function toolChoiceAt(int $number, bool $final = false, array $tools = ['get_order']): ?string
{
    $step = new PendingStep(
        number: $number,
        isFinalStep: $final,
        provider: 'fake',
        model: 'fake',
        instructions: null,
        messages: [],
        tools: $tools,
        schema: null,
        options: null,
    );

    $middleware = (new AnswerAgent(toolRounds: 2))->middleware()[0];

    return $middleware($step, fn (PendingStep $step) => $step)->options?->toolChoice?->mode;
}

it('lets the model call tools during the first rounds', function () {
    expect(toolChoiceAt(0))->toBeNull()
        ->and(toolChoiceAt(1))->toBeNull();
});

it('forbids tool calls after the tool round limit so the model must answer', function () {
    expect(toolChoiceAt(2))->toBe(ToolChoice::none)
        ->and(toolChoiceAt(5))->toBe(ToolChoice::none);
});

it('forbids tool calls on the final step even before the limit', function () {
    expect(toolChoiceAt(0, final: true))->toBe(ToolChoice::none);
});

it('leaves steps without tools untouched', function () {
    expect(toolChoiceAt(3, tools: []))->toBeNull();
});
