<?php

declare(strict_types=1);

namespace App\Modules\Crm\Actions;

use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\CrmSettings;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Support\Visibility;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\Viewer;
use App\Support\Http\ProblemException;

/**
 * Duplicate detection across leads and contacts (D-022): an exact email or E.164 phone match
 * blocks and offers merge or link; the same name at the same company only warns. Records the
 * viewer can't see are reported without their details, only who owns them.
 */
final class FindDuplicates
{
    public function __construct(private readonly Viewer $viewer, private readonly Members $members) {}

    /**
     * @param  array{type: 'lead'|'contact', id: int}|null  $except
     * @return array{exact: list<array<string, mixed>>, similar: list<array<string, mixed>>}
     */
    public function find(?string $email, ?string $phone, ?string $name = null, ?string $company = null, ?array $except = null): array
    {
        $email = $email !== null ? mb_strtolower(trim($email)) : null;
        $exact = [];
        $similar = [];

        foreach ([Lead::class => 'lead', Contact::class => 'contact'] as $class => $type) {
            if ($email || $phone) {
                $query = $class::query()->whereNull('merged_into_id')
                    ->where(function ($q) use ($email, $phone): void {
                        if ($email) {
                            $q->orWhere('email', $email);
                        }
                        if ($phone) {
                            $q->orWhere('phone', $phone);
                        }
                    });
                if ($type === 'lead') {
                    $query->where('status', '!=', 'Converted');
                }
                if ($except !== null && $except['type'] === $type) {
                    $query->whereKeyNot($except['id']);
                }
                foreach ($query->limit(10)->get() as $record) {
                    $exact[] = $this->describe($type, $record, $record->email === $email && $email ? 'email' : 'phone');
                }
            }

            if ($name !== null && trim($name) !== '') {
                $query = $class::query()->whereNull('merged_into_id')->where('name', trim($name));
                if ($type === 'lead') {
                    $query->where('status', '!=', 'Converted');
                    if ($company) {
                        $query->where('company_name', trim($company));
                    }
                } elseif ($company) {
                    $query->whereHas('company', fn ($q) => $q->where('name', trim($company)));
                }
                if ($except !== null && $except['type'] === $type) {
                    $query->whereKeyNot($except['id']);
                }
                foreach ($query->limit(5)->get() as $record) {
                    $key = $type.$record->id;
                    if (! in_array($key, array_map(fn ($e) => $e['key'], $exact), true)) {
                        $similar[] = $this->describe($type, $record, 'name');
                    }
                }
            }
        }

        $strip = static fn (array $rows) => array_values(array_map(static function (array $r) {
            unset($r['key']);

            return $r;
        }, $rows));

        return ['exact' => $strip($exact), 'similar' => $strip($similar)];
    }

    /** @return array<string, mixed> */
    /**
     * Exact matches block the save (D-022) unless the business chose "warn" in CRM settings and
     * the person confirmed. The problem lists the matches so the form can offer open / merge.
     *
     * @param  array{exact: list<array<string, mixed>>, similar: list<array<string, mixed>>}  $found
     */
    public function refuseExact(array $found, bool $confirmed): void
    {
        if ($found['exact'] === [] || (CrmSettings::current()->get('duplicates.on_exact') === 'warn' && $confirmed)) {
            return;
        }
        throw new ProblemException(409, 'record.duplicate', 'Someone with this email or phone is already in your CRM.', 'Open the existing record, or merge them.', null, [], ['duplicates' => $found['exact']]);
    }

    /** @return array<string, mixed> */
    private function describe(string $type, Lead|Contact $record, string $match): array
    {
        $visible = Visibility::allows($this->viewer, [$record->owner_id]);
        $owner = $this->members->describe([$record->owner_id])[$record->owner_id] ?? null;

        return [
            'key' => $type.$record->id, // internal, removed before the result leaves
            'type' => $type,
            'match' => $match,
            'visible' => $visible,
            'id' => $visible ? $record->ulid : null,
            'name' => $visible ? $record->name : null,
            'email' => $visible ? $record->email : null,
            'phone' => $visible ? $record->phone : null,
            'owner' => $owner === null ? null : ['id' => $owner['id'], 'name' => $owner['name']],
        ];
    }
}
