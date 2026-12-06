<?php

use App\Shop\Support\LocalizedUrl;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Krivbass3d\SupportCopilot\Http\WidgetScriptController;

beforeEach(function () {
    $this->withoutVite();
    LocalizedUrl::flush();
    $this->seed(ShopSettingsSeeder::class);
});

/**
 * @return array<string, mixed>
 */
function widgetConfig(string $html): array
{
    preg_match("/id=\"support-copilot-widget\" data-config='([^']*)'/", $html, $match);

    return json_decode(html_entity_decode($match[1] ?? 'null'), true) ?? [];
}

it('mounts the chat widget on storefront pages in the page language', function () {
    foreach (['de' => 'Support-Assistent', 'en' => 'Support assistant'] as $locale => $title) {
        $html = $this->get("/{$locale}/".($locale === 'de' ? 'hilfe' : 'help'))->assertOk()->getContent();
        $config = widgetConfig($html);

        expect($config['endpoint'])->toBe(route('support-copilot.ask.stream'))
            ->and($config['locale'])->toBe($locale)
            ->and($config['signedIn'])->toBeFalse()
            ->and($config['strings']['title'])->toBe($title)
            ->and($config['privacyUrl'])->toMatch('#/(datenschutz|privacy)$#')
            ->and($config['loginUrl'])->not->toBeNull()
            ->and($config['handoffEndpoint'])->toBe(route('support-copilot.handoff'))
            ->and($config['conversationEndpoint'])->toBe(route('support-copilot.conversation'))
            ->and($config['strings']['handoff']['open'])->not->toBe('')
            ->and($html)->toContain(route('support-copilot.widget.js', ['v' => WidgetScriptController::version()]));
    }
});

it('can be switched off', function () {
    config(['support-copilot.widget.enabled' => false]);

    $this->get('/de/hilfe')->assertOk()->assertDontSee('support-copilot-widget', false);
});

it('serves the widget script with a revalidation tag', function () {
    $response = $this->get('/support-copilot/widget.js')->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('application/javascript')
        ->and($response->getContent())->toContain('support-copilot-widget');

    $this->get('/support-copilot/widget.js', ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
});
