<?php

namespace Krivbass3d\SupportCopilot\Answering\Pipeline;

use Closure;
use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Conversations\Turn;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Search\SearchResult;
use Krivbass3d\SupportCopilot\Tools\OrderToolbox;

/**
 * State of one question while it passes the pipeline steps. Each step
 * reads what the earlier ones filled in and adds its own part.
 */
final class AnswerContext
{
    /** Search query (the question, or previous question + short follow-up). */
    public string $query = '';

    /** @var list<SearchResult> everything the search returned */
    public array $results = [];

    /** @var list<SearchResult> sources the model sees, in the order of their numbers */
    public array $relevant = [];

    /** @var array<int, Citation> numbered sources, keyed by number */
    public array $sources = [];

    public ?OrderToolbox $toolbox = null;

    /** Random per request: marks the data blocks of the prompt. */
    public string $nonce = 'data';

    /** @var array<string, mixed> structured model output (answerable, answer, needs_order) */
    public array $structured = [];

    /** @var list<Citation> product sources the customer named in the question */
    public array $named = [];

    public readonly float $started;

    /**
     * @param  string  $question  masked by the Guard step; only the masked text is used afterwards
     * @param  list<Turn>  $history
     * @param  (Closure(string): void)|null  $progress
     * @param  array<string, mixed>  $debug
     */
    public function __construct(
        public string $question,
        public readonly string $locale,
        public readonly CustomerContext $customer,
        public readonly array $history = [],
        private readonly ?Closure $progress = null,
        public array $debug = [],
    ) {
        $this->started = microtime(true);
    }

    /**
     * Reports the stage about to start (searching, orders, thinking, checking).
     */
    public function progress(string $stage): void
    {
        $this->progress?->__invoke($stage);
    }
}
