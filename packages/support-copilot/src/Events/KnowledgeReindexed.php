<?php

namespace Krivbass3d\SupportCopilot\Events;

use Krivbass3d\SupportCopilot\Indexing\IndexReport;

/**
 * An indexing run created, updated or deleted chunks (not fired for dry
 * runs or when nothing changed).
 */
final readonly class KnowledgeReindexed
{
    public function __construct(public IndexReport $report) {}
}
