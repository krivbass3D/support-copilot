<?php

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Assist\OperatorAssistant;
use Krivbass3d\SupportCopilot\Assist\OperatorDraft;
use Krivbass3d\SupportCopilot\Conversations\ConversationStore;
use Krivbass3d\SupportCopilot\Conversations\HandoffStatus;
use Krivbass3d\SupportCopilot\Conversations\MessageRole;
use Krivbass3d\SupportCopilot\Filament\Resources\HandoffResource\Pages\ListHandoffs;
use Krivbass3d\SupportCopilot\Filament\Resources\HandoffResource\Pages\ViewHandoff;
use Krivbass3d\SupportCopilot\Mail\OperatorReply;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Livewire\Livewire;
use Lunar\Admin\Models\Staff;

/**
 * A conversation with one answered question; returns [conversation, token].
 *
 * @return array{0: Conversation, 1: string}
 */
function handoffConversation(?CustomerContext $customer = null): array
{
    $store = app(ConversationStore::class);
    [$conversation, $token] = $store->open(null, 'de', $customer ?? CustomerContext::anonymous());
    $store->record($conversation, 'Mein Paket ist beschädigt, Tel. 0151 23456789', new Answer(AnswerStatus::NotFound, 'Dazu habe ich nichts gefunden.', 'de', handoffSuggested: true));

    return [$conversation, $token];
}

