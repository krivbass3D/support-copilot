<?php

namespace Krivbass3d\SupportCopilot\Filament\Resources\HandoffResource\Pages;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Krivbass3d\SupportCopilot\Assist\OperatorAssistant;
use Krivbass3d\SupportCopilot\Conversations\ConversationStore;
use Krivbass3d\SupportCopilot\Conversations\HandoffStatus;
use Krivbass3d\SupportCopilot\Filament\Resources\HandoffResource;
use Krivbass3d\SupportCopilot\Mail\OperatorReply;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Throwable;

/**
 * One request: details, the transcript and the operator actions, including
 * a reply draft prepared by the copilot (OperatorAssistant).
 */
class ViewHandoff extends ViewRecord
{
    protected static string $resource = HandoffResource::class;

    /**
     * The last operator draft, shown in the "reply with draft" modal.
     *
     * @var array{summary: string, cited: string, notice: string|null, sources: list<string>, orders: list<string>}|null
     */
    public ?array $draft = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('take')
                ->label(__('support-copilot::admin.actions.take'))
                ->icon('heroicon-o-hand-raised')
                ->visible(fn () => $this->conversation()->assignee_id !== $this->operatorId() && $this->conversation()->handoff_status !== HandoffStatus::Resolved)
                ->action(function (ConversationStore $store) {
                    $store->assign($this->conversation(), $this->operatorId(), $this->operatorName());
                    Notification::make()->title(__('support-copilot::admin.notifications.taken'))->success()->send();
                }),

            Action::make('reply')
                ->label(__('support-copilot::admin.actions.reply'))
                ->icon('heroicon-o-paper-airplane')
                ->color('primary')
                ->modalDescription(fn () => $this->conversation()->contact_email !== null
                    ? __('support-copilot::admin.reply_hint', ['email' => $this->conversation()->contact_email])
                    : __('support-copilot::admin.reply_hint_no_email'))
                ->schema([
                    Textarea::make('text')
                        ->label(__('support-copilot::admin.fields.reply'))
                        ->required()
                        ->rows(6)
                        ->maxLength(4000),
                ])
                ->action(fn (array $data, ConversationStore $store) => $this->sendReply((string) $data['text'], $store)),

            // The copilot prepares a summary, the customer's orders and a cited draft; the operator edits and sends it.
            Action::make('draft')
                ->label(__('support-copilot::admin.actions.draft'))
                ->icon('heroicon-o-sparkles')
                ->color('gray')
                ->visible(fn () => $this->conversation()->handoff_status !== HandoffStatus::Resolved)
                ->modalWidth('3xl')
                ->modalDescription(__('support-copilot::admin.draft.hint'))
                ->fillForm(function (OperatorAssistant $assistant) {
                    $draft = $assistant->draft($this->conversation());
                    $this->draft = [
                        'summary' => $draft->summary,
                        'cited' => $draft->reply,
                        'notice' => $draft->notice,
                        'sources' => array_map(fn ($citation) => "[{$citation->number}] {$citation->title}".($citation->url !== null ? " ({$citation->url})" : ''), $draft->sources),
                        'orders' => array_map(fn ($order, $index) => '[O'.($index + 1)."] {$order->reference} · {$order->statusLabel} · {$order->total}", $draft->orders, array_keys($draft->orders)),
                    ];

                    return ['text' => $draft->plainReply()];
                })
                ->schema([
                    TextEntry::make('draft_notice')
                        ->hiddenLabel()
                        ->state(fn () => isset($this->draft['notice']) ? __('support-copilot::admin.draft.notice.'.$this->draft['notice']) : null)
                        ->visible(fn () => isset($this->draft['notice']))
                        ->color('warning'),
                    TextEntry::make('draft_summary')
                        ->label(__('support-copilot::admin.draft.summary'))
                        ->state(fn () => $this->draft['summary'] ?? null)
                        ->placeholder(__('support-copilot::admin.draft.none')),
                    TextEntry::make('draft_orders')
                        ->label(__('support-copilot::admin.draft.orders'))
                        ->state(fn () => $this->draft['orders'] ?? [])
                        ->listWithLineBreaks()
                        ->placeholder(__('support-copilot::admin.draft.none')),
                    TextEntry::make('draft_cited')
                        ->label(__('support-copilot::admin.draft.cited'))
                        ->state(fn () => $this->draft['cited'] ?? null)
                        ->placeholder(__('support-copilot::admin.draft.none')),
                    TextEntry::make('draft_sources')
                        ->label(__('support-copilot::admin.draft.sources'))
                        ->state(fn () => $this->draft['sources'] ?? [])
                        ->listWithLineBreaks()
                        ->placeholder(__('support-copilot::admin.draft.none')),
                    Textarea::make('text')
                        ->label(__('support-copilot::admin.fields.reply'))
                        ->required()
                        ->rows(6)
                        ->maxLength(4000),
                ])
                ->modalSubmitActionLabel(__('support-copilot::admin.actions.reply'))
                ->action(fn (array $data, ConversationStore $store) => $this->sendReply((string) $data['text'], $store)),

            Action::make('resolve')
                ->label(__('support-copilot::admin.actions.resolve'))
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn () => $this->conversation()->handoff_status !== HandoffStatus::Resolved)
                ->action(function (ConversationStore $store) {
                    $store->resolve($this->conversation());
                    Notification::make()->title(__('support-copilot::admin.notifications.resolved'))->success()->send();
                }),

            Action::make('reopen')
                ->label(__('support-copilot::admin.actions.reopen'))
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('gray')
                ->visible(fn () => $this->conversation()->handoff_status === HandoffStatus::Resolved)
                ->action(fn (ConversationStore $store) => $store->reopen($this->conversation())),
        ];
    }

    /**
     * Saves the reply (shown in the customer's chat) and e-mails it when there is a contact address.
     */
    private function sendReply(string $text, ConversationStore $store): void
    {
        $conversation = $this->conversation();
        $reply = $store->reply($conversation, $text, $this->operatorId(), $this->operatorName());
        $mailed = false;

        if ($conversation->contact_email !== null) {
            try {
                Mail::to($conversation->contact_email)->locale($conversation->locale)->send(new OperatorReply($reply));
                $mailed = true;
            } catch (Throwable $e) {
                Log::warning('Support copilot: operator reply e-mail failed', ['exception' => $e::class, 'conversation' => $conversation->id]);
            }
        }

        Notification::make()
            ->title(__($mailed ? 'support-copilot::admin.notifications.replied' : 'support-copilot::admin.notifications.replied_widget_only'))
            ->success()
            ->send();
    }

    private function conversation(): Conversation
    {
        /** @var Conversation $record */
        $record = $this->getRecord();

        return $record;
    }

    private function operatorId(): ?int
    {
        $id = Filament::auth()->id();

        return $id !== null ? (int) $id : null;
    }

    private function operatorName(): string
    {
        $user = Filament::auth()->user();

        return $user !== null ? Filament::getUserName($user) : 'Support';
    }
}
