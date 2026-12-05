<?php

namespace Krivbass3d\SupportCopilot\Answering;

/**
 * Live product data (price, availability) read from the shop database.
 *
 * The index never stores prices or stock, and the model is told not to state
 * them: the answer carries these facts next to the text instead.
 */
interface ProductFacts
{
    /**
     * @param  list<int>  $productIds
     * @return list<ProductFact> in the order of $productIds, unknown ids skipped
     */
    public function forProducts(array $productIds, string $locale): array;
}
