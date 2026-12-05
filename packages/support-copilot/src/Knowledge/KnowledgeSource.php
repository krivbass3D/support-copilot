<?php

namespace Krivbass3d\SupportCopilot\Knowledge;

/**
 * A provider of documents for the retrieval index, implemented by the shop
 * (help pages, products, …). The package stays shop-agnostic.
 */
interface KnowledgeSource
{
    /**
     * Unique short name stored with every chunk, e.g. "help" or "product".
     */
    public function name(): string;

    /**
     * All documents of the source in one locale.
     *
     * @return iterable<Document>
     */
    public function documents(string $locale): iterable;
}
