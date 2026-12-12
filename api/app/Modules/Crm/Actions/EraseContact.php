<?php

declare(strict_types=1);

namespace App\Modules\Crm\Actions;

use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Document;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Task;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Support\CustomFields;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity as HistoryEntry;

/**
 * DPDP Act data-principal rights (spec §15, D-017): export everything about a person, and
 * erase it by anonymising the personal fields. Deals, tickets and (later) invoices stay so the
 * books and reports remain correct, but no longer name the person.
 */
final class EraseContact
{
    public function __construct(private readonly CustomFields $customFields) {}

    /** @return array<string, mixed> */
    public function export(Contact $contact): array
    {
        $leads = Lead::query()->where('converted_contact_id', $contact->id)->get();

        return [
            'contact' => $contact->only(['ulid', 'first_name', 'last_name', 'name', 'email', 'phone', 'job_title', 'city', 'state', 'source', 'status', 'lifecycle', 'created_at', 'updated_at']),
            'custom_fields' => $this->customFields->values($contact),
            'tags' => $contact->tags()->pluck('name')->all(),
            'leads' => $leads->map(fn (Lead $l) => $l->only(['ulid', 'name', 'email', 'phone', 'company_name', 'source', 'campaign', 'utm_source', 'utm_medium', 'utm_campaign', 'created_at']))->all(),
            'activities' => Activity::query()->where('contact_id', $contact->id)->orderBy('occurred_at')->get(['type', 'title', 'body', 'occurred_at'])->toArray(),
            'tasks' => Task::query()->where('contact_id', $contact->id)->get(['title', 'notes', 'due_at', 'done_at'])->toArray(),
            'tickets' => Ticket::query()->where('contact_id', $contact->id)->get(['number', 'subject', 'description', 'status', 'created_at'])->toArray(),
            'documents' => Document::query()->with('file')->where('documentable_type', 'contact')->where('documentable_id', $contact->id)->get()
                ->map(fn (Document $d) => ['name' => $d->file->name, 'size' => $d->file->size, 'uploaded_at' => $d->created_at])->all(),
            'exported_at' => now()->toIso8601String(),
        ];
    }

    public function erase(Contact $contact): void
    {
        if ($contact->anonymised_at !== null) {
            return;
        }
        DB::transaction(function () use ($contact): void {
            $label = 'Erased contact '.substr($contact->ulid, -6);
            $contact->forceFill([
                'first_name' => 'Erased',
                'last_name' => 'contact',
                'name' => $label,
                'email' => null,
                'phone' => null,
                'job_title' => null,
                'city' => null,
                'state' => null,
                'ai_summary' => null,
                'anonymised_at' => now(),
            ])->saveQuietly();
            $contact->tags()->detach();
            DB::table('custom_field_values')->where('record_type', 'contact')->where('record_id', $contact->id)->delete();
            DB::table('followers')->where('followable_type', 'contact')->where('followable_id', $contact->id)->delete();

            // Free text written about them goes too; the fact something happened stays.
            Activity::query()->where('contact_id', $contact->id)->update(['body' => null, 'meta' => null]);
            Ticket::query()->where('contact_id', $contact->id)->update(['description' => null]);
            Task::query()->where('contact_id', $contact->id)->update(['notes' => null]);
            Lead::query()->where('converted_contact_id', $contact->id)->each(function (Lead $lead) use ($label): void {
                $lead->forceFill(['first_name' => 'Erased', 'last_name' => 'lead', 'name' => $label, 'email' => null, 'phone' => null, 'job_title' => null, 'city' => null, 'state' => null])->saveQuietly();
            });

            // Field history held the old values: drop the personal ones.
            HistoryEntry::query()->where('log_name', 'records')->where('subject_type', 'contact')->where('subject_id', $contact->id)->update(['properties' => json_encode(['erased' => true])]);

            // Their documents are deleted with the files (the file service removes the objects).
            Document::query()->where('documentable_type', 'contact')->where('documentable_id', $contact->id)->each(function (Document $d): void {
                $d->file->forceFill(['status' => 'rejected', 'reject_reason' => 'Erased on request'])->save();
                $d->delete();
            });
        });
        Audit::record('contacts.erased', $contact);
    }
}
