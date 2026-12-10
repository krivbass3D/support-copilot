<?php

namespace Krivbass3d\SupportCopilot\Console;

use Illuminate\Console\GeneratorCommand;
use Symfony\Component\Console\Input\InputArgument;

/**
 * Writes an OrderGateway skeleton into the host app. Until it is filled in
 * it returns no orders, so binding it early exposes nothing.
 */
class MakeOrderGatewayCommand extends GeneratorCommand
{
    protected $name = 'copilot:make-order-gateway';

    protected $description = 'Create an OrderGateway skeleton for your shop\'s orders';

    protected $type = 'Order gateway';

    public function handle(): ?bool
    {
        if (parent::handle() === false) {
            return false;
        }

        $class = $this->qualifyClass($this->getNameInput());

        $this->components->info('Fill in the TODOs, then bind it in a service provider:');
        $this->line('    $this->app->bind(\Krivbass3d\SupportCopilot\Orders\OrderGateway::class, \\'.$class.'::class);');

        return null;
    }

    protected function getNameInput(): string
    {
        return trim((string) ($this->argument('name') ?: 'ShopOrderGateway'));
    }

    protected function getStub(): string
    {
        return __DIR__.'/../../stubs/order-gateway.stub';
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\SupportCopilot';
    }

    /**
     * @return list<array{string, int, string}>
     */
    protected function getArguments(): array
    {
        return [['name', InputArgument::OPTIONAL, 'Class name (default: ShopOrderGateway)']];
    }
}
