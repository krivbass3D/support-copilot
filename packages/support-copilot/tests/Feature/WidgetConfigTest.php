<?php

use Krivbass3d\SupportCopilot\Tests\Fixtures\User;

it('serves the widget config for the one-line embed', function () {
    $response = $this->getJson('/support-copilot/widget/config?locale=en')->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->json('locale'))->toBe('en')
        ->and($response->json('endpoint'))->toEndWith('/support-copilot/ask/stream')
        ->and($response->json('signedIn'))->toBeFalse()
        ->and($response->json('strings.send'))->toBeString();
});

it('falls back to a supported locale', function () {
    expect($this->getJson('/support-copilot/widget/config?locale=xx')->assertOk()->json('locale'))
        ->toBeIn((array) config('support-copilot.locales'));
});

it('tells the widget that the visitor is signed in', function () {
    $user = User::query()->create(['name' => 'Kim', 'email' => 'kim@example.test', 'password' => 'secret']);

    $this->actingAs($user)->getJson('/support-copilot/widget/config')->assertOk()->assertJson(['signedIn' => true, 'loginUrl' => null]);
});

it('has no config when the widget is off', function () {
    config(['support-copilot.widget.enabled' => false]);

    $this->getJson('/support-copilot/widget/config')->assertNotFound();
});
