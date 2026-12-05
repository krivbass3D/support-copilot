<?php

use Krivbass3d\SupportCopilot\Knowledge\Document;
use Krivbass3d\SupportCopilot\Knowledge\KnowledgeSource;
use Krivbass3d\SupportCopilot\Knowledge\SourceRegistry;
use Krivbass3d\SupportCopilot\Models\Chunk;

function indexCommandSource(): void
{
    app()->instance('test.command-source', new class implements KnowledgeSource
    {
        public function name(): string
        {
            return 'notes';
        }

        public function documents(string $locale): iterable
        {
            yield new Document('hello', $locale, 'Hello', "Hello in {$locale}.");
        }
    });
    app()->tag(['test.command-source'], SourceRegistry::TAG);
}

beforeEach(function () {
    config(['ai.providers.gemini.key' => null]);
});

it('indexes all registered sources and warns that embeddings are disabled', function () {
    indexCommandSource();

    $this->artisan('copilot:index')
        ->expectsOutputToContain('notes')
        ->expectsOutputToContain('keyword search only')
        ->assertSuccessful();

    // The test source plus the shop's help pages (registered in AppServiceProvider).
    expect(Chunk::query()->where('source', 'notes')->count())->toBe(2)
        ->and(Chunk::query()->where('source', 'help')->count())->toBeGreaterThan(0);
});

it('limits indexing to a source and locale and supports dry runs', function () {
    indexCommandSource();

    $this->artisan('copilot:index', ['--source' => ['notes'], '--locale' => ['en'], '--dry-run' => true])
        ->expectsOutputToContain('Dry run')
        ->assertSuccessful();
    $this->artisan('copilot:index', ['--source' => ['notes'], '--locale' => ['en']])->assertSuccessful();

    expect(Chunk::query()->pluck('locale')->all())->toBe(['en']);
});

it('fails for an unknown source', function () {
    $this->artisan('copilot:index', ['--source' => ['nope']])
        ->expectsOutputToContain('Unknown knowledge source [nope]')
        ->assertFailed();
});

it('warns when no sources are registered', function () {
    // The shop registers its sources; simulate a bare install.
    $registry = Mockery::mock(SourceRegistry::class);
    $registry->shouldReceive('all')->andReturn([]);
    app()->instance(SourceRegistry::class, $registry);

    $this->artisan('copilot:index')
        ->expectsOutputToContain('No knowledge sources registered')
        ->assertSuccessful();
});
