<?php

namespace Krivbass3d\SupportCopilot\Indexing;

/**
 * Splits document text into chunks of at most $maxChars characters.
 *
 * Short documents stay whole (one help section = one chunk). Longer ones are
 * split at paragraph boundaries, then sentences, then hard at the limit.
 */
class Chunker
{
    public function __construct(private readonly int $maxChars = 1500) {}

    /**
     * @return list<string>
     */
    public function split(string $text): array
    {
        $text = trim(preg_replace("/\r\n?/", "\n", $text) ?? $text);

        if ($text === '') {
            return [];
        }

        if (mb_strlen($text) <= $this->maxChars) {
            return [$text];
        }

        $pieces = [];
        foreach (preg_split("/\n{2,}/", $text) ?: [] as $paragraph) {
            array_push($pieces, ...$this->splitLong(trim($paragraph)));
        }

        return $this->pack(array_values(array_filter($pieces, fn (string $piece) => $piece !== '')), "\n\n");
    }

    /**
     * @return list<string>
     */
    private function splitLong(string $paragraph): array
    {
        if (mb_strlen($paragraph) <= $this->maxChars) {
            return [$paragraph];
        }

        $sentences = preg_split('/(?<=[.!?])\s+/u', $paragraph) ?: [$paragraph];
        $pieces = [];
        foreach ($sentences as $sentence) {
            if (mb_strlen($sentence) <= $this->maxChars) {
                $pieces[] = $sentence;

                continue;
            }

            // A single over-long "sentence": hard split.
            for ($offset = 0; $offset < mb_strlen($sentence); $offset += $this->maxChars) {
                $pieces[] = mb_substr($sentence, $offset, $this->maxChars);
            }
        }

        return $this->pack($pieces, ' ');
    }

    /**
     * Greedily joins pieces while the result stays within the limit.
     *
     * @param  list<string>  $pieces
     * @return list<string>
     */
    private function pack(array $pieces, string $glue): array
    {
        $chunks = [];
        $current = '';

        foreach ($pieces as $piece) {
            $candidate = $current === '' ? $piece : $current.$glue.$piece;

            if (mb_strlen($candidate) <= $this->maxChars) {
                $current = $candidate;

                continue;
            }

            if ($current !== '') {
                $chunks[] = $current;
            }
            $current = $piece;
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }
}
