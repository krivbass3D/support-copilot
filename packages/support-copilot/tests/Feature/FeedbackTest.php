<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Eval\EvalCase;
use Krivbass3d\SupportCopilot\Events\FeedbackGiven;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Models\Feedback;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Krivbass3d\SupportCopilot\Usage\QualityStats;

beforeEach(function () {
    $service = Mockery::mock(AnswerService::class);
    $service->allows('ask')->andReturnUsing(fn (string $question, string $locale) => new Answer(
        str_contains($question, 'Mond') ? AnswerStatus::NotFound : AnswerStatus::Answered,
        'Die Lieferung dauert 1–3 Werktage.',
        $locale,
    ));
    app()->instance(AnswerService::class, $service);
});

/** @return array{conversation: string, request: int} */
function askQuestion(string $question = 'Wie lange dauert die Lieferung?', ?string $conversation = null): array
{
    $response = test()->postJson('/support-copilot/ask', array_filter(['question' => $question, 'conversation' => $conversation]))->assertOk();

    return ['conversation' => $response->json('conversation'), 'request' => $response->json('request')];
}

it('stores a thumbs up and lets the customer change it to a thumbs down with a masked comment', function () {
    Event::fake([FeedbackGiven::class]);
    $asked = askQuestion();

    $this->postJson('/support-copilot/feedback', $asked + ['rating' => 'up', 'comment' => 'ignored for up'])
        ->assertOk()
        ->assertExactJson(['rating' => 'up']);

    expect(Feedback::query()->sole())->rating->toBe('up')->comment->toBeNull();

    $this->postJson('/support-copilot/feedback', $asked + ['rating' => 'down', 'comment' => 'Falsch, schreibt mir an max@example.com'])
        ->assertOk();

    $feedback = Feedback::query()->sole();
    expect($feedback->rating)->toBe('down')
        ->and($feedback->comment)->not->toContain('max@example.com')
        ->and($feedback->request_id)->toBe($asked['request']);

    Event::assertDispatchedTimes(FeedbackGiven::class, 2);
});

it('rejects ratings for answers of another conversation, unknown tokens and eval requests', function () {
    $mine = askQuestion();
    $other = askQuestion('Versandkosten?');

    $this->postJson('/support-copilot/feedback', ['conversation' => $mine['conversation'], 'request' => $other['request'], 'rating' => 'down'])
        ->assertNotFound();
    $this->postJson('/support-copilot/feedback', ['conversation' => str_repeat('a', 40), 'request' => $mine['request'], 'rating' => 'down'])
        ->assertNotFound();

    RequestLog::query()->whereKey($mine['request'])->update(['channel' => RequestLog::CHANNEL_EVAL]);
    $this->postJson('/support-copilot/feedback', $mine + ['rating' => 'up'])->assertNotFound();

    $this->postJson('/support-copilot/feedback', $mine + ['rating' => 'meh'])->assertUnprocessable();

    expect(Feedback::query()->count())->toBe(0);
});

it('is off when feedback is disabled', function () {
    config(['support-copilot.feedback.enabled' => false]);

    $this->postJson('/support-copilot/feedback', askQuestion() + ['rating' => 'up'])->assertNotFound();
});

it('computes deflection, unanswered share, cost and satisfaction from real traffic', function () {
    $first = askQuestion();
    askQuestion('Gibt es Spiele auf dem Mond?', $first['conversation']);
    $second = askQuestion('Versandkosten?');
    askQuestion('Eval-Frage');

    RequestLog::query()->latest('id')->first()?->update(['channel' => RequestLog::CHANNEL_EVAL]);
    RequestLog::query()->update(['cost_eur' => 0.001]);
    Conversation::query()->whereKey(RequestLog::query()->find($second['request'])?->conversation_id)->update(['handoff_requested_at' => now()]);

    $this->postJson('/support-copilot/feedback', $first + ['rating' => 'up'])->assertOk();
    $this->postJson('/support-copilot/feedback', $second + ['rating' => 'down'])->assertOk();

    $stats = app(QualityStats::class)->last(7);

    expect($stats['requests'])->toBe(3)
        ->and($stats['conversations'])->toBe(2)
        ->and($stats['deflection'])->toBe(0.5)
        ->and($stats['unanswered'])->toBe(1 / 3)
        ->and($stats['avg_cost'])->toBe(0.001)
        ->and($stats['up'])->toBe(1)
        ->and($stats['down'])->toBe(1)
        ->and($stats['satisfaction'])->toBe(0.5);
});

it('shows the quality figures on the metrics page', function () {
    $asked = askQuestion();
    $this->postJson('/support-copilot/feedback', $asked + ['rating' => 'up'])->assertOk();

    $this->get('/support-copilot/metrics/en')
        ->assertOk()
        ->assertSee('Solved without an operator')
        ->assertSee('Positive ratings');
});

it('exports thumbs-down answers as eval case drafts that load as eval cases', function () {
    $path = sys_get_temp_dir().'/support-copilot-feedback-'.uniqid().'.json';
    $first = askQuestion('Wie lange dauert die Lieferung?');
    $followUp = askQuestion('Und nach Österreich?', $first['conversation']);
    $liked = askQuestion('Versandkosten?');

    $this->postJson('/support-copilot/feedback', $followUp + ['rating' => 'down', 'comment' => 'Österreich fehlt'])->assertOk();
    $this->postJson('/support-copilot/feedback', $liked + ['rating' => 'up'])->assertOk();

    $this->artisan('copilot:feedback-export', ['--path' => $path, '--dry-run' => true])->assertSuccessful();
    expect(File::exists($path))->toBeFalse();

    $this->artisan('copilot:feedback-export', ['--path' => $path])->assertSuccessful();

    $cases = EvalCase::load($path);
    File::delete($path);

    expect($cases)->toHaveCount(1)
        ->and($cases[0]->id)->toBe('feedback-'.$followUp['request'])
        ->and($cases[0]->turns)->toBe(['Wie lange dauert die Lieferung?', 'Und nach Österreich?'])
        ->and($cases[0]->note)->toContain('Österreich fehlt')->toContain('1–3 Werktage');
});
