<?php

namespace Krivbass3d\SupportCopilot\Answering;

/**
 * Price and availability of one product, as the shop shows them right now.
 */
final readonly class ProductFact
{
    public function __construct(
        public int $productId,
        public string $name,
        public ?string $url,
        public string $price,
        public string $availability,
        public string $availabilityStatus,
    ) {}

    /**
     * @return array{product_id: int, name: string, url: string|null, price: string, availability: string, availability_status: string}
     */
    public function toArray(): array
    {
        return [
            'product_id' => $this->productId,
            'name' => $this->name,
            'url' => $this->url,
            'price' => $this->price,
            'availability' => $this->availability,
            'availability_status' => $this->availabilityStatus,
        ];
    }
}
