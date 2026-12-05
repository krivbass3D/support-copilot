<?php

namespace Krivbass3d\SupportCopilot\Answering;

use Krivbass3d\SupportCopilot\Models\Chunk;

/**
 * A numbered source the answer refers to as [n].
 */
final readonly class Citation
{
    public function __construct(
        public int $number,
        public string $title,
        public ?string $url,
        public string $source,
        public string $sourceKey,
        public ?int $productId = null,
    ) {}

    public static function fromChunk(int $number, Chunk $chunk): self
    {
        $productId = $chunk->metadata['product_id'] ?? null;

        return new self(
            number: $number,
            title: $chunk->title,
            url: $chunk->url,
            source: $chunk->source,
            sourceKey: $chunk->source_key,
            productId: is_numeric($productId) ? (int) $productId : null,
        );
    }

    /**
     * @return array{number: int, title: string, url: string|null, source: string}
     */
    public function toArray(): array
    {
        return [
            'number' => $this->number,
            'title' => $this->title,
            'url' => $this->url,
            'source' => $this->source,
        ];
    }
}
