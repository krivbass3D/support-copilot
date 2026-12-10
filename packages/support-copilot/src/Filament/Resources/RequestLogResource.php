<?php

namespace Krivbass3d\SupportCopilot\Filament\Resources;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Filament\Resources\RequestLogResource\Pages\ListRequestLogs;
use Krivbass3d\SupportCopilot\Models\Feedback;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use UnitEnum;

/**
 * Read-only request log: outcome, tokens and estimated cost per question
 * (question masked).
 */
class RequestLogResource extends Resource
{
    protected static ?string $model = RequestLog::class;

    protected static ?string $slug = 'assistant-log';

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return (string) __('support-copilot::admin.log.label');
    }

    public static function getPluralModelLabel(): string
    {
        return (string) __('support-copilot::admin.log.plural_label');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return config('support-copilot.handoff.navigation_group', 'Support');
    }

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return 'heroicon-o-chart-bar';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('feedback'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('support-copilot::admin.log.fields.time'))
                    ->dateTime('d.m.Y H:i:s')
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('support-copilot::admin.fields.status'))
                    ->badge()
                    ->color(fn (string $state) => self::statusColor($state)),
                TextColumn::make('reason')
                    ->label(__('support-copilot::admin.fields.reason'))
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('question')
                    ->label(__('support-copilot::admin.log.fields.question'))
                    ->limit(80)
                    ->tooltip(fn (RequestLog $record) => $record->question)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('feedback.rating')
                    ->label(__('support-copilot::admin.log.fields.rating'))
                    ->formatStateUsing(fn (string $state) => $state === Feedback::UP ? '👍' : '👎')
                    ->tooltip(fn (RequestLog $record) => $record->feedback?->comment)
                    ->placeholder('—'),
                TextColumn::make('channel')
                    ->label(__('support-copilot::admin.log.fields.channel'))
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
                TextColumn::make('locale')
                    ->label(__('support-copilot::admin.fields.locale'))
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('customer_type')
                    ->label(__('support-copilot::admin.fields.customer'))
                    ->formatStateUsing(fn (string $state) => __('support-copilot::admin.customer.'.$state))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('tokens')
                    ->label(__('support-copilot::admin.log.fields.tokens'))
                    ->state(fn (RequestLog $record) => "{$record->input_tokens} / {$record->output_tokens} / {$record->embedding_tokens}")
                    ->tooltip(__('support-copilot::admin.log.tokens_hint')),
                TextColumn::make('cost_eur')
                    ->label(__('support-copilot::admin.log.fields.cost'))
                    ->formatStateUsing(fn (string $state) => number_format((float) $state, 5, ',', '.').' €')
                    ->sortable(),
                TextColumn::make('duration_ms')
                    ->label(__('support-copilot::admin.log.fields.duration'))
                    ->formatStateUsing(fn (int $state) => number_format($state / 1000, 1, ',', '.').' s')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('support-copilot::admin.fields.status'))
                    ->multiple()
                    ->options(array_combine(
                        array_map(fn (AnswerStatus $status) => $status->value, AnswerStatus::cases()),
                        array_map(fn (AnswerStatus $status) => $status->value, AnswerStatus::cases()),
                    )),
                SelectFilter::make('channel')
                    ->label(__('support-copilot::admin.log.fields.channel'))
                    ->options(['api' => 'api', 'stream' => 'stream', 'cli' => 'cli', RequestLog::CHANNEL_EVAL => RequestLog::CHANNEL_EVAL, RequestLog::CHANNEL_OPERATOR => RequestLog::CHANNEL_OPERATOR]),
                SelectFilter::make('rating')
                    ->label(__('support-copilot::admin.log.fields.rating'))
                    ->options([
                        Feedback::UP => '👍',
                        Feedback::DOWN => '👎',
                        'none' => __('support-copilot::admin.log.unrated'),
                    ])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        Feedback::UP, Feedback::DOWN => $query->whereHas('feedback', fn (Builder $feedback) => $feedback->where('rating', $data['value'])),
                        'none' => $query->whereDoesntHave('feedback'),
                        default => $query,
                    }),
                Filter::make('today')
                    ->label(__('support-copilot::admin.log.today'))
                    ->query(fn (Builder $query) => $query->where('created_at', '>=', RequestLog::startOfToday())),
            ])
            ->poll('60s');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRequestLogs::route('/'),
        ];
    }

    private static function statusColor(string $status): string
    {
        return match ($status) {
            AnswerStatus::Answered->value => 'success',
            AnswerStatus::Blocked->value => 'danger',
            AnswerStatus::Unavailable->value => 'warning',
            default => 'gray',
        };
    }
}
