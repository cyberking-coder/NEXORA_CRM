<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Models\Admin;
use App\Models\FailedJob;
use Filament\Pages\Page;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;

/** Dead-letter list (G5): jobs that failed after all retries. Retry puts them back on their queue. */
final class FailedJobs extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $navigationLabel = 'Failed jobs';

    protected static ?string $title = 'Failed jobs';

    protected static string $view = 'admin.failed-jobs';

    public static function getNavigationBadge(): ?string
    {
        $count = FailedJob::query()->count();

        return $count > 0 ? (string) $count : null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(FailedJob::query())
            ->defaultSort('failed_at', 'desc')
            ->columns([
                TextColumn::make('job')->label('Job')->state(fn (FailedJob $r) => $r->jobName()),
                TextColumn::make('queue')->badge(),
                TextColumn::make('tenant')->label('Tenant id')->state(fn (FailedJob $r) => $r->tenantId()),
                TextColumn::make('error')->label('Error')->state(fn (FailedJob $r) => $r->summary())->limit(90)->tooltip(fn (FailedJob $r) => $r->summary()),
                TextColumn::make('failed_at')->label('Failed')->dateTime('j M Y, g:i:s a')->timezone('Asia/Kolkata')->sortable(),
            ])
            ->actions([
                Action::make('retry')->icon('heroicon-o-arrow-path')->action(fn (FailedJob $r) => $this->retry([$r->uuid])),
                Action::make('delete')->color('danger')->icon('heroicon-o-trash')->requiresConfirmation()
                    ->action(fn (FailedJob $r) => $this->forget([$r->uuid])),
            ])
            ->bulkActions([
                BulkAction::make('retry')->icon('heroicon-o-arrow-path')->action(fn (Collection $rows) => $this->retry(array_values($rows->map(fn (FailedJob $r): string => $r->uuid)->all()))),
                BulkAction::make('delete')->color('danger')->requiresConfirmation()->action(fn (Collection $rows) => $this->forget(array_values($rows->map(fn (FailedJob $r): string => $r->uuid)->all()))),
            ]);
    }

    /** @param  list<string>  $uuids */
    private function retry(array $uuids): void
    {
        Artisan::call('queue:retry', ['id' => $uuids]);
        activity('admin')->causedBy(Admin::current())->event('jobs.retried')->withProperties(['uuids' => $uuids])->log('jobs.retried');
    }

    /** @param  list<string>  $uuids */
    private function forget(array $uuids): void
    {
        foreach ($uuids as $uuid) {
            Artisan::call('queue:forget', ['id' => $uuid]);
        }
        activity('admin')->causedBy(Admin::current())->event('jobs.deleted')->withProperties(['uuids' => $uuids])->log('jobs.deleted');
    }
}
