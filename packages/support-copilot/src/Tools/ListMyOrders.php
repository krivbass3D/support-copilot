<?php

namespace Krivbass3d\SupportCopilot\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Only offered to signed-in customers.
 */
final class ListMyOrders implements Tool
{
    public function __construct(private readonly OrderToolbox $toolbox) {}

    public function name(): string
    {
        return 'list_my_orders';
    }

    public function description(): string
    {
        return 'The signed-in customer\'s latest orders (number, status, date, total, items). '
            .'Use it when the customer asks about "my order" without giving a number.';
    }

    public function handle(Request $request): string
    {
        return $this->toolbox->myOrders();
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
