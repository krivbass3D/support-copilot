<?php

use Illuminate\Support\Facades\Gate;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Http\DebugAccess;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Tests\Fixtures\User;

beforeEach(function () {
    $service = Mockery::mock(AnswerService::class);
    $service->allows('ask')->andReturnUsing(fn (string $question, string $locale) => new Answer(
        AnswerStatus::Answered,
        'Die Lieferung dauert 1–3 Werktage [1].',
        $locale,
        [new Citation(1, 'Lieferzeiten', '/de/hilfe/versand#lieferzeiten', 'help', 'versand#lieferzeiten')],
        debug: ['secret' => 'internal'],
    ));
    app()->instance(AnswerService::class, $service);
});

it('answers a question as JSON without a CSRF token', function () {
    config(['app.debug' => false]);

    $response = $this->postJson('/support-copilot/ask', ['question' => 'Wie lange dauert die Lieferung?', 'locale' => 'de'])
        ->assertOk();

    $token = $response->json('conversation');

    expect($token)->toBeString()->toHaveLength(40);

    $response->assertExactJson([
        'status' => 'answered',
        'locale' => 'de',
        'text' => 'Die Lieferung dauert 1–3 Werktage [1].',
        'citations' => [['number' => 1, 'title' => 'Lieferzeiten', 'url' => '/de/hilfe/versand#lieferzeiten', 'source' => 'help']],
        'products' => [],
        'orders' => [],
        'handoff_suggested' => false,
        'conversation' => $token,
        'request' => $response->json('request'),
    ]);

    expect($response->json('request'))->toBeInt();
});

it('returns debug data only with the flag and for users the gate allows, never for APP_DEBUG alone', function () {
    $ask = fn () => $this->postJson('/support-copilot/ask', ['question' => 'Wie lange dauert die Lieferung?'])->assertOk();
    $admin = User::factory()->create();
    $customer = User::factory()->create();

    config(['app.debug' => true, 'support-copilot.debug_output' => false]);
    $ask()->assertJsonMissingPath('debug');

    // Flag on, but no gate defined: nobody gets it.
    config(['support-copilot.debug_output' => true]);
    $ask()->assertJsonMissingPath('debug');

    Gate::define(DebugAccess::ABILITY, fn (User $user) => $user->is($admin));

    $ask()->assertJsonMissingPath('debug');
    $this->actingAs($customer);
    $ask()->assertJsonMissingPath('debug');
    $this->actingAs($admin);
    $ask()->assertJsonPath('debug.secret', 'internal');

    $events = $this->post('/support-copilot/ask/stream', ['question' => 'Wie lange dauert die Lieferung?'])->streamedContent();
    expect($events)->toContain('"debug":{"secret":"internal"}');

    $this->actingAs($customer);
    $events = $this->post('/support-copilot/ask/stream', ['question' => 'Wie lange dauert die Lieferung?'])->streamedContent();
    expect($events)->toContain('event: done')->not->toContain('"debug"');
});

it('uses the default locale', function () {
    $this->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])
        ->assertOk()
        ->assertJsonPath('locale', 'de');
});

it('validates the question and locale', function (array $payload, string $field) {
    $this->postJson('/support-copilot/ask', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'missing question' => [[], 'question'],
    'too long' => [['question' => str_repeat('a', 501)], 'question'],
    'unknown locale' => [['question' => 'Lieferzeit?', 'locale' => 'fr'], 'locale'],
]);

it('is rate limited', function () {
    config(['support-copilot.limits.requests_per_minute' => 2]);

    $this->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])->assertOk();
    $this->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])->assertOk();
    $this->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])->assertTooManyRequests();
});

/**
 * Service mock that records the customer context it was asked with.
 */
function contextRecordingService(?CustomerContext &$seen): void
{
    $service = Mockery::mock(AnswerService::class);
    $service->allows('ask')->andReturnUsing(function (string $question, string $locale, CustomerContext $customer) use (&$seen) {
        $seen = $customer;

        return new Answer(AnswerStatus::Answered, 'ok', $locale);
    });
    $service->allows('verificationFailed')->andReturnUsing(fn (string $locale) => new Answer(AnswerStatus::OrderNotFound, 'not found', $locale));
    app()->instance(AnswerService::class, $service);

    $gateway = Mockery::mock(OrderGateway::class);
    $gateway->allows('verifyGuest')->andReturnUsing(fn (string $reference, string $email) => $reference === 'WH-AAAAAA' && $email === 'a@example.test' ? 'WH-AAAAAA' : null);
    app()->instance(OrderGateway::class, $gateway);
}

it('asks as anonymous, as a verified guest, or as the signed-in user', function () {
    $seen = null;
    contextRecordingService($seen);

    $this->postJson('/support-copilot/ask', ['question' => 'Wo ist mein Paket?'])->assertOk();
    expect($seen->isAnonymous())->toBeTrue();

    $this->postJson('/support-copilot/ask', ['question' => 'Wo ist mein Paket?', 'order' => 'WH-AAAAAA', 'email' => 'a@example.test'])->assertOk();
    expect($seen->verifiedReference)->toBe('WH-AAAAAA')->and($seen->isUser())->toBeFalse();

    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/support-copilot/ask', ['question' => 'Wo ist mein Paket?', 'order' => 'WH-ZZZZZZ', 'email' => 'x@example.test'])->assertOk();
    expect($seen->userId)->toBe($user->id);
});

it('answers a failed guest check without saying which field was wrong and limits attempts', function () {
    $seen = null;
    contextRecordingService($seen);
    config(['support-copilot.orders.guest_attempts_per_minute' => 2]);

    $payload = ['question' => 'Wo ist mein Paket?', 'order' => 'WH-AAAAAA', 'email' => 'wrong@example.test'];

    $this->postJson('/support-copilot/ask', $payload)->assertOk()->assertJsonPath('status', 'order_not_found');
    $this->postJson('/support-copilot/ask', $payload)->assertOk()->assertJsonPath('status', 'order_not_found');
    $this->postJson('/support-copilot/ask', $payload)->assertTooManyRequests();

    expect($seen)->toBeNull();
});

it('requires order number and e-mail together', function () {
    $this->postJson('/support-copilot/ask', ['question' => 'Wo ist mein Paket?', 'order' => 'WH-AAAAAA'])
        ->assertUnprocessable()->assertJsonValidationErrors('email');
});
