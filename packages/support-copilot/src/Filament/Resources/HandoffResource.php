<?php

namespace Krivbass3d\SupportCopilot\Filament\Resources;

use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Krivbass3d\SupportCopilot\Conversations\HandoffStatus;
use Krivbass3d\SupportCopilot\Conversations\MessageRole;
use Krivbass3d\SupportCopilot\Filament\Resources\HandoffResource\Pages\ListHandoffs;
use Krivbass3d\SupportCopilot\Filament\Resources\HandoffResource\Pages\ViewHandoff;
use Krivbass3d\SupportCopilot\Models\Conversation;
use UnitEnum;

/**
 * The operator queue: conversations whose customer asked for a human.
 * Read-only apart from the actions on the view page (take, reply, resolve).
 */
class HandoffResource extends Resource
{
    protected static ?string $model = Conversation::class;

    protected static ?string $slug = 'support-requests';

    public static function getModelLabel(): string
    {
        return (string) __('support-copilot::admin.label');
    }

    public static function getPluralModelLabel(): string
    {
        return (string) __('support-copilot::admin.plural_label');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return config('support-copilot.handoff.navigation_group', 'Support');
    }

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return 'heroicon-o-lifebuoy';
    }

    public static function getNavigationBadge(): ?string
    {
        $open = Conversation::query()->where('handoff_status', HandoffStatus::Open->value)->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'danger';
    }

    /**
     * @return Builder<Conversation>
     */
    public static function getEloquentQuery(): Builder
    {
        return Conversation::query()->handoffs();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('handoff_requested_at', 'desc')
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('handoff_status')
                    ->label(__('support-copilot::admin.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (HandoffStatus $state) => $state->label())
                    ->color(fn (HandoffStatus $state) => $state->color()),
                TextColumn::make('last_question')
                    ->label(__('support-copilot::admin.fields.last_question'))
                    ->state(fn (Conversation $record) => self::lastQuestion($record))
                    ->wrap(),
                TextColumn::make('customer_type')
                    ->label(__('support-copilot::admin.fields.customer'))
                    ->formatStateUsing(fn (Conversation $record) => self::customer($record)),
                TextColumn::make('locale')->label(__('support-copilot::admin.fields.locale'))->badge()->color('gray'),
                TextColumn::make('assignee_name')
                    ->label(__('support-copilot::admin.fields.assignee'))
                    ->placeholder('—'),
                TextColumn::make('handoff_requested_at')
                    ->label(__('support-copilot::admin.fields.requested_at'))
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('handoff_status')
                    ->label(__('support-copilot::admin.fields.status'))
                    ->multiple()
                    ->options(self::statusOptions())
                    ->default([HandoffStatus::Open->value, HandoffStatus::InProgress->value]),
            ])
            ->recordActions([ViewAction::make()])
            ->poll('30s');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('support-copilot::admin.sections.request'))
                ->columns(3)
                ->schema([
                    TextEntry::make('handoff_status')
                        ->label(__('support-copilot::admin.fields.status'))
                        ->badge()
                        ->formatStateUsing(fn (HandoffStatus $state) => $state->label())
                        ->color(fn (HandoffStatus $state) => $state->color()),
                    TextEntry::make('handoff_reason')
                        ->label(__('support-copilot::admin.fields.reason'))
                        ->formatStateUsing(fn (?string $state) => __('support-copilot::admin.reason.'.($state ?? 'button'))),
                    TextEntry::make('handoff_requested_at')
                        ->label(__('support-copilot::admin.fields.requested_at'))
                        ->dateTime('d.m.Y H:i'),
                    TextEntry::make('contact_email')
                        ->label(__('support-copilot::admin.fields.email'))
                        ->state(fn (Conversation $record) => $record->contact_email)
                        ->placeholder('—')
                        ->copyable(),
                    TextEntry::make('customer_type')
                        ->label(__('support-copilot::admin.fields.customer'))
                        ->formatStateUsing(fn (Conversation $record) => self::customer($record)),
                    TextEntry::make('assignee_name')
                        ->label(__('support-copilot::admin.fields.assignee'))
                        ->placeholder('—'),
                    TextEntry::make('handoff_note')
                        ->label(__('support-copilot::admin.fields.note'))
                        ->placeholder('—')
                        ->columnSpanFull(),
                ]),
            Section::make(__('support-copilot::admin.sections.transcript'))
                ->description(__('support-copilot::admin.transcript_hint'))
                ->schema([
                    ViewEntry::make('transcript')
                        ->hiddenLabel()
                        ->state(fn (Conversation $record) => $record->messages()->get())
                        ->view('support-copilot::filament.transcript'),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListHandoffs::route('/'),
            'view' => ViewHandoff::route('/{record}'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        $options = [];
        foreach (HandoffStatus::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }

    private static function lastQuestion(Conversation $record): string
    {
        $content = $record->messages()
            ->reorder('id', 'desc')
            ->where('role', MessageRole::User->value)
            ->value('content');

        return Str::limit((string) ($content ?? $record->handoff_note ?? ''), 90);
    }

    private static function customer(Conversation $record): string
    {
        $type = (string) __('support-copilot::admin.customer.'.$record->customer_type);

        return match (true) {
            $record->user_id !== null => "{$type} #{$record->user_id}",
            $record->order_reference !== null => "{$type} {$record->order_reference}",
            default => $type,
        };
    }
}
