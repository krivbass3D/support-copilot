<?php

namespace Krivbass3d\SupportCopilot\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Answering\ProductFact;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;
use Krivbass3d\SupportCopilot\Usage\RequestLogger;

class AskCommand extends Command
{
    protected $signature = 'copilot:ask
        {question : The customer question}
        {--locale= : Locale of the question (default: first assistant locale)}
        {--user= : Ask as this signed-in customer (user id or e-mail)}
        {--order= : Ask as a guest: order number (with --email)}
        {--email= : Ask as a guest: e-mail address of the order (with --order)}
        {--debug : Show retrieval ranks, tool calls, removed sentences and token usage}
        {--json : Print the answer as JSON}';

    protected $description = 'Ask the assistant a question (RAG with source links, order tools)';

    public function handle(AnswerService $service, OrderGateway $orders, RequestLogger $logger): int
    {
        $locale = (string) ($this->option('locale') ?: (config('support-copilot.locales')[0] ?? 'de'));

        if (! in_array($locale, (array) config('support-copilot.locales'), true)) {
            $this->components->error("Unsupported locale [{$locale}].");

            return self::INVALID;
        }

        $customer = $this->customer($orders);

        if ($customer === false) {
            return self::INVALID;
        }

        $logger->begin();

        $answer = $customer === null
            ? $service->verificationFailed($locale)
            : $service->ask((string) $this->argument('question'), $locale, $customer);

        // Counts towards the daily budget like widget requests.
        $logger->record((string) $this->argument('question'), $answer, 'cli');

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

        if ($answer->orders !== []) {
            $this->table(['Order (from database)', 'Status', 'Placed', 'Total', 'Parcels'], array_map(fn (OrderSummary $order) => [
                $order->reference, $order->statusLabel, $order->placedAt ?? '', $order->total, count($order->shipments),
            ], $answer->orders));
        }

        if ($this->option('debug')) {
            $this->line((string) json_encode($answer->debug, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        return self::SUCCESS;
    }

    /**
     * Customer context from the options; null when the guest check failed,
     * false on invalid options.
     */
    private function customer(OrderGateway $orders): CustomerContext|false|null
    {
        $user = (string) $this->option('user');
        $order = (string) $this->option('order');
        $email = (string) $this->option('email');

        if ($user !== '') {
            /** @var class-string<Model> $model */
            $model = (string) config('auth.providers.users.model');
            $found = $model::query()->where(ctype_digit($user) ? 'id' : 'email', $user)->first();

            if ($found === null) {
                $this->components->error('User not found.');

                return false;
            }

            return CustomerContext::user((int) $found->getKey());
        }

        if ($order !== '' || $email !== '') {
            if ($order === '' || $email === '') {
                $this->components->error('Use --order and --email together.');

                return false;
            }

            $reference = $orders->verifyGuest($order, $email);

            return $reference !== null ? CustomerContext::guestOrder($reference) : null;
        }

        return CustomerContext::anonymous();
    }
}
