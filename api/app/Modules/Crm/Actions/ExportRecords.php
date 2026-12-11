<?php

declare(strict_types=1);

namespace App\Modules\Crm\Actions;

use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Export;
use App\Modules\Crm\Models\File;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Notifications\ExportReady;
use App\Modules\Crm\Support\Files;
use App\Modules\Crm\Support\Notifier;
use App\Modules\Crm\Support\Spreadsheet;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Exports (spec §5): the rows the person could see when they asked, written to CSV or XLSX in
 * the private bucket; the link works for 24 hours and is announced in the bell.
 */
final class ExportRecords
{
    public const MAX_ROWS = 100_000;

    public const KEEP_HOURS = 24;

    public function __construct(private readonly Files $files, private readonly Members $members, private readonly Tenancy $tenancy) {}

    public function run(Export $export): void
    {
        $export->forceFill(['status' => 'running'])->save();
        $ids = (array) ($export->query['ids'] ?? []);
        try {
            [$header, $rows] = $this->definition($export->entity);
            $owners = [];
            foreach ($this->members->active() as $m) {
                $owners[$m['internal_id']] = $m['name'];
            }
            $count = 0;
            $path = Spreadsheet::write($export->format, $header, function (Closure $add) use ($ids, $rows, $owners, &$count): void {
                foreach (array_chunk($ids, 1000) as $chunk) {
                    foreach ($rows($chunk) as $record) {
                        $add(array_map(static fn ($v) => $v instanceof Closure ? $v($owners) : $v, $record));
                        $count++;
                    }
                }
            });

            $tenant = $this->tenancy->require();
            $file = File::query()->create([
                'purpose' => 'export',
                'disk' => (string) config('files.disk'),
                'path' => '',
                'name' => Str::plural($export->entity).'-'.now('Asia/Kolkata')->format('Y-m-d-His').'.'.$export->format,
                'declared_mime' => $export->format === 'csv' ? 'text/csv' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'size' => (int) filesize($path),
                'status' => 'ready',
                'scan_status' => 'clean',
                'uploaded_by' => $export->created_by,
                'expires_at' => now()->addHours(self::KEEP_HOURS),
            ]);
            $file->forceFill(['path' => "tenants/{$tenant->ulid}/export/{$file->ulid}.{$export->format}", 'detected_mime' => $file->declared_mime])->save();
            $this->files->disk()->putFileAs(dirname($file->path), new \Illuminate\Http\File($path), basename($file->path));
            @unlink($path);

            $export->forceFill(['status' => 'completed', 'row_count' => $count, 'file_id' => $file->id, 'finished_at' => now(), 'expires_at' => $file->expires_at])->save();
            Notifier::notifyAlways($export->created_by, 'export', "Your export of {$count} ".Str::plural($export->entity, $count).' is ready', '/settings?section=exports&export='.$export->ulid);
            $person = $export->created_by === null ? null : ($this->members->describe([$export->created_by])[$export->created_by] ?? null);
            if ($person !== null) {
                Notification::route('mail', $person['email'])->notify(new ExportReady(
                    $export->ulid,
                    "{$count} ".Str::plural($export->entity, $count),
                    $file->expires_at?->timezone('Asia/Kolkata')->format('j M Y, g:i a').' IST',
                ));
            }
            Audit::record('exports.completed', $export, ['entity' => $export->entity, 'rows' => $count], tenantId: $export->tenant_id);
        } catch (\Throwable $e) {
            $export->forceFill(['status' => 'failed', 'error' => 'The export stopped. Try again.', 'finished_at' => now()])->save();
            throw $e;
        }
    }

