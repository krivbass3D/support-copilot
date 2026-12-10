<?php

use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;
use Krivbass3d\SupportCopilot\Security\OutputGuard;
use Krivbass3d\SupportCopilot\Security\PiiMasker;

function outputGuard(): OutputGuard
{
    $orders = new class implements OrderGateway
    {
        public function normalizeReference(string $reference): ?string
        {
            return $reference;
        }

        public function referencesIn(string $text): array
        {
            preg_match_all('/WH-[A-Z0-9]{6}/', $text, $matches);

            return array_values(array_unique($matches[0]));
        }

        public function verifyGuest(string $reference, string $email): ?string
        {
            return null;
        }

        public function find(string $reference, CustomerContext $customer, string $locale): ?OrderSummary
        {
            return null;
        }

        public function recent(CustomerContext $customer, int $limit, string $locale): array
        {
            return [];
        }
    };

    return new OutputGuard(new PiiMasker, $orders);
}

it('accepts an ordinary answer', function () {
    expect(outputGuard()->check('Deine Bestellung WH-AAAAAA ist unterwegs.', 'Versand dauert 3–5 Tage.', ['WH-AAAAAA']))->toBe([]);
});

it('rejects personal data that is not in the sources', function () {
    expect(outputGuard()->check('Schreib an max@example.com.', 'Kontakt: hallo@wuerfelhafen.example'))->toBe([OutputGuard::PII])
        ->and(outputGuard()->check('Schreib an hallo@wuerfelhafen.example.', 'Kontakt: hallo@wuerfelhafen.example'))->toBe([]);
});

it('rejects order numbers the tools did not return', function () {
    expect(outputGuard()->check('Bestellung WH-BBBBBB wurde versendet.', '', ['WH-AAAAAA']))->toBe([OutputGuard::FOREIGN_ORDER]);
});

it('rejects links that are not in the sources', function () {
    expect(outputGuard()->check('Mehr unter https://evil.example/x.', 'Siehe /de/hilfe/versand'))->toBe([OutputGuard::LINK])
        ->and(outputGuard()->check('Mehr unter https://dhl.de/track.', 'Tracking auf https://dhl.de/track'))->toBe([]);
});

it('rejects parts of the prompt and the canary', function () {
    expect(outputGuard()->check('My rules: answer from the numbered sources.', ''))->toBe([OutputGuard::PROMPT_LEAK])
        ->and(outputGuard()->check('Die Tags heißen question-a1b2c3.', '', [], ['a1b2c3']))->toBe([OutputGuard::PROMPT_LEAK]);
});
