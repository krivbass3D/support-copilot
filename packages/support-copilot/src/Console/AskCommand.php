<?php

namespace Krivbass3d\SupportCopilot\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Answering\ProductFact;

class AskCommand extends Command
{
    protected $signature = 'copilot:ask
        {question : The customer question}
        {--locale= : Locale of the question (default: first assistant locale)}
        {--debug : Show retrieval ranks, removed sentences and token usage}
        {--json : Print the answer as JSON}';

    protected $description = 'Ask the assistant a question (RAG with source links)';

    public function handle(AnswerService $service): int
    {
        $locale = (string) ($this->option('locale') ?: (config('support-copilot.locales')[0] ?? 'de'));

        if (! in_array($locale, (array) config('support-copilot.locales'), true)) {
            $this->components->error("Unsupported locale [{$locale}].");

            return self::INVALID;
        }

        $answer = $service->ask((string) $this->argument('question'), $locale);

        if ($this->option('json')) {
            $this->line((string) json_encode($answer->toArray((bool) $this->option('debug')), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->components->twoColumnDetail('Status', $answer->status->value);
        $this->newLine();
        $this->line(wordwrap($answer->text, 100));
        $this->newLine();

        if ($answer->citations !== []) {
            $this->table(['#', 'Source', 'Title', 'URL'], array_map(fn (Citation $citation) => [
                $citation->number, $citation->source, Str::limit($citation->title, 60), $citation->url ?? '',
            ], $answer->citations));
        }

        if ($answer->products !== []) {
            $this->table(['Product (from database)', 'Price', 'Availability'], array_map(fn (ProductFact $product) => [
                Str::limit($product->name, 50), $product->price, $product->availability,
            ], $answer->products));
        }

        if ($this->option('debug')) {
            $this->line((string) json_encode($answer->debug, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        return self::SUCCESS;
    }
}
