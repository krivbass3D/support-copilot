<?php

namespace Krivbass3d\SupportCopilot\Answering;

/**
 * The assistant's reply: text with [n] markers, the sources those markers
 * point to, and live product facts from the shop database.
 */
final readonly class Answer
{
    /**
     * @param  list<Citation>  $citations  only the sources the text cites, by number
     * @param  list<ProductFact>  $products
     * @param  array<string, mixed>  $debug  removed sentences, retrieval ranks, model, timing
     */
    public function __construct(
        public AnswerStatus $status,
        public string $text,
        public string $locale,
        public array $citations = [],
        public array $products = [],
        public array $debug = [],
    ) {}

    public function answered(): bool
    {
        return $this->status === AnswerStatus::Answered;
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
        ];

        if ($withDebug) {
            $data['debug'] = $this->debug;
        }

        return $data;
    }
}
