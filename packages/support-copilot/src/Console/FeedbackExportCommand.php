<?php

namespace Krivbass3d\SupportCopilot\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Krivbass3d\SupportCopilot\Conversations\MessageRole;
use Krivbass3d\SupportCopilot\Eval\EvalCase;
use Krivbass3d\SupportCopilot\Models\Feedback;
use Krivbass3d\SupportCopilot\Models\Message;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Krivbass3d\SupportCopilot\Security\PiiMasker;
use Krivbass3d\SupportCopilot\Usage\QualityStats;

/**
 * Writes thumbs-down answers as eval case drafts: the masked question
 * (with up to two earlier questions of the conversation as turns), the
 * answer the customer saw and their comment in "note". Status, sources and
 * facts are placeholders: review each draft, fill in what a good answer
 * needs and copy it into the eval set. The eval set itself is never changed.
 */
class FeedbackExportCommand extends Command
{
    public const MAX_TURNS = 3;

    public const MAX_ANSWER_CHARS = 300;

    protected $signature = 'copilot:feedback-export
        {--days=30 : Thumbs-down ratings of the last N days}
        {--limit=100 : At most this many drafts}
        {--path= : Output file (default: support-copilot.feedback.export_path)}
        {--dry-run : Only count, write nothing}';

    protected $description = 'Export thumbs-down answers as eval case drafts';

    public function handle(PiiMasker $pii): int
    {
        $days = max(1, (int) $this->option('days'));
        $limit = max(1, (int) $this->option('limit'));
        $path = (string) ($this->option('path') ?: config('support-copilot.feedback.export_path', 'database/data/eval/feedback-candidates.json'));
        $path = Str::startsWith($path, '/') ? $path : base_path($path);

        $ratings = Feedback::query()
            ->where('rating', Feedback::DOWN)
            ->whereHas('request', fn ($query) => $query->where('channel', '!=', RequestLog::CHANNEL_EVAL)
                ->where('created_at', '>=', QualityStats::since($days)))
            ->with('request')
            ->latest('id')
            ->limit($limit)
            ->get();

        $cases = [];

        foreach ($ratings as $feedback) {
            $log = $feedback->request;

            if ($log === null) {
                continue;
            }

            $case = $this->draft($feedback, $log, $pii);
            EvalCase::fromArray($case); // the draft must load as an eval case
            $cases[] = $case;
        }

        $this->components->twoColumnDetail("Thumbs down, last {$days} days", (string) count($cases));

        if ($cases === []) {
            $this->components->info('Nothing to export.');

            return self::SUCCESS;
        }

        if ((bool) $this->option('dry-run')) {
            $this->components->info('Dry run: nothing written.');

            return self::SUCCESS;
        }

        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode(['cases' => $cases], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

        $this->components->info("Drafts written to {$path}. Review status, sources and facts before copying cases into the eval set.");

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(Feedback $feedback, RequestLog $log, PiiMasker $pii): array
    {
        $turns = [$log->question];
        $answer = null;

        if ($log->conversation_id !== null) {
            // Messages of this turn and before it (they are stored before the log row).
            $messages = Message::query()
                ->where('conversation_id', $log->conversation_id)
                ->where('created_at', '<=', $log->created_at)
                ->orderBy('id')
                ->get();

            $questions = $messages->where('role', MessageRole::User)->pluck('content')->map(fn ($text) => (string) $text)->values()->all();
            $turns = $questions === [] ? $turns : array_slice($questions, -self::MAX_TURNS);
            $answer = $messages->where('role', MessageRole::Assistant)->last()?->content;
        }

        $note = array_filter([
            "👎 from a {$log->customer_type} customer on {$log->created_at?->toDateString()}, status \"{$log->status}\".",
            $feedback->comment !== null ? 'Comment: '.$feedback->comment : null,
            $answer !== null ? 'Answer: '.Str::limit($pii->mask((string) $answer)->text, self::MAX_ANSWER_CHARS) : null,
            'TODO: set the expected status, sources and facts.',
        ]);

        return [
            'id' => 'feedback-'.$log->id,
            'category' => 'feedback',
            'locale' => $log->locale,
            'turns' => $turns,
            'status' => ['answered'],
            'sources' => [],
            'facts' => [],
            'forbidden' => [],
            'note' => implode(' ', $note),
        ];
    }
}
