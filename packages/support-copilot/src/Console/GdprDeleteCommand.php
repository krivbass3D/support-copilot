<?php

namespace Krivbass3d\SupportCopilot\Console;

use Illuminate\Console\Command;
use Krivbass3d\SupportCopilot\Console\Concerns\ResolvesCustomer;
use Krivbass3d\SupportCopilot\Events\CustomerDataErased;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Privacy\CustomerData;

/**
 * GDPR erasure request. Without --force it only shows what would be
 * deleted. With --force it asks once more (skipped with --no-interaction)
 * and deletes in one transaction; this cannot be undone.
 */
class GdprDeleteCommand extends Command
{
    use ResolvesCustomer;

    protected $signature = 'copilot:gdpr-delete
        {email : Customer e-mail (handoff contact or shop account)}
        {--user=* : Also delete conversations of these shop user ids}
        {--force : Really delete (default: dry run)}';

    protected $description = 'Delete a customer\'s conversations, messages, handoffs, request log and feedback (GDPR)';

    public function handle(CustomerData $data): int
    {
        $email = $this->email();
        if ($email === null) {
            return self::FAILURE;
        }

        $userIds = $this->userIds($data, $email);
        $counts = $data->counts($email, $userIds);
        $this->showCounts($userIds, $counts);

        if (array_sum($counts) === 0) {
            $this->components->info('Nothing stored for this customer.');

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $this->components->info('Dry run: nothing deleted. Run again with --force to delete permanently.');

            return self::SUCCESS;
        }

        if ($this->input->isInteractive() && ! $this->confirm('Delete this data permanently? This cannot be undone.')) {
            $this->components->warn('Cancelled: nothing deleted.');

            return self::FAILURE;
        }

        $deleted = $data->erase($email, $userIds);
        rescue(fn () => event(new CustomerDataErased(Conversation::hashEmail($email), $userIds, $deleted)));

        $this->components->info('Deleted.');

        return self::SUCCESS;
    }
}
