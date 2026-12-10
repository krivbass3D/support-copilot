<?php

use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Tests\Fixtures\User;

beforeEach(function () {
    $service = Mockery::mock(AnswerService::class);
    $service->allows('ask')->andReturnUsing(fn (string $question, string $locale) => new Answer(AnswerStatus::Answered, 'Ok.', $locale));
    app()->instance(AnswerService::class, $service);

    config(['support-copilot.limits.requests_per_minute' => 100]);
});

it('limits the questions of one visitor per day', function () {
    config(['support-copilot.limits.visitor_questions_per_day' => 2]);

    $ask = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?']);

    $ask('203.0.113.1')->assertOk();
    $ask('203.0.113.1')->assertOk();
    $ask('203.0.113.1')->assertTooManyRequests()->assertJson(['code' => 'daily_limit']);

    // Another visitor still has the full quota.
    $ask('203.0.113.2')->assertOk();
});

it('counts the streaming endpoint too', function () {
    config(['support-copilot.limits.visitor_questions_per_day' => 1]);

    $this->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])->assertOk();
    $this->post('/support-copilot/ask/stream', ['question' => 'Lieferzeit?'], ['Accept' => 'text/event-stream'])
        ->assertTooManyRequests();
});

it('counts a signed-in user by id, not by IP', function () {
    config(['support-copilot.limits.visitor_questions_per_day' => 1]);

    $user = User::query()->create(['name' => 'Kim', 'email' => 'kim@example.test', 'password' => 'secret']);

    $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
        ->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])->assertOk();
    $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '203.0.113.6'])
        ->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])->assertTooManyRequests();
});

it('has no daily limit by default', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])->assertOk();
    }
});
