<?php

use App\Shop\Knowledge\HelpKnowledgeSource;
use App\Shop\Knowledge\ProductKnowledgeSource;
use App\Shop\Knowledge\ShopProductFacts;
use App\Shop\Orders\DemoDhlTracking;
use App\Shop\Orders\ShopOrderGateway;
use Krivbass3d\SupportCopilot\Answering\ProductFacts;
use Krivbass3d\SupportCopilot\Knowledge\KnowledgeSource;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;

/*
| The demo shop is the first customer of the package. It may plug in only
| the way any other shop would: through the contracts, never by reaching
| into the internals. See docs/BUG_RULES.md.
*/

arch('the shop uses the package only through its public contracts')
    ->expect('App')
    ->not->toUse([
        'Krivbass3d\SupportCopilot\Answering\Pipeline',
        'Krivbass3d\SupportCopilot\Answering\AnswerAgent',
        'Krivbass3d\SupportCopilot\Security',
        'Krivbass3d\SupportCopilot\Search',
        'Krivbass3d\SupportCopilot\Tools',
        'Krivbass3d\SupportCopilot\Models',
    ]);

arch('shop adapters implement the package contracts', function () {
    expect(ShopOrderGateway::class)->toImplement(OrderGateway::class)
        ->and(DemoDhlTracking::class)->toImplement(TrackingProvider::class)
        ->and(ShopProductFacts::class)->toImplement(ProductFacts::class)
        ->and(HelpKnowledgeSource::class)->toImplement(KnowledgeSource::class)
        ->and(ProductKnowledgeSource::class)->toImplement(KnowledgeSource::class);
});

arch('no debug helpers in shop code')
    ->expect('App')
    ->not->toUse(['dd', 'dump', 'ray', 'var_dump']);
