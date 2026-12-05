<?php

namespace Krivbass3d\SupportCopilot\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * One call returns everything about an order: status, items, parcels and
 * their DHL tracking events (fewer tool rounds for small models).
 */
final class GetOrder implements Tool
{
    public function __construct(private readonly OrderToolbox $toolbox) {}

    public function name(): string
    {
        return 'get_order';
    }

    public function description(): string
    {
        return 'Status, date, payment method, total, items, parcels and DHL tracking events of one of the customer\'s orders.';
    }

    public function handle(Request $request): string
    {
        return $this->toolbox->order((string) ($request['order_number'] ?? ''));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'order_number' => $schema->string()
                ->description('Order number, format WH-XXXXXX, exactly as the customer or the context gave it.')
                ->required(),
        ];
    }
}
