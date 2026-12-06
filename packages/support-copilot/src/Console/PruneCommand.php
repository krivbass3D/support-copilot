<?php

namespace Krivbass3d\SupportCopilot\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Krivbass3d\SupportCopilot\Conversations\HandoffStatus;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Models\RequestLog;

/**
 * Retention cleanup: request log rows older than usage.retention_days and
 * conversations (with their messages) idle longer than
 * conversation.retention_days. Conversations with an open or running
 * handoff are kept until an operator resolves them.
 */
class PruneCommand extends Command
{
    protected $signature = 'copilot:prune
        {--dry-run : Only count what would be deleted}';

    protected $description = 'Delete old request log entries and idle conversations';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $logDays = max(1, (int) config('support-copilot.usage.retention_days', 30));
        $conversationDays = max(1, (int) config('support-copilot.conversation.retention_days', 30));

        $logs = RequestLog::query()->where('created_at', '<', now()->subDays($logDays));
        $conversations = self::idleConversations(now()->subDays($conversationDays));

        if ($dryRun) {
            $this->components->twoColumnDetail("Request log older than {$logDays} days", (string) $logs->count());
            $this->components->twoColumnDetail("Conversations idle longer than {$conversationDays} days", (string) $conversations->count());
            $this->components->info('Dry run: nothing deleted.');

            return self::SUCCESS;
        }

        $deletedLogs = $logs->delete();
        $deletedConversations = 0;

        // In chunks: messages are removed by the foreign key cascade.
        do {
            $ids = (clone $conversations)->limit(500)->pluck('id');
            $deletedConversations += $ids->isEmpty() ? 0 : Conversation::query()->whereKey($ids)->delete();
        } while ($ids->isNotEmpty());

        $this->components->twoColumnDetail('Request log rows deleted', (string) $deletedLogs);
        $this->components->twoColumnDetail('Conversations deleted', (string) $deletedConversations);

        return self::SUCCESS;
    }

    /**
     * @return Builder<Conversation>
     */
    public static function idleConversations(Carbon $before): Builder
    {
        return Conversation::query()
            ->whereRaw('coalesce(last_message_at, updated_at, created_at) < ?', [$before])
            ->where(fn (Builder $query) => $query
                ->whereNull('handoff_status')
                ->orWhereNotIn('handoff_status', [HandoffStatus::Open->value, HandoffStatus::InProgress->value]));
    }
}
