<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Create (POST) or change (PATCH, with lock_version) a company. */
final class CompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'lock_version' => [$creating ? 'prohibited' : 'required', 'integer'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:160'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:191'],
            // GSTIN: 2-digit state code, PAN, entity number, Z, checksum (validated in Phase 4 with the checksum).
            'gstin' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'industry' => ['sometimes', 'nullable', 'string', 'max:80'],
            'size' => ['sometimes', 'nullable', 'string', 'max:20'],
            'website' => ['sometimes', 'nullable', 'url:http,https', 'max:191'],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:191'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'city' => ['sometimes', 'nullable', 'string', 'max:80'],
            'state' => ['sometimes', 'nullable', 'string', 'max:80'],
            'billing_address' => ['sometimes', 'nullable', 'array:line1,line2,city,state,pincode'],
            'billing_address.pincode' => ['nullable', 'regex:/^[1-9][0-9]{5}$/'],
            'billing_address.*' => ['nullable', 'string', 'max:160'],
            'owner_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:40'],
            'custom_fields' => ['sometimes', 'array'],
        ];
    }
}