describe('widget endpoints', function () {
    it('puts the conversation into the queue with the contact e-mail', function () {
        [$conversation, $token] = handoffConversation();

        $this->postJson('/support-copilot/handoff', [
            'conversation' => $token,
            'email' => 'kunde@example.test',
            'note' => 'Bitte ruft mich an: 0151 23456789',
            'reason' => 'suggested',
        ])->assertOk()->assertExactJson(['conversation' => $token, 'handoff' => 'open']);

        $conversation->refresh();

        expect($conversation->handoff_status)->toBe(HandoffStatus::Open)
            ->and($conversation->handoff_reason)->toBe('suggested')
            ->and($conversation->contact_email)->toBe('kunde@example.test')
            ->and($conversation->handoff_note)->toBe('Bitte ruft mich an: [PHONE]')
            ->and($conversation->handoff_requested_at)->not->toBeNull();

        // Encrypted at rest.
        expect(DB::table('support_copilot_conversations')->value('contact_email'))->not->toContain('kunde@example.test');
    });

    it('requires an e-mail from guests and uses the account e-mail for signed-in customers', function () {
        [, $token] = handoffConversation();

        $this->postJson('/support-copilot/handoff', ['conversation' => $token])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $user = User::factory()->create(['email' => 'anna@example.test']);
        [$conversation, $userToken] = handoffConversation(CustomerContext::user($user->id));

        $this->actingAs($user)->postJson('/support-copilot/handoff', ['conversation' => $userToken])->assertOk();

        expect($conversation->refresh()->contact_email)->toBe('anna@example.test');
    });

    it('needs a note when nothing was asked yet, and then starts a conversation', function () {
        $this->postJson('/support-copilot/handoff', ['email' => 'kunde@example.test'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('note');

        $token = $this->postJson('/support-copilot/handoff', ['email' => 'kunde@example.test', 'note' => 'Frage zu einer Rechnung'])
            ->assertOk()
            ->json('conversation');

        expect($token)->toBeString()->toHaveLength(40)
            ->and(Conversation::query()->handoffs()->count())->toBe(1);
    });

    it('does not let another visitor take over a signed-in customer\'s conversation', function () {
        $user = User::factory()->create();
        [$conversation, $token] = handoffConversation(CustomerContext::user($user->id));

        $newToken = $this->postJson('/support-copilot/handoff', ['conversation' => $token, 'email' => 'x@example.test', 'note' => 'Hallo'])
            ->assertOk()
            ->json('conversation');

        expect($newToken)->not->toBe($token)
            ->and($conversation->refresh()->handoff_status)->toBeNull();
    });

    it('returns operator replies only for the right token', function () {
        [$conversation, $token] = handoffConversation();
        $store = app(ConversationStore::class);
        $store->requestHandoff($conversation, 'kunde@example.test', null, 'button');
        $store->reply($conversation, 'Wir schicken dir Ersatz.', 1, 'Mia');

        $this->postJson('/support-copilot/conversation', ['conversation' => $token])
            ->assertOk()
            ->assertJsonPath('handoff', 'in_progress')
            ->assertJsonPath('replies.0.text', 'Wir schicken dir Ersatz.')
            ->assertJsonPath('replies.0.author', 'Mia');

        $this->postJson('/support-copilot/conversation', ['conversation' => 'unknown'])
            ->assertOk()
            ->assertExactJson(['handoff' => null, 'replies' => []]);
    });

    it('gives a verified guest\'s handoff and operator replies only with the same order', function () {
        $gateway = Mockery::mock(OrderGateway::class);
        $gateway->allows('verifyGuest')->andReturnUsing(fn (string $order, string $email) => $order === 'WH-AAAAAA' && $email === 'a@example.test' ? 'WH-AAAAAA' : null);
        app()->instance(OrderGateway::class, $gateway);

        [$conversation, $token] = handoffConversation(CustomerContext::guestOrder('WH-AAAAAA'));
        $guest = ['order' => 'WH-AAAAAA', 'email' => 'a@example.test'];

        // The token alone: a new conversation, the guest's one stays untouched.
        $newToken = $this->postJson('/support-copilot/handoff', ['conversation' => $token, 'email' => 'x@example.test', 'note' => 'Hallo'])
            ->assertOk()
            ->json('conversation');

        expect($newToken)->not->toBe($token)
            ->and($conversation->refresh()->handoff_status)->toBeNull();

        $this->postJson('/support-copilot/handoff', ['conversation' => $token, 'email' => 'a@example.test', 'guest' => $guest])
            ->assertOk()
            ->assertExactJson(['conversation' => $token, 'handoff' => 'open']);

        app(ConversationStore::class)->reply($conversation->refresh(), 'Deine Bestellung WH-AAAAAA ist unterwegs.', 1, 'Mia');

        $this->postJson('/support-copilot/conversation', ['conversation' => $token])
            ->assertOk()
            ->assertExactJson(['handoff' => null, 'replies' => []]);
        $this->postJson('/support-copilot/conversation', ['conversation' => $token, 'guest' => ['order' => 'WH-AAAAAA', 'email' => 'b@example.test']])
            ->assertOk()
            ->assertExactJson(['handoff' => null, 'replies' => []]);
        $this->postJson('/support-copilot/conversation', ['conversation' => $token, 'guest' => $guest])
            ->assertOk()
            ->assertJsonPath('handoff', 'in_progress')
            ->assertJsonPath('replies.0.text', 'Deine Bestellung WH-AAAAAA ist unterwegs.');
    });

    it('can be switched off', function () {
        config(['support-copilot.handoff.enabled' => false]);
        [, $token] = handoffConversation();

        $this->postJson('/support-copilot/handoff', ['conversation' => $token, 'email' => 'kunde@example.test'])->assertNotFound();
    });
});

describe('admin queue', function () {
    beforeEach(function () {
        $this->staff = Staff::factory()->create(['admin' => true, 'first_name' => 'Mia', 'last_name' => 'Muster']);
        $this->actingAs($this->staff, 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));
    });

    it('lists open requests and renders the transcript with masked data', function () {
        [$conversation, $token] = handoffConversation();
        app(ConversationStore::class)->requestHandoff($conversation, 'kunde@example.test', null, 'suggested');
        handoffConversation(); // no handoff: not in the queue

        $this->get('/lunar/support-requests')->assertOk()->assertSee('Mein Paket ist beschädigt');
        $this->get("/lunar/support-requests/{$conversation->id}")
            ->assertOk()
            ->assertSee('kunde@example.test')
            ->assertSee('[PHONE]')
            ->assertDontSee('0151 23456789');

        Livewire::test(ListHandoffs::class)->assertCanSeeTableRecords([$conversation])->assertCountTableRecords(1);
    });

    it('prefills the reply with the copilot draft and sends it without markers', function () {
        Mail::fake();
        [$conversation] = handoffConversation();
        app(ConversationStore::class)->requestHandoff($conversation, 'kunde@example.test', null, 'button');

        $assistant = Mockery::mock(OperatorAssistant::class);
        $assistant->expects('draft')->andReturn(new OperatorDraft(
            'Paket beschädigt, Ersatz offen.',
            'Wir schicken dir kostenlos Ersatz [1].',
            [new Citation(1, 'Beschädigte Ware', '/de/hilfe/retouren#schaden', 'help', 'retouren#schaden')],
        ));
        app()->instance(OperatorAssistant::class, $assistant);

        Livewire::test(ViewHandoff::class, ['record' => $conversation->getRouteKey()])
            ->mountAction('draft')
            ->assertActionDataSet(['text' => 'Wir schicken dir kostenlos Ersatz.'])
            ->assertSet('draft.summary', 'Paket beschädigt, Ersatz offen.')
            ->assertSet('draft.cited', 'Wir schicken dir kostenlos Ersatz [1].')
            ->assertSet('draft.sources', ['[1] Beschädigte Ware (/de/hilfe/retouren#schaden)'])
            ->setActionData(['text' => 'Wir schicken dir kostenlos Ersatz, sorry!'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        expect($conversation->messages()->where('role', MessageRole::Operator->value)->sole()->content)->toBe('Wir schicken dir kostenlos Ersatz, sorry!');
        Mail::assertSent(OperatorReply::class);
    });

    it('takes, replies by e-mail and resolves a request', function () {
        Mail::fake();
        [$conversation] = handoffConversation();
        app(ConversationStore::class)->requestHandoff($conversation, 'kunde@example.test', null, 'button');

        Livewire::test(ViewHandoff::class, ['record' => $conversation->getRouteKey()])
            ->callAction('take')
            ->assertHasNoActionErrors();

        expect($conversation->refresh()->handoff_status)->toBe(HandoffStatus::InProgress)
            ->and($conversation->assignee_id)->toBe($this->staff->id);

        Livewire::test(ViewHandoff::class, ['record' => $conversation->getRouteKey()])
            ->callAction('reply', ['text' => 'Wir schicken dir Ersatz.'])
            ->assertHasNoActionErrors();

        $reply = $conversation->messages()->where('role', MessageRole::Operator->value)->firstOrFail();

        expect($reply->content)->toBe('Wir schicken dir Ersatz.')
            ->and($reply->author_name)->toBe('Mia Muster')
            ->and($conversation->refresh()->assignee_name)->toBe('Mia Muster');

        Mail::assertSent(OperatorReply::class, fn (OperatorReply $mail) => $mail->hasTo('kunde@example.test') && $mail->reply->is($reply));

        Livewire::test(ViewHandoff::class, ['record' => $conversation->getRouteKey()])->callAction('resolve');

        expect($conversation->refresh()->handoff_status)->toBe(HandoffStatus::Resolved)
            ->and($conversation->resolved_at)->not->toBeNull();
    });

    it('validates the reply text', function () {
        [$conversation] = handoffConversation();
        app(ConversationStore::class)->requestHandoff($conversation, null, 'Hilfe', 'button');

        Livewire::test(ViewHandoff::class, ['record' => $conversation->getRouteKey()])
            ->callAction('reply', ['text' => ''])
            ->assertHasActionErrors(['text' => 'required']);
    });

    it('renders the reply e-mail in the conversation language', function () {
        [$conversation] = handoffConversation();
        $reply = app(ConversationStore::class)->reply($conversation, 'Wir schicken dir Ersatz.', 1, 'Mia');

        $mail = (new OperatorReply($reply))->locale('de');

        $mail->assertSeeInHtml('Wir schicken dir Ersatz.')
            ->assertSeeInHtml('Viele Grüße, Mia')
            ->assertHasSubject('Antwort auf deine Support-Anfrage bei '.config('support-copilot.answering.shop_name'));
    });
});
