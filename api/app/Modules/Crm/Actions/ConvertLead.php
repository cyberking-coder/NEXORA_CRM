<?php

declare(strict_types=1);

namespace App\Modules\Crm\Actions;

use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Document;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Task;
use App\Modules\Crm\Support\Timeline;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Lead → contact (+ company) (+ deal), in one transaction (D-022): the company and contact are
 * created or linked, the lead's timeline, open tasks and documents follow the contact, the lead
 * becomes read-only and points at what it became.
 */
final class ConvertLead
{
    public function __construct(private readonly MoveDeal $moves) {}

    /**
     * @param  array{company?: Company|null, new_company?: string|null, contact?: Contact|null, deal?: array{name: string, value: string, pipeline_id: int, stage_id: int, close_date?: string|null}|null}  $input
     * @return array{contact: Contact, company: Company|null, deal: Deal|null}
     */
    public function convert(Lead $lead, array $input): array
    {
        if ($lead->isConverted()) {
            throw new ProblemException(409, 'lead.already_converted', 'This lead was already converted.');
        }

        return DB::transaction(function () use ($lead, $input): array {
            $locked = Lead::query()->whereKey($lead->id)->lockForUpdate()->firstOrFail();
            if ($locked->isConverted()) {
                throw new ProblemException(409, 'lead.already_converted', 'This lead was already converted.');
            }

            $company = $input['company'] ?? null;
            if ($company === null && ! empty($input['new_company'])) {
                $company = Company::query()->create(['name' => trim((string) $input['new_company']), 'city' => $lead->city, 'state' => $lead->state, 'owner_id' => $lead->owner_id]);
            }

            $contact = $input['contact'] ?? null;
            if ($contact === null) {
                $contact = Contact::query()->create([
                    'first_name' => $lead->first_name,
                    'last_name' => $lead->last_name,
                    'email' => $lead->email,
                    'phone' => $lead->phone,
                    'job_title' => $lead->job_title,
                    'city' => $lead->city,
                    'state' => $lead->state,
                    'source' => $lead->source,
                    'status' => 'Qualified',
                    'lifecycle' => 'Opportunity',
                    'owner_id' => $lead->owner_id,
                    'company_id' => $company?->id,
                    'lead_id' => $lead->id,
                    'last_activity_at' => $lead->last_activity_at,
                ]);
                $contact->syncTagNames(array_values(array_map(strval(...), $lead->tags()->pluck('name')->all())));
            } elseif ($company !== null && $contact->company_id === null) {
                $contact->forceFill(['company_id' => $company->id])->save();
            }

            $deal = null;
            if (! empty($input['deal'])) {
                $deal = $this->moves->create([
                    'name' => $input['deal']['name'],
                    'value' => $input['deal']['value'],
                    'pipeline_id' => $input['deal']['pipeline_id'],
                    'stage_id' => $input['deal']['stage_id'],
                    'close_date' => $input['deal']['close_date'] ?? null,
                    'contact_id' => $contact->id,
                    'company_id' => $contact->company_id,
                    'owner_id' => $lead->owner_id,
                    'lead_id' => $lead->id,
                ]);
            }

            // The history follows the person; lead_id stays so the lead still shows it.
            Activity::query()->where('lead_id', $lead->id)->update(['contact_id' => $contact->id, 'company_id' => $contact->company_id]);
            Task::query()->where('lead_id', $lead->id)->whereNull('done_at')->update(['contact_id' => $contact->id]);
            Document::query()->where('documentable_type', 'lead')->where('documentable_id', $lead->id)->get()
                ->each(fn (Document $d) => Document::query()->create(['file_id' => $d->file_id, 'documentable_type' => 'contact', 'documentable_id' => $contact->id, 'uploaded_by' => $d->uploaded_by]));

            $locked->forceFill([
                'status' => 'Converted',
                'lifecycle' => 'Qualified lead',
                'converted_at' => now(),
                'converted_contact_id' => $contact->id,
                'converted_company_id' => $company?->id,
                'converted_deal_id' => $deal?->id,
            ])->save();

            Timeline::log('system', 'Converted from lead', ['lead_id' => $lead->id, 'contact_id' => $contact->id, 'company_id' => $contact->company_id, 'deal_id' => $deal?->id], null, ['lead' => $lead->ulid]);
            Audit::record('leads.converted', $locked, ['contact' => $contact->ulid, 'company' => $company?->ulid, 'deal' => $deal?->ulid]);

            return ['contact' => $contact, 'company' => $company, 'deal' => $deal];
        });
    }
}
