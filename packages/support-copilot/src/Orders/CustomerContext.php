<?php

namespace Krivbass3d\SupportCopilot\Orders;

/**
 * Who is asking, as established by the application before the model runs:
 * a signed-in customer, a guest who proved one order (order number + e-mail),
 * or nobody. The model never sees or changes this; order tools only return
 * orders this context may see.
 */
final readonly class CustomerContext
{
    private function __construct(
        public ?int $userId = null,
        public ?string $verifiedReference = null,
    ) {}

    public static function anonymous(): self
    {
        return new self;
    }

    public static function user(int $userId): self
    {
        return new self(userId: $userId);
    }

    /**
     * A guest whose order number and e-mail address matched (normalized reference).
     */
    public static function guestOrder(string $reference): self
    {
        return new self(verifiedReference: $reference);
    }

    public function isAnonymous(): bool
    {
        return $this->userId === null && $this->verifiedReference === null;
    }

    public function isUser(): bool
    {
        return $this->userId !== null;
    }

    /**
     * Description for the model; contains no personal data.
     */
    public function describe(): string
    {
        return match (true) {
            $this->userId !== null => 'The customer is signed in. Order tools return only this customer\'s orders.',
            $this->verifiedReference !== null => "The customer is a guest verified for order {$this->verifiedReference} only.",
            default => 'The customer is not signed in and has not verified an order. No order data is available.',
        };
    }
}
