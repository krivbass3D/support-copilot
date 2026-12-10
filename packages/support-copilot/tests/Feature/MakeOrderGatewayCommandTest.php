<?php

use Illuminate\Support\Facades\File;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;

it('writes a gateway that compiles and exposes no orders', function () {
    $dir = sys_get_temp_dir().'/copilot-gateway-'.bin2hex(random_bytes(4));
    // Resolved (and cached) from the default app path before it is moved.
    $namespace = app()->getNamespace();
    app()->useAppPath($dir);

    $this->artisan('copilot:make-order-gateway')
        ->expectsOutputToContain('OrderGateway::class')
        ->assertSuccessful();

    $file = $dir.'/SupportCopilot/ShopOrderGateway.php';
    require $file;

    $class = $namespace.'SupportCopilot\\ShopOrderGateway';
    $gateway = new $class;

    expect($gateway)->toBeInstanceOf(OrderGateway::class)
        ->and($gateway->referencesIn('where is ord-12345?'))->toBe(['ORD-12345'])
        ->and($gateway->find('ORD-12345', CustomerContext::user(1), 'de'))->toBeNull()
        ->and($gateway->recent(CustomerContext::anonymous(), 5, 'de'))->toBe([]);

    File::deleteDirectory($dir);
});
