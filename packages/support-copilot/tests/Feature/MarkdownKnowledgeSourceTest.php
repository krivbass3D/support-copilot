<?php

use Illuminate\Support\Facades\File;
use Krivbass3d\SupportCopilot\Indexing\Indexer;
use Krivbass3d\SupportCopilot\Knowledge\SourceRegistry;
use Krivbass3d\SupportCopilot\Models\Chunk;

beforeEach(function () {
    $this->kb = sys_get_temp_dir().'/copilot-kb-'.bin2hex(random_bytes(4));
    File::makeDirectory($this->kb.'/de', recursive: true);
    File::put($this->kb.'/de/versand.md', <<<'MD'
        # Versand

        Wir versenden mit DHL.

        ## Lieferzeiten {#dauer}

        Nach Österreich 3–5 Werktage.

        ## Leer

        ## Kosten

        ```
        ## not a heading
        ```
        MD);
    config([
        'support-copilot.indexing.markdown.path' => $this->kb,
        'support-copilot.indexing.markdown.url' => '/{locale}/help/{page}',
        'support-copilot.embeddings.enabled' => false,
    ]);
});

afterEach(fn () => File::deleteDirectory($this->kb));

it('indexes one document per section, with anchors and links', function () {
    app(Indexer::class)->run(['markdown']);

    $chunks = Chunk::query()->orderBy('id')->get();

    expect($chunks->pluck('title')->all())->toBe(['Versand', 'Versand — Lieferzeiten', 'Versand — Kosten'])
        ->and($chunks->pluck('url')->all())->toBe(['/de/help/versand', '/de/help/versand#dauer', '/de/help/versand#kosten'])
        ->and($chunks->last()->content)->toContain('## not a heading')
        ->and($chunks->where('locale', 'en'))->toHaveCount(0);
});

it('is not registered without the folder', function () {
    config(['support-copilot.indexing.markdown.path' => $this->kb.'/missing']);

    expect(app(SourceRegistry::class)->all())->not->toHaveKey('markdown');
});
