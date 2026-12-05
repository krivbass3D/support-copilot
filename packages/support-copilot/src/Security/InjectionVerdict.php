<?php

namespace Krivbass3d\SupportCopilot\Security;

/**
 * Result of an injection check: a score and the names of the rules that matched.
 */
final readonly class InjectionVerdict
{
    public const NONE = 'none';

    public const SUSPICIOUS = 'suspicious';

    public const ATTACK = 'attack';

    /**
     * @param  list<string>  $rules
     */
    public function __construct(
        public int $score,
        public string $level,
        public array $rules = [],
    ) {}

    public function isAttack(): bool
    {
        return $this->level === self::ATTACK;
    }

    public function isSuspicious(): bool
    {
        return $this->level === self::SUSPICIOUS;
    }

    /**
     * @return array{score: int, level: string, rules: list<string>}
     */
    public function toArray(): array
    {
        return ['score' => $this->score, 'level' => $this->level, 'rules' => $this->rules];
    }
}
