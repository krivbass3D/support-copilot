<?php

namespace Krivbass3d\SupportCopilot\Answering;

/**
 * Default when the host app binds no ProductFacts: answers carry no product data.
 */
final class NullProductFacts implements ProductFacts
{
    public function forProducts(array $productIds, string $locale): array
    {
        return [];
    }
}
