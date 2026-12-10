<?php

namespace Krivbass3d\SupportCopilot\Knowledge;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Help pages from a folder, so a shop gets answers without writing code:
 * {path}/{locale}/*.md (or {path}/*.md for the default locale only). Every
 * "## Heading" is one document, "## Heading {#anchor}" sets its anchor.
 */
class MarkdownKnowledgeSource implements KnowledgeSource
{
    public const NAME = 'markdown';

    /**
     * @param  string|null  $url  e.g. "/{locale}/help/{page}"; null = citations without a link
     */
    public function __construct(
        private readonly string $path,
        private readonly ?string $url = null,
        private readonly string $defaultLocale = 'de',
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function documents(string $locale): iterable
    {
        foreach ($this->files($locale) as $file) {
            yield from $this->page($file, pathinfo($file, PATHINFO_FILENAME), $locale);
        }
    }

    /**
     * @return list<string>
     */
    private function files(string $locale): array
    {
        $directory = "{$this->path}/{$locale}";

        // Without locale folders the files are in the default locale.
        if (! File::isDirectory($directory)) {
            if ($locale !== $this->defaultLocale || File::directories($this->path) !== []) {
                return [];
            }

            $directory = $this->path;
        }

        $files = File::glob("{$directory}/*.md");
        sort($files);

        return $files;
    }

    /**
     * @return iterable<Document>
     */
    private function page(string $file, string $page, string $locale): iterable
    {
        $title = Str::headline($page);
        $sections = [['heading' => null, 'anchor' => null, 'lines' => []]];
        $inCode = false;

        foreach (preg_split('/\R/u', File::get($file)) ?: [] as $line) {
            if (str_starts_with(ltrim($line), '```')) {
                $inCode = ! $inCode;
            }

            if (! $inCode && preg_match('/^#\s+(.+?)\s*$/u', $line, $match) === 1) {
                $title = $match[1];
            } elseif (! $inCode && preg_match('/^##\s+(.+?)(?:\s*\{#([\w\-]+)\})?\s*$/u', $line, $match) === 1) {
                $sections[] = ['heading' => $match[1], 'anchor' => $match[2] ?? Str::slug($match[1], language: $locale), 'lines' => []];
            } else {
                $sections[array_key_last($sections)]['lines'][] = $line;
            }
        }

        $seen = [];

        foreach ($sections as $section) {
            $content = trim(implode("\n", $section['lines']));

            if ($content === '') {
                continue;
            }

            $anchor = $section['anchor'];

            // Keys must be unique, also for repeated headings.
            if ($anchor !== null) {
                $seen[$anchor] = ($seen[$anchor] ?? 0) + 1;
                $anchor .= $seen[$anchor] > 1 ? '-'.$seen[$anchor] : '';
            }

            yield new Document(
                key: $anchor === null ? $page : "{$page}#{$anchor}",
                locale: $locale,
                title: $section['heading'] === null ? $title : "{$title} — {$section['heading']}",
                content: $content,
                url: $this->url($page, $locale, $anchor),
                keywords: [$section['heading'] ?? $title],
                metadata: ['page' => $page, 'anchor' => $anchor],
            );
        }
    }

    private function url(string $page, string $locale, ?string $anchor): ?string
    {
        if (blank($this->url)) {
            return null;
        }

        return strtr($this->url, ['{locale}' => $locale, '{page}' => $page]).($anchor === null ? '' : "#{$anchor}");
    }
}
