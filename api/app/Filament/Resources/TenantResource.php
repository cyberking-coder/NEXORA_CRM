<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\TenantResource\Pages\ListTenants;
use App\Models\Admin;
use App\Modules\Tenancy\Models\Tenant;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Businesses on the platform. Staff can suspend and reactivate; they never edit customer data here. */
final class TenantResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationLabel = 'Businesses';

    protected static ?string $modelLabel = 'business';

    /** @return Builder<Tenant> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('plan')
            ->addSelect(['members_count' => DB::table('memberships')->selectRaw('count(*)')->whereColumn('memberships.tenant_id', 'tenants.id')]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('plan.name')->label('Plan'),
                TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    Tenant::STATUS_ACTIVE => 'success',
                    Tenant::STATUS_TRIAL => 'info',
                    Tenant::STATUS_SUSPENDED => 'danger',
                    default => 'gray',
                }),
                TextColumn::make('members_count')->label('Members')->numeric(),
                TextColumn::make('trial_ends_at')->label('Trial ends')->date('j M Y')->timezone('Asia/Kolkata'),
                TextColumn::make('created_at')->label('Created')->dateTime('j M Y, g:i a')->timezone('Asia/Kolkata')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    Tenant::STATUS_TRIAL => 'Trial',
                    Tenant::STATUS_ACTIVE => 'Active',
                    Tenant::STATUS_SUSPENDED => 'Suspended',
                    Tenant::STATUS_CANCELLED => 'Cancelled',
                ]),
            ])
            ->actions([
                Action::make('suspend')
                    ->color('danger')
                    ->icon('heroicon-o-pause-circle')
                    ->visible(fn (Tenant $record) => $record->isUsable())
                    ->requiresConfirmation()
                    ->modalDescription('Everyone in this business loses access until it is reactivated. Their data is kept.')
                    ->form([Textarea::make('reason')->label('Reason (shown in the audit log)')->required()->maxLength(255)])
                    ->action(function (Tenant $record, array $data): void {
                        $record->forceFill(['status' => Tenant::STATUS_SUSPENDED, 'suspended_reason' => $data['reason']])->save();
                        activity('admin')->causedBy(Admin::current())->performedOn($record)->event('tenant.suspended')->withProperties(['reason' => $data['reason']])->log('tenant.suspended');
                    }),
                Action::make('activate')
                    ->color('success')
                    ->icon('heroicon-o-play-circle')
                    ->visible(fn (Tenant $record) => $record->status === Tenant::STATUS_SUSPENDED)
                    ->requiresConfirmation()
                    ->action(function (Tenant $record): void {
                        $status = $record->trial_ends_at !== null && $record->trial_ends_at->isFuture() ? Tenant::STATUS_TRIAL : Tenant::STATUS_ACTIVE;
                        $record->forceFill(['status' => $status, 'suspended_reason' => null])->save();
                        activity('admin')->causedBy(Admin::current())->performedOn($record)->event('tenant.activated')->log('tenant.activated');
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListTenants::route('/')];
    }
}
