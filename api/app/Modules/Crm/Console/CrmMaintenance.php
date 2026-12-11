<?php

declare(strict_types=1);

namespace App\Modules\Crm\Console;

use App\Modules\Crm\Actions\AssignLead;
use App\Modules\Crm\Actions\ScoreLead;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Document;
use App\Modules\Crm\Models\File;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Task;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Support\Files;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Scheduled CRM housekeeping, one business at a time:
 *   reassign  leads nobody contacted within their rule's "reassign after" minutes (D-022)
 *   rescore   recompute lead scores with time decay
 *   purge     delete records in the bin for 30+ days (D-005) and expired files (D-027)
 */
final class CrmMaintenance extends Command
{
    protected $signature = 'crm:maintain {task : reassign | rescore | purge}';

    protected $description = 'CRM housekeeping for every active business';

    public function handle(Tenancy $tenancy, AssignLead $assign, ScoreLead $score, Files $files): int
    {
        $task = (string) $this->argument('task');
        if (! in_array($task, ['reassign', 'rescore', 'purge'], true)) {
            $this->error('Unknown task.');

            return self::INVALID;
        }
        $done = 0;
        Tenant::query()->whereIn('status', ['trial', 'active'])->orderBy('id')->each(function (Tenant $tenant) use ($tenancy, $task, $assign, $score, $files, &$done): void {
            try {
                $done += (int) $tenancy->run($tenant, fn () => match ($task) {
                    'reassign' => $this->reassign($assign),
                    'rescore' => $this->rescore($score),
                    default => $this->purge($files),
                });
            } catch (Throwable $e) {
                Log::error("crm.{$task}_failed", ['tenant' => $tenant->ulid, 'error' => $e->getMessage()]);
            }
        });
        $this->info("{$task}: {$done}");

        return self::SUCCESS;
    }

    private function reassign(AssignLead $assign): int
    {
        $count = 0;
        foreach (AssignmentRule::query()->where('active', true)->whereNotNull('reassign_after_minutes')->get() as $rule) {
            Lead::query()->where('assignment_rule_id', $rule->id)->where('status', 'New')->whereNull('first_contacted_at')
                ->where('assigned_at', '<', now()->subMinutes((int) $rule->reassign_after_minutes))
                ->limit(500)->get()
                ->each(function (Lead $lead) use ($assign, &$count): void {
                    $previous = $lead->owner_id;
                    $lead->forceFill(['owner_id' => null])->saveQuietly();
                    if ($assign->assign($lead, $previous === null ? [] : [$previous]) === null) {
                        // Nobody else available: keep it with the same person, try again later.
                        $lead->forceFill(['owner_id' => $previous, 'assigned_at' => now()])->saveQuietly();

                        return;
                    }
                    $count++;
                });
        }

        return $count;
    }

    private function rescore(ScoreLead $score): int
    {
        $count = 0;
        Lead::query()->whereNotIn('status', ['Converted', 'Unqualified'])->chunkById(500, function ($leads) use ($score, &$count): void {
            foreach ($leads as $lead) {
                $score->apply($lead);
                $count++;
            }
        });

        return $count;
    }

    private function purge(Files $files): int
    {
        $cutoff = now()->subDays(30);
        $count = 0;
        // Children first so foreign keys never block the parents.
        $types = [Task::class => null, Ticket::class => 'ticket', Deal::class => 'deal', Lead::class => 'lead', Contact::class => 'contact', Company::class => 'company', Document::class => null];
        foreach ($types as $class => $morph) {
            $class::onlyTrashed()->where('deleted_at', '<', $cutoff)->chunkById(500, function ($records) use ($morph, &$count): void {
                $ids = $records->modelKeys();
                if ($morph !== null) {
                    DB::table('taggables')->where('taggable_type', $morph)->whereIn('taggable_id', $ids)->delete();
                    DB::table('custom_field_values')->where('record_type', $morph)->whereIn('record_id', $ids)->delete();
                    DB::table('followers')->where('followable_type', $morph)->whereIn('followable_id', $ids)->delete();
                    DB::table('external_ids')->where('record_type', $morph)->whereIn('record_id', $ids)->delete();
                    Document::query()->where('documentable_type', $morph)->whereIn('documentable_id', $ids)->delete();
                }
                foreach ($records as $record) {
                    $record->forceDelete();
                    $count++;
                }
            });
        }
        // Timeline entries no longer attached to anything.
        $count += Activity::query()->whereNull('lead_id')->whereNull('contact_id')->whereNull('company_id')->whereNull('deal_id')->whereNull('ticket_id')->delete();

        // Uploads never confirmed, rejected files, expired exports and reports, and files of
        // documents removed from every record: delete the objects too.
        File::query()->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('status', 'pending')->where('expires_at', '<', now()))
            ->orWhere('status', 'rejected')
            ->orWhere(fn ($q) => $q->whereIn('purpose', ['export', 'import_report'])->where('expires_at', '<', now()))
            ->orWhere(fn ($q) => $q->where('purpose', 'document')->where('created_at', '<', $cutoff)->whereNotExists(
                fn ($q) => $q->selectRaw('1')->from('documents')->whereColumn('documents.file_id', 'files.id')
            ))
        )->whereNotExists(fn ($q) => $q->selectRaw('1')->from('imports')->whereColumn('imports.file_id', 'files.id'))
            ->chunkById(200, function ($old) use ($files, &$count): void {
                foreach ($old as $file) {
                    $files->disk()->delete($file->path);
                    $file->forceDelete();
                    $count++;
                }
            });

        return $count;
    }
}
