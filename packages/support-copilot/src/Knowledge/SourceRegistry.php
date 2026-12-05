<?php

namespace Krivbass3d\SupportCopilot\Knowledge;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Collects knowledge sources from config ("support-copilot.indexing.sources")
 * and from the container tag "support-copilot.sources".
 */
class SourceRegistry
{
    public const TAG = 'support-copilot.sources';

    public function __construct(private readonly Container $container) {}

    /**
     * @return array<string, KnowledgeSource> name => source
     */
    public function all(): array
    {
        $sources = [];

        /** @var list<class-string> $classes */
        $classes = (array) config('support-copilot.indexing.sources', []);

        foreach ([...array_map(fn (string $class) => $this->container->make($class), $classes), ...$this->container->tagged(self::TAG)] as $source) {
            if (! $source instanceof KnowledgeSource) {
                throw new InvalidArgumentException(get_debug_type($source).' must implement '.KnowledgeSource::class.'.');
            }

            $sources[$source->name()] = $source;
        }

        return $sources;
    }

    public function get(string $name): KnowledgeSource
    {
        return $this->all()[$name] ?? throw new InvalidArgumentException("Unknown knowledge source [{$name}].");
    }
}
