<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Krivbass3d\SupportCopilot\Conversations\HandoffStatus;
use Krivbass3d\SupportCopilot\Conversations\MessageRole;
use Krivbass3d\SupportCopilot\Events\CustomerDataErased;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Models\Feedback;
use Krivbass3d\SupportCopilot\Models\Message;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Krivbass3d\SupportCopilot\Tests\Fixtures\User;

/**
 * A conversation with one question, answer, request log row and rating.
 */
function gdprConversation(?string $email = null, ?int $userId = null, string $question = 'Wo ist meine Bestellung?'): Conversation
{
    $conversation = Conversation::query()->create([
        'token_hash' => Conversation::hashToken(Str::random(40)),
        'locale' => 'de',
        'customer_type' => $userId === null ? 'anonymous' : 'customer',
        'user_id' => $userId,
        'handoff_status' => $email === null ? null : HandoffStatus::Open,
        'handoff_reason' => $email === null ? null : 'customer',
        'contact_email' => $email,
    ]);

    Message::query()->create(['conversation_id' => $conversation->id, 'role' => MessageRole::User, 'content' => $question, 'meta' => []]);
    Message::query()->create(['conversation_id' => $conversation->id, 'role' => MessageRole::Assistant, 'content' => 'Antwort', 'meta' => []]);

    $log = RequestLog::query()->create([
        'conversation_id' => $conversation->id,
        'channel' => 'widget',
        'locale' => 'de',
        'customer_type' => $conversation->customer_type,
        'status' => 'answered',
        'question' => $question,
        'created_at' => now(),
    ]);
    Feedback::query()->create(['request_id' => $log->id, 'rating' => 'down', 'comment' => 'falsch']);

    return $conversation;
}

it('stores a keyed hash of the contact e-mail and keeps it in step', function () {
    $conversation = gdprConversation('Max@Example.com ');

    expect($conversation->contact_email_hash)->toBe(Conversation::hashEmail('max@example.com'))
        ->and(DB::table('support_copilot_conversations')->value('contact_email_hash'))->not->toContain('example');

    $conversation->update(['contact_email' => null]);
    expect($conversation->fresh()->contact_email_hash)->toBeNull();
});

it('exports only the data of the customer, found by contact e-mail and shop account', function () {
    $user = User::query()->create(['name' => 'Max', 'email' => 'max@example.com', 'password' => 'x']);
    gdprConversation('max@example.com', question: 'Frage per Handoff');
    gdprConversation(userId: $user->id, question: 'Frage als Kunde');
    gdprConversation('other@example.com', question: 'Fremde Frage');
    $path = sys_get_temp_dir().'/gdpr-export-test.json';

    $this->artisan('copilot:gdpr-export', ['email' => 'MAX@example.com', '--path' => $path])
        ->expectsOutputToContain('Written to')
        ->assertSuccessful();

    $export = json_decode(File::get($path), true);
    File::delete($path);

    expect($export['subject']['user_ids'])->toBe([$user->id])
        ->and($export['conversations'])->toHaveCount(2)
        ->and($export['conversations'][0]['handoff']['contact_email'])->toBe('max@example.com')
        ->and($export['conversations'][0]['messages'])->toHaveCount(2)
        ->and(collect($export['requests'])->pluck('question')->all())->toBe(['Frage per Handoff', 'Frage als Kunde'])
        ->and($export['requests'][0]['feedback']['rating'])->toBe('down')
        ->and(json_encode($export))->not->toContain('Fremde Frage');
});

it('only counts on a dry run and deletes nothing', function () {
    gdprConversation('max@example.com');

    $this->artisan('copilot:gdpr-delete', ['email' => 'max@example.com'])
        ->expectsOutputToContain('Dry run')
        ->assertSuccessful();

    expect(Conversation::query()->count())->toBe(1)
        ->and(RequestLog::query()->count())->toBe(1);
});

it('keeps everything when the confirmation is declined', function () {
    gdprConversation('max@example.com');

    $this->artisan('copilot:gdpr-delete', ['email' => 'max@example.com', '--force' => true])
        ->expectsConfirmation('Delete this data permanently? This cannot be undone.', 'no')
        ->assertFailed();

    expect(Conversation::query()->count())->toBe(1);
});

it('deletes conversations, messages, request log and feedback of the customer only', function () {
    Event::fake([CustomerDataErased::class]);
    gdprConversation('max@example.com');
    $other = gdprConversation('other@example.com');

    $this->artisan('copilot:gdpr-delete', ['email' => 'max@example.com', '--force' => true])
        ->expectsConfirmation('Delete this data permanently? This cannot be undone.', 'yes')
        ->expectsOutputToContain('Deleted')
        ->assertSuccessful();

    expect(Conversation::query()->pluck('id')->all())->toBe([$other->id])
        ->and(Message::query()->count())->toBe(2)
        ->and(RequestLog::query()->pluck('conversation_id')->all())->toBe([$other->id])
        ->and(Feedback::query()->count())->toBe(1);

    Event::assertDispatched(CustomerDataErased::class, fn (CustomerDataErased $event) => $event->emailHash === Conversation::hashEmail('max@example.com')
        && $event->counts === ['conversations' => 1, 'messages' => 2, 'handoffs' => 1, 'requests' => 1, 'feedback' => 1]);
});

it('deletes without a question when run non-interactively with --force', function () {
    gdprConversation('max@example.com');

    $this->artisan('copilot:gdpr-delete', ['email' => 'max@example.com', '--force' => true, '--no-interaction' => true])
        ->assertSuccessful();

    expect(Conversation::query()->count())->toBe(0)->and(RequestLog::query()->count())->toBe(0);
});

it('rejects an invalid e-mail and reports when nothing is stored', function () {
    $this->artisan('copilot:gdpr-delete', ['email' => 'not-an-email'])->assertFailed();
    $this->artisan('copilot:gdpr-delete', ['email' => 'nobody@example.com', '--force' => true])
        ->expectsOutputToContain('Nothing stored')
        ->assertSuccessful();
});
