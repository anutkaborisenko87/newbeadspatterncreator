<?php

namespace App\Filament\Resources\BlogReports;

use App\Filament\Resources\BlogReports\Pages\ListBlogReports;
use App\Models\BlogReport;
use App\Services\BlogModeration;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BlogReportResource extends Resource
{
    protected static ?string $model = BlogReport::class;

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    public static function getNavigationGroup(): string
    {
        return __('reports.navigation_group');
    }

    public static function getPluralModelLabel(): string
    {
        return __('blog.moderation_heading');
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            TextColumn::make('scope')->label(__('reports.target'))->formatStateUsing(fn ($state) => __('blog.report_scope_'.$state)),
            TextColumn::make('subject')->label(__('blog.title'))->searchable(),
            TextColumn::make('author.login')->label(__('blog.author')),
            TextColumn::make('reporter.login')->label(__('reports.reporter')),
            TextColumn::make('topic')->label(__('reports.topic'))->formatStateUsing(fn ($state) => __('reports.topics.'.$state)),
            TextColumn::make('status')->label(__('reports.status'))->formatStateUsing(fn ($state) => __('reports.statuses.'.$state)),
        ])->recordActions([
            ActionGroup::make(self::moderationActions()),
        ]);
    }

    private static function moderationActions(): array
    {
        $actions = [
            Action::make('details')->label(__('reports.details'))->icon(Heroicon::OutlinedEye)
                ->modalContent(fn (BlogReport $record) => view('filament.blog-report', ['report' => $record]))
                ->modalSubmitAction(false),
            Action::make('review')->label(__('reports.review'))->icon(Heroicon::OutlinedClipboardDocumentCheck)
                ->visible(fn (BlogReport $record) => $record->status === 'pending')
                ->schema([
                    Select::make('status')->label(__('reports.status'))->required()->options([
                        'upheld' => __('reports.statuses.upheld'),
                        'dismissed' => __('reports.statuses.dismissed'),
                    ]),
                    Textarea::make('decision')->label(__('reports.decision'))->required()->maxLength(4000),
                ])->action(fn (BlogReport $record, array $data, BlogModeration $moderation) =>
                    $moderation->review(auth()->user(), $record, $data['status'], $data['decision'])),
            Action::make('block')->label(fn (BlogReport $record) => __('blog.block_'.$record->scope))
                ->icon(Heroicon::OutlinedLockClosed)->color('danger')->requiresConfirmation()
                ->visible(fn (BlogReport $record) => $record->target() && !BlogModeration::blocked($record))
                ->action(fn (BlogReport $record, BlogModeration $moderation) =>
                    $moderation->setBlocked(auth()->user(), $record, true)),
            Action::make('restore')->label(fn (BlogReport $record) => __('blog.restore_'.$record->scope))
                ->icon(Heroicon::OutlinedLockOpen)->requiresConfirmation()
                ->visible(fn (BlogReport $record) => BlogModeration::blocked($record))
                ->action(fn (BlogReport $record, BlogModeration $moderation) =>
                    $moderation->setBlocked(auth()->user(), $record, false)),
        ];

        return array_map(fn (Action $action) => $action->hiddenLabel()
            ->tooltip(fn (Action $action) => $action->getLabel()), $actions);
    }

    public static function getPages(): array
    {
        return ['index' => ListBlogReports::route('/')];
    }
}
