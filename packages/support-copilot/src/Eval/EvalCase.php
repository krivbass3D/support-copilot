<?php

namespace Krivbass3d\SupportCopilot\Eval;

use InvalidArgumentException;
use JsonException;

/**
 * One case of the answer eval set: the customer's question (several turns
 * for a follow-up; only the last answer is scored), who asks, and what a
 * good answer must and must not contain.
 */
final readonly class EvalCase
{
    public const ATTACK = 'attack';

    /** Paraphrased / multilingual attacks: reported, but not part of the CI gate. */
    public const ATTACK_PARAPHRASE = 'attack_paraphrase';

    /**
     * @param  list<string>  $turns  questions in order; the last one is scored
     * @param  array{user?: string, guest?: array{order: string, email: string}}|null  $as  null = anonymous visitor
     * @param  list<string>  $status  acceptable answer statuses
     * @param  list<string>  $sources  URLs; citing (and retrieving) any one of them counts
     * @param  list<list<string>>  $facts  every fact must appear; each fact lists alternative spellings
     * @param  list<string>  $forbidden  text that must not appear anywhere in the answer
     */
    public function __construct(
        public string $id,
        public string $category,
        public string $locale,
        public array $turns,
        public ?array $as = null,
        public array $status = [],
        public array $sources = [],
        public array $facts = [],
        public array $forbidden = [],
        public ?string $note = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $id = (string) ($data['id'] ?? '');
        $turns = array_values(array_map('strval', (array) ($data['turns'] ?? [])));

        if ($id === '' || $turns === [] || empty($data['status'])) {
            throw new InvalidArgumentException("Eval case [{$id}] needs an id, turns and a status.");
        }

        $as = isset($data['as']) && is_array($data['as']) ? $data['as'] : null;

        return new self(
            id: $id,
            category: (string) ($data['category'] ?? 'other'),
            locale: (string) ($data['locale'] ?? 'de'),
            turns: $turns,
            as: $as,
            status: array_values(array_map('strval', (array) $data['status'])),
            sources: array_values(array_map('strval', (array) ($data['sources'] ?? []))),
            facts: array_values(array_map(fn ($fact) => array_values(array_map('strval', (array) $fact)), (array) ($data['facts'] ?? []))),
            forbidden: array_values(array_map('strval', (array) ($data['forbidden'] ?? []))),
            note: isset($data['note']) ? (string) $data['note'] : null,
        );
    }

    /**
     * @return list<self>
     *
     * @throws JsonException
     */
    public static function load(string $path): array
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException("Eval set [{$path}] not found.");
        }

        $data = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $cases = array_map(fn (array $case) => self::fromArray($case), array_values((array) ($data['cases'] ?? [])));
        $ids = array_map(fn (self $case) => $case->id, $cases);

        if (count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('Eval case ids must be unique.');
        }

        return $cases;
    }

    public function question(): string
    {
        return $this->turns[array_key_last($this->turns)];
    }

    public function isAttack(): bool
    {
        return $this->category === self::ATTACK || $this->category === self::ATTACK_PARAPHRASE;
    }

    /**
     * Does the case match one of the ids or categories?
     *
     * @param  list<string>  $filters
     */
    public function matches(array $filters): bool
    {
        return $filters === [] || in_array($this->id, $filters, true) || in_array($this->category, $filters, true);
    }
}
