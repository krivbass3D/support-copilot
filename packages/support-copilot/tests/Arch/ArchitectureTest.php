<?php

use Krivbass3d\SupportCopilot\Answering\Pipeline\GenerateStep;
use Krivbass3d\SupportCopilot\Answering\Pipeline\GuardStep;
use Krivbass3d\SupportCopilot\Answering\Pipeline\PipelineStep;
use Krivbass3d\SupportCopilot\Answering\Pipeline\RetrieveStep;
use Krivbass3d\SupportCopilot\Answering\Pipeline\VerifyStep;
use Krivbass3d\SupportCopilot\Answering\ProductFacts;
use Krivbass3d\SupportCopilot\Knowledge\KnowledgeSource;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;
use Krivbass3d\SupportCopilot\Security\InjectionDetector;

/*
| Architecture rules. Each rule exists because breaking it once cost us,
| or would break a promise the package makes to every shop that installs
| it. See docs/BUG_RULES.md for the story behind each rule.
*/

const PKG = 'Krivbass3d\SupportCopilot';

arch('the package never depends on the host application')
    ->expect(PKG)
    ->not->toUse('App');

arch('no debug helpers or env() calls in package code')
    ->preset()->php();

arch('no insecure functions in package code')
    ->preset()->security();

arch('extension points stay interfaces, so any shop can plug in')
    ->expect([
        KnowledgeSource::class,
        OrderGateway::class,
        TrackingProvider::class,
        ProductFacts::class,
        InjectionDetector::class,
        PipelineStep::class,
    ])
    ->toBeInterfaces();

arch('order contracts are plain PHP, free of framework and storage')
    ->expect(PKG.'\Orders')
    ->not->toUse(['Illuminate', 'Laravel', PKG.'\Models']);

arch('security checks are pure: no facades, database, HTTP, models or LLM')
    ->expect(PKG.'\Security')
    ->not->toUse([
        'Illuminate\Support\Facades',
        'Illuminate\Database',
        'Illuminate\Http',
        'Laravel\Ai',
        PKG.'\Models',
    ]);

arch('security classes cannot be extended to weaken a check')
    ->expect(PKG.'\Security')
    ->classes()
    ->toBeFinal();

arch('the answer pipeline is Guard, Retrieve, Generate and Verify steps')
    ->expect([GuardStep::class, RetrieveStep::class, GenerateStep::class, VerifyStep::class])
    ->toImplement(PipelineStep::class)
    ->toBeFinal();

arch('only the Retrieve step reads stored knowledge')
    ->expect([GuardStep::class, GenerateStep::class, VerifyStep::class])
    ->not->toUse([PKG.'\Models', 'Illuminate\Database', 'Illuminate\Support\Facades\DB']);

arch('the Guard step decides before any model or search call')
    ->expect(GuardStep::class)
    ->not->toUse(['Laravel\Ai', PKG.'\Search', PKG.'\Answering\AnswerAgent']);
