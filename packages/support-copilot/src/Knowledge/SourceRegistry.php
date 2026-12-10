<?php

namespace Krivbass3d\SupportCopilot\Knowledge;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Collects knowledge sources from config ("support-copilot.indexing.sources"),
 * from the container tag "support-copilot.sources" and the markdown folder
 * ("support-copilot.indexing.markdown"), if it exists.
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

        if (($markdown = $this->markdown()) !== null) {
            $sources[$markdown->name()] = $markdown;
        }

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

    private function markdown(): ?MarkdownKnowledgeSource
    {
        $path = (string) config('support-copilot.indexing.markdown.path', 'resources/support-copilot');

        if ($path === '') {
            return null;
        }

        // Relative paths start at the app's base path.
        if (preg_match('#^([/\\\\]|[a-z]:)#i', $path) !== 1) {
            $path = base_path($path);
        }

        return is_dir($path)
            ? new MarkdownKnowledgeSource(
                $path,
                config('support-copilot.indexing.markdown.url'),
                (string) (config('support-copilot.locales')[0] ?? 'de'),
            )
            : null;
    }

    public function get(string $name): KnowledgeSource
    {
        return $this->all()[$name] ?? throw new InvalidArgumentException("Unknown knowledge source [{$name}].");
    }
}
