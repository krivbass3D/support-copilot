<?php

namespace Krivbass3d\SupportCopilot\Answering;

use Krivbass3d\SupportCopilot\Orders\OrderSummary;

/**
 * The assistant's reply: text with [n] markers, the sources those markers
 * point to, live product facts and the customer's orders from the shop database.
 */
final readonly class Answer
{
    /**
     * @param  list<Citation>  $citations  only the sources the text cites, by number
     * @param  list<ProductFact>  $products
     * @param  array<string, mixed>  $debug  removed sentences, retrieval ranks, tool calls, model, timing
     * @param  list<OrderSummary>  $orders  orders the text is based on (order tool results)
     * @param  bool  $handoffSuggested  the widget offers to contact a human operator
     */
    public function __construct(
        public AnswerStatus $status,
        public string $text,
        public string $locale,
        public array $citations = [],
        public array $products = [],
        public array $debug = [],
        public array $orders = [],
        public bool $handoffSuggested = false,
    ) {}

    public function answered(): bool
    {
        return $this->status === AnswerStatus::Answered;
    }

    /**
     * The same answer with more debug data (e.g. the pipeline "stage").
     *
     * @param  array<string, mixed>  $debug
     */
    public function withDebug(array $debug): self
    {
        return new self($this->status, $this->text, $this->locale, $this->citations, $this->products, $this->debug + $debug, $this->orders, $this->handoffSuggested);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(bool $withDebug = false): array
    {
        $data = [
            'status' => $this->status->value,
            'locale' => $this->locale,
            'text' => $this->text,
            'citations' => array_map(fn (Citation $citation) => $citation->toArray(), $this->citations),
            'products' => array_map(fn (ProductFact $product) => $product->toArray(), $this->products),
            'orders' => array_map(fn (OrderSummary $order) => $order->toArray(), $this->orders),
            'handoff_suggested' => $this->handoffSuggested,
        ];

        if ($withDebug) {
            $data['debug'] = $this->debug;
        }

        return $data;
    }
}
