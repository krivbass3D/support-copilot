<?php

namespace Krivbass3d\SupportCopilot\Embeddings;

interface Embedder
{
    /**
     * False when no embeddings provider is configured: search then uses
     * keyword signals only.
     */
    public function enabled(): bool;

    /**
     * Identifier stored with each chunk, e.g. "gemini/gemini-embedding-001@768".
     */
    public function model(): ?string;

    /**
     * @param  list<string>  $texts
     * @return list<list<float>> one vector per text, in order
     */
    public function embedDocuments(array $texts): array;

    /**
     * @return list<float>|null
     */
    public function embedQuery(string $text): ?array;
}