    /**
     * Header and a row reader per entity. Owner cells are closures resolved with member names.
     *
     * @return array{0: list<string>, 1: Closure(list<int>): iterable<list<mixed>>}
     */
    private function definition(string $entity): array
    {
        $tags = static fn (string $type, array $ids): array => DB::table('taggables')->join('tags', 'tags.id', '=', 'taggables.tag_id')
            ->where('taggable_type', $type)->whereIn('taggable_id', $ids)->get(['taggable_id', 'tags.name'])
            ->groupBy('taggable_id')->map(fn ($g) => $g->pluck('name')->sort()->implode(', '))->all();
        $owner = static fn (?int $id) => static fn (array $owners) => $id === null ? '' : ($owners[$id] ?? '');
        $time = static fn ($at) => $at?->setTimezone('Asia/Kolkata')->format('Y-m-d H:i');

        return match ($entity) {
            'lead' => [
                ['ID', 'First name', 'Last name', 'Email', 'Phone', 'Company', 'Job title', 'City', 'State', 'Source', 'Campaign', 'UTM source', 'UTM medium', 'UTM campaign', 'Status', 'Unqualified reason', 'Score', 'Band', 'Owner', 'Tags', 'Created', 'Last activity'],
                function (array $ids) use ($tags, $owner, $time): iterable {
                    $t = $tags('lead', $ids);
                    foreach (Lead::query()->whereIn('id', $ids)->orderBy('id')->get() as $l) {
                        yield [$l->ulid, $l->first_name, $l->last_name, $l->email, $l->phone, $l->company_name, $l->job_title, $l->city, $l->state, $l->source, $l->campaign, $l->utm_source, $l->utm_medium, $l->utm_campaign, $l->status, $l->unqualified_reason, $l->score, $l->score_band, $owner($l->owner_id), $t[$l->id] ?? '', $time($l->created_at), $time($l->last_activity_at)];
                    }
                },
            ],
            'contact' => [
                ['ID', 'First name', 'Last name', 'Email', 'Phone', 'Company', 'Job title', 'City', 'State', 'Source', 'Status', 'Lifecycle', 'Owner', 'Tags', 'Created', 'Last activity'],
                function (array $ids) use ($tags, $owner, $time): iterable {
                    $t = $tags('contact', $ids);
                    foreach (Contact::query()->with('company')->whereIn('id', $ids)->orderBy('id')->get() as $c) {
                        yield [$c->ulid, $c->first_name, $c->last_name, $c->email, $c->phone, $c->company?->name, $c->job_title, $c->city, $c->state, $c->source, $c->status, $c->lifecycle, $owner($c->owner_id), $t[$c->id] ?? '', $time($c->created_at), $time($c->last_activity_at)];
                    }
                },
            ],
            'company' => [
                ['ID', 'Name', 'Legal name', 'GSTIN', 'Industry', 'Size', 'Website', 'Email', 'Phone', 'City', 'State', 'Owner', 'Tags', 'Created'],
                function (array $ids) use ($tags, $owner, $time): iterable {
                    $t = $tags('company', $ids);
                    foreach (Company::query()->whereIn('id', $ids)->orderBy('id')->get() as $c) {
                        yield [$c->ulid, $c->name, $c->legal_name, $c->gstin, $c->industry, $c->size, $c->website, $c->email, $c->phone, $c->city, $c->state, $owner($c->owner_id), $t[$c->id] ?? '', $time($c->created_at)];
                    }
                },
            ],
            default => [
                ['ID', 'Deal', 'Pipeline', 'Stage', 'Value (INR)', 'Priority', 'Expected close', 'Contact', 'Company', 'Owner', 'Forecast', 'Won on', 'Lost on', 'Lost reason', 'Created'],
                function (array $ids) use ($owner, $time): iterable {
                    foreach (Deal::query()->with(['pipeline', 'stage', 'contact', 'company'])->whereIn('id', $ids)->orderBy('id')->get() as $d) {
                        yield [$d->ulid, $d->name, $d->pipeline->name, $d->stage->name, (float) $d->value, $d->priority, $d->close_date?->toDateString(), $d->contact?->name, $d->company?->name, $owner($d->owner_id), $d->forecast_category, $time($d->won_at), $time($d->lost_at), $d->lost_reason, $time($d->created_at)];
                    }
                },
            ],
        };
    }
}
