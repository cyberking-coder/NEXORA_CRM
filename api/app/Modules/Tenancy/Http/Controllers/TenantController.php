<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Identity\Support\MePresenter;
use App\Modules\Tenancy\Support\PlanLimits;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Audit\Audit;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Company settings of the current business, and its plan usage. */
final class TenantController
{
    public function __construct(private readonly Tenancy $tenancy, private readonly PlanLimits $limits) {}

    public function show(): JsonResponse
    {
        return new JsonResponse(MePresenter::tenant($this->tenancy->require()));
    }

    public function update(Request $request): JsonResponse
    {
        $tenant = $this->tenancy->require();
        $data = $request->validate([
            'lock_version' => ['required', 'integer'],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            // 15-character GSTIN: 2-digit state, PAN, entity, Z, checksum.
            'gstin' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'state_code' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{2}$/'],
            'billing_address' => ['sometimes', 'nullable', 'array'],
            'billing_address.line1' => ['nullable', 'string', 'max:200'],
            'billing_address.line2' => ['nullable', 'string', 'max:200'],
            'billing_address.city' => ['nullable', 'string', 'max:100'],
            'billing_address.state' => ['nullable', 'string', 'max:100'],
            'billing_address.pincode' => ['nullable', 'string', 'regex:/^[1-9][0-9]{5}$/'],
            'timezone' => ['sometimes', 'required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'fy_start_month' => ['sometimes', 'required', 'integer', 'between:1,12'],
        ], [
            'gstin.regex' => 'Enter a valid 15-character GSTIN, for example 27AAPFU0939F1ZV.',
            'billing_address.pincode.regex' => 'Enter a 6-digit PIN code.',
        ]);

        // A GSTIN starts with the state code: it decides intra- or inter-state GST later.
        if (isset($data['gstin'])) {
            $data['state_code'] = substr((string) $data['gstin'], 0, 2);
        }

        $version = (int) $data['lock_version'];
        unset($data['lock_version']);
        $tenant->updateLocked($version, $data);
        Audit::record('tenant.updated', $tenant, ['fields' => array_keys($data)]);

        return new JsonResponse(MePresenter::tenant($tenant->refresh()->load('plan')));
    }

    public function usage(): JsonResponse
    {
        $tenant = $this->tenancy->require();

        return new JsonResponse([
            'plan' => ['code' => $tenant->plan->code, 'name' => $tenant->plan->name],
            'status' => $tenant->status,
            'trial_ends_at' => $tenant->trial_ends_at?->toIso8601String(),
            'usage' => $this->limits->usage($tenant),
        ]);
    }
}
