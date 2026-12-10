<?php

namespace Krivbass3d\SupportCopilot\Answering;

use Krivbass3d\SupportCopilot\Search\SearchResult;

/**
 * Stand-in for the model when no API key is available (llm.provider "fake",
 * set by `copilot:install`): the "answer" is the first sentences of the best
 * source, cited, so it passes the same checks as a real answer. It does not
 * call order tools.
 */
final class FakeLlm
{
    public const PROVIDER = 'fake';

    private const SENTENCES = 2;

    public function __construct(private readonly CitationGuard $guard = new CitationGuard) {}

    /**
     * @param  list<SearchResult>  $sources  in the order of their numbers
     * @return array{answerable: bool, answer: string, needs_order: bool}
     */
    public function answer(array $sources): array
    {
        foreach ($sources as $index => $source) {
            $sentences = array_values(array_filter(
                $this->guard->sentences($source->chunk->content),
                // Headings and list labels have no closing punctuation.
                fn (string $sentence) => preg_match('/[.!?]$/u', $sentence) === 1,
            ));

            if ($sentences === []) {
                continue;
            }

            $cited = array_map(
                fn (string $sentence) => $sentence.' ['.($index + 1).']',
                array_slice($sentences, 0, self::SENTENCES),
            );

            return ['answerable' => true, 'answer' => implode(' ', $cited), 'needs_order' => false];
        }

        return ['answerable' => false, 'answer' => '', 'needs_order' => false];
    }
}
