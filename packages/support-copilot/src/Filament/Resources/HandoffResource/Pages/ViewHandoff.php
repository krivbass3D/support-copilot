<?php

namespace Krivbass3d\SupportCopilot\Filament\Resources\HandoffResource\Pages;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Krivbass3d\SupportCopilot\Conversations\ConversationStore;
use Krivbass3d\SupportCopilot\Conversations\HandoffStatus;
use Krivbass3d\SupportCopilot\Filament\Resources\HandoffResource;
use Krivbass3d\SupportCopilot\Mail\OperatorReply;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Throwable;

/**
 * One request: details, the transcript and the operator actions.
 */
class ViewHandoff extends ViewRecord
{
    protected static string $resource = HandoffResource::class;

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
                ->action(function (array $data, ConversationStore $store) {
                    $conversation = $this->conversation();
                    $reply = $store->reply($conversation, (string) $data['text'], $this->operatorId(), $this->operatorName());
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
                }),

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
