<?php

namespace Krivbass3d\SupportCopilot;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\CitationGuard;
use Krivbass3d\SupportCopilot\Answering\NullProductFacts;
use Krivbass3d\SupportCopilot\Answering\ProductFacts;
use Krivbass3d\SupportCopilot\Assist\OperatorAssistant;
use Krivbass3d\SupportCopilot\Conversations\ConversationStore;
use Krivbass3d\SupportCopilot\Embeddings\Embedder;
use Krivbass3d\SupportCopilot\Embeddings\LaravelAiEmbedder;
use Krivbass3d\SupportCopilot\Embeddings\NullEmbedder;
use Krivbass3d\SupportCopilot\Eval\EvalRunner;
use Krivbass3d\SupportCopilot\Eval\Scorer;
use Krivbass3d\SupportCopilot\Indexing\Chunker;
use Krivbass3d\SupportCopilot\Orders\NullOrderGateway;
use Krivbass3d\SupportCopilot\Orders\NullTrackingProvider;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;
use Krivbass3d\SupportCopilot\Search\HybridSearch;
use Krivbass3d\SupportCopilot\Search\ReciprocalRankFusion;
use Krivbass3d\SupportCopilot\Security\HeuristicInjectionDetector;
use Krivbass3d\SupportCopilot\Security\InjectionDetector;
use Krivbass3d\SupportCopilot\Security\OutputGuard;
use Krivbass3d\SupportCopilot\Security\PiiMasker;
use Krivbass3d\SupportCopilot\Usage\CostCalculator;
use Krivbass3d\SupportCopilot\Usage\DailyBudget;
use Krivbass3d\SupportCopilot\Usage\RequestLogger;
use Krivbass3d\SupportCopilot\Usage\UsageMeter;

class SupportCopilotServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/support-copilot.php', 'support-copilot');

        // One meter per request (or console command): tokens of the current answer.
        $this->app->scoped(UsageMeter::class);
        $this->app->bind(CostCalculator::class, fn () => new CostCalculator((array) config('support-copilot.usage.prices')));
        // Scoped: the guard reserves, the logger of the same request releases.
        $this->app->scoped(DailyBudget::class, fn () => new DailyBudget(
            (float) config('support-copilot.limits.daily_budget_eur', 0),
            (float) config('support-copilot.limits.budget_reserve_eur', 0),
        ));
        $this->app->bind(RequestLogger::class, fn ($app) => new RequestLogger(
            $app->make(UsageMeter::class),
            $app->make(CostCalculator::class),
            // The log always gets the masked question, whatever security.pii says.
            new PiiMasker,
            (bool) config('support-copilot.usage.log', true),
            $app->make(DailyBudget::class),
        ));

        // Not singletons: the choice depends on config (API key), which tests change.
        $this->app->bind(Embedder::class, fn () => self::embedder());
        $this->app->bind(Chunker::class, fn () => new Chunker((int) config('support-copilot.indexing.max_chunk_chars', 1500)));
        $this->app->bind(ReciprocalRankFusion::class, fn () => new ReciprocalRankFusion((int) config('support-copilot.search.rrf_k', 60)));
        $this->app->bind(HybridSearch::class, fn ($app) => new HybridSearch(
            $app->make(Embedder::class),
            $app->make(ReciprocalRankFusion::class),
            (int) config('support-copilot.search.candidates', 20),
            (float) config('support-copilot.search.trigram_threshold', 0.4),
        ));

        // The host app binds its own implementation (prices, stock from its database).
        $this->app->bindIf(ProductFacts::class, NullProductFacts::class);
        $this->app->bindIf(OrderGateway::class, NullOrderGateway::class);
        $this->app->bindIf(TrackingProvider::class, NullTrackingProvider::class);
        $this->app->bind(PiiMasker::class, fn () => new PiiMasker(
            (array) config('support-copilot.security.pii.types', PiiMasker::TYPES),
            (bool) config('support-copilot.security.pii.enabled', true),
        ));
        $this->app->bindIf(InjectionDetector::class, fn () => new HeuristicInjectionDetector(
            (int) config('support-copilot.security.injection.attack_score', 3),
            (int) config('support-copilot.security.injection.suspicious_score', 2),
        ));
        $this->app->bind(OutputGuard::class, fn ($app) => new OutputGuard(
            // Output is always checked for every kind of personal data.
            new PiiMasker,
            $app->make(OrderGateway::class),
        ));
        $this->app->bind(AnswerService::class, fn ($app) => new AnswerService(
            $app->make(HybridSearch::class),
            new CitationGuard,
            $app->make(ProductFacts::class),
            [
                ...(array) config('support-copilot.answering'),
                'provider' => config('support-copilot.llm.provider'),
                'model' => config('support-copilot.llm.model'),
                'orders' => (array) config('support-copilot.orders'),
                'security' => (array) config('support-copilot.security'),
                'conversation' => (array) config('support-copilot.conversation'),
                'handoff' => (array) config('support-copilot.handoff'),
            ],
            $app->make(OrderGateway::class),
            $app->make(TrackingProvider::class),
            $app->make(PiiMasker::class),
            $app->make(InjectionDetector::class),
            $app->make(OutputGuard::class),
            $app->make(DailyBudget::class),
        ));
        $this->app->bind(OperatorAssistant::class, fn ($app) => new OperatorAssistant(
            $app->make(OrderGateway::class),
            $app->make(HybridSearch::class),
            $app->make(RequestLogger::class),
            [
                ...(array) config('support-copilot.answering'),
                'provider' => config('support-copilot.llm.provider'),
                'model' => config('support-copilot.llm.model'),
            ],
            $app->make(DailyBudget::class),
        ));
        $this->app->bind(ConversationStore::class, fn ($app) => new ConversationStore(
            $app->make(PiiMasker::class),
            (array) config('support-copilot.conversation'),
        ));
        $this->app->bind(EvalRunner::class, fn ($app) => new EvalRunner(
            $app->make(AnswerService::class),
            $app->make(ConversationStore::class),
            $app->make(RequestLogger::class),
            $app->make(OrderGateway::class),
            $app->make(CostCalculator::class),
            new Scorer,
            (int) config('support-copilot.eval.delay_ms', 4000),
            (int) config('support-copilot.eval.retry_delay_ms', 20000),
        ));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'support-copilot');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'support-copilot');

        RateLimiter::for('support-copilot', fn (Request $request) => Limit::perMinute(
            max(1, (int) config('support-copilot.limits.requests_per_minute', 10))
        )->by((string) $request->ip()));
        // Questions per visitor and day, so one visitor cannot use up the shared daily budget.
        RateLimiter::for('support-copilot-daily', function (Request $request) {
            $max = (int) config('support-copilot.limits.visitor_questions_per_day', 0);

            if ($max <= 0) {
                return Limit::none();
            }

            $user = $request->user()?->getAuthIdentifier();

            return Limit::perDay($max)
                ->by($user !== null ? 'user:'.$user : 'ip:'.$request->ip())
                ->response(fn (Request $request, array $headers) => response()->json([
                    'message' => 'Daily question limit reached.',
                    'code' => 'daily_limit',
                ], 429, $headers));
        });
        // The widget checks for operator replies while a handoff is open.
        RateLimiter::for('support-copilot-poll', fn (Request $request) => Limit::perMinute(30)->by((string) $request->ip()));

        if (config('support-copilot.routes.enabled')) {
            Route::middleware(config('support-copilot.routes.middleware'))
                ->prefix(config('support-copilot.routes.prefix'))
                ->as('support-copilot.')
                ->group(__DIR__.'/../routes/web.php');
        }

        // Retention cleanup; needs `schedule:run` (cron / Cloud Scheduler) in production.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('copilot:prune')
                ->dailyAt((string) config('support-copilot.usage.prune_at', '03:00'))
                ->withoutOverlapping()
                ->onOneServer();

            // Auto-reindex: only sources whose content changed are synced.
            $cron = (string) config('support-copilot.indexing.auto_reindex.cron', '');
            if (config('support-copilot.indexing.auto_reindex.enabled') && $cron !== '') {
                $schedule->command('copilot:index --changed')
                    ->cron($cron)
                    ->withoutOverlapping()
                    ->onOneServer();
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\AskCommand::class,
                Console\DoctorCommand::class,
                Console\EvalCommand::class,
                Console\FeedbackExportCommand::class,
                Console\GdprDeleteCommand::class,
                Console\GdprExportCommand::class,
                Console\IndexCommand::class,
                Console\InstallCommand::class,
                Console\MakeOrderGatewayCommand::class,
                Console\PruneCommand::class,
                Console\SearchCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/support-copilot.php' => config_path('support-copilot.php'),
            ], 'support-copilot-config');
        }
    }

    /**
     * Laravel AI SDK embedder when enabled and the provider has an API key,
     * otherwise keyword-only search.
     */
    public static function embedder(): Embedder
    {
        $config = (array) config('support-copilot.embeddings');
        $provider = (string) ($config['provider'] ?? 'gemini');

        if (! ($config['enabled'] ?? true) || blank(config("ai.providers.{$provider}.key"))) {
            return new NullEmbedder;
        }

        return new LaravelAiEmbedder(
            provider: $provider,
            modelName: (string) ($config['model'] ?? 'gemini-embedding-001'),
            dimensions: (int) ($config['dimensions'] ?? 768),
            batchSize: (int) ($config['batch_size'] ?? 20),
            maxRetries: (int) ($config['max_retries'] ?? 3),
            retryDelayMs: (int) ($config['retry_delay_ms'] ?? 30000),
            documentOptions: (array) ($config['document_options'] ?? []),
            queryOptions: (array) ($config['query_options'] ?? []),
            queryCacheSeconds: isset($config['query_cache_seconds']) ? (int) $config['query_cache_seconds'] : null,
            batchDelayMs: (int) ($config['batch_delay_ms'] ?? 15000),
            meter: app(UsageMeter::class),
        );
    }
}
