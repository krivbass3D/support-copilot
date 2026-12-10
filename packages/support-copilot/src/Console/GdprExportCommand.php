<?php

namespace Krivbass3d\SupportCopilot\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Krivbass3d\SupportCopilot\Console\Concerns\ResolvesCustomer;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Privacy\CustomerData;

/**
 * GDPR access request: writes everything stored about a customer to a
 * JSON file (default: storage/app/support-copilot/, not public). Reads only.
 */
class GdprExportCommand extends Command
{
    use ResolvesCustomer;

    protected $signature = 'copilot:gdpr-export
        {email : Customer e-mail (handoff contact or shop account)}
        {--user=* : Also include conversations of these shop user ids}
        {--path= : Output file (default: storage/app/support-copilot/gdpr-export-<hash>.json)}';

    protected $description = 'Export a customer\'s conversations, messages, handoffs, request log and feedback (GDPR)';

    public function handle(CustomerData $data): int
    {
        $email = $this->email();
        if ($email === null) {
            return self::FAILURE;
        }

        $userIds = $this->userIds($data, $email);
        $this->showCounts($userIds, $data->counts($email, $userIds));

        $path = (string) ($this->option('path')
            ?: storage_path('app/support-copilot/gdpr-export-'.substr(Conversation::hashEmail($email), 0, 12).'.json'));

        File::ensureDirectoryExists(dirname($path));
        File::put($path, (string) json_encode(
            $data->export($email, $userIds),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));

        $this->components->info("Written to {$path}. It contains personal data: hand it over securely and delete it afterwards.");

        return self::SUCCESS;
    }
}
