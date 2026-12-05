<?php

namespace Krivbass3d\SupportCopilot\Embeddings;

/**
 * Used when no embeddings provider is configured (no API key).
 */
class NullEmbedder implements Embedder
{
    public function enabled(): bool
    {
        return false;
    }

    public function model(): ?string
    {
        return null;
    }

    public function embedDocuments(array $texts): array
    {
        return [];
    }

    public function embedQuery(string $text): ?array
    {
        return null;
    }
}
