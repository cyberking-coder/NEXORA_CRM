<?php

declare(strict_types=1);

namespace App\Modules\Crm\Actions;

use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\Document;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Task;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Support\Timeline;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Merge a duplicate into a primary record (spec §7): every activity, task, deal, ticket,
 * document, tag and follower moves to the primary; empty fields on the primary are filled from
 * the duplicate; the duplicate is soft-deleted, points at the primary, and the merge is logged.
 */
final class MergeRecords
{
    private const FILLABLE = ['email', 'phone', 'job_title', 'city', 'state', 'company_id', 'company_name', 'campaign', 'utm_source', 'utm_medium', 'utm_campaign', 'last_name'];

    public function contacts(Contact $primary, Contact $duplicate): Contact
    {
        $this->guard($primary, $duplicate);

        return DB::transaction(function () use ($primary, $duplicate): Contact {
            foreach ([Activity::class, Task::class, Deal::class, Ticket::class] as $class) {
                $class::query()->where('contact_id', $duplicate->id)->update(['contact_id' => $primary->id]);
            }
            Lead::query()->where('converted_contact_id', $duplicate->id)->update(['converted_contact_id' => $primary->id]);

            return $this->finish($primary, $duplicate, 'contact');
        });
    }

    public function leads(Lead $primary, Lead $duplicate): Lead
    {
        $this->guard($primary, $duplicate);
        if ($primary->isConverted() || $duplicate->isConverted()) {
            throw new ProblemException(409, 'lead.already_converted', 'Converted leads can’t be merged. Merge the contacts instead.');
        }

        return DB::transaction(function () use ($primary, $duplicate): Lead {
            foreach ([Activity::class, Task::class, Deal::class] as $class) {
                $class::query()->where('lead_id', $duplicate->id)->update(['lead_id' => $primary->id]);
            }

            return $this->finish($primary, $duplicate, 'lead');
        });
    }

    private function guard(Model $primary, Model $duplicate): void
    {
        if ($primary->is($duplicate)) {
            throw new ProblemException(422, 'merge.same_record', 'Choose two different records to merge.');
        }
    }

    /**
     * @template T of Contact|Lead
     *
     * @param  T  $primary
     * @param  T  $duplicate
     * @return T
     */
    private function finish(Contact|Lead $primary, Contact|Lead $duplicate, string $type): Contact|Lead
    {
        Document::query()->where('documentable_type', $type)->where('documentable_id', $duplicate->id)->update(['documentable_id' => $primary->id]);
        DB::table('followers')->where('followable_type', $type)->where('followable_id', $duplicate->id)
            ->whereNotIn('user_id', DB::table('followers')->where('followable_type', $type)->where('followable_id', $primary->id)->pluck('user_id'))
            ->update(['followable_id' => $primary->id]);
        DB::table('followers')->where('followable_type', $type)->where('followable_id', $duplicate->id)->delete();
        DB::table('external_ids')->where('record_type', $type)->where('record_id', $duplicate->id)->update(['record_id' => $primary->id]);
        DB::table('custom_field_values')->where('record_type', $type)->where('record_id', $duplicate->id)
            ->whereNotIn('definition_id', DB::table('custom_field_values')->where('record_type', $type)->where('record_id', $primary->id)->pluck('definition_id'))
            ->update(['record_id' => $primary->id]);
        $primary->tags()->syncWithoutDetaching($duplicate->tags()->pluck('tags.id')->all());

        $filled = [];
        foreach (self::FILLABLE as $field) {
            if (in_array($field, $primary->getFillable(), true) && blank($primary->getAttribute($field)) && filled($duplicate->getAttribute($field))) {
                $filled[$field] = $duplicate->getAttribute($field);
            }
        }
        // Clear unique-ish fields on the duplicate first so they can move.
        $duplicate->forceFill(['merged_into_id' => $primary->id])->save();
        if ($filled !== []) {
            $primary->forceFill($filled)->save();
        }
        $duplicate->delete();

        Timeline::log('system', "Merged with {$duplicate->name}", [$type.'_id' => $primary->id], null, ['merged' => $duplicate->ulid, 'filled' => array_keys($filled)]);
        Audit::record("{$type}s.merged", $primary, ['merged' => $duplicate->ulid, 'filled' => array_keys($filled)]);

        return $primary->refresh();
    }
}
