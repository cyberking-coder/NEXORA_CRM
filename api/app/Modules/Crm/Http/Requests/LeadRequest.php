<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Requests;

use App\Modules\Crm\Models\Lead;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) or change (PATCH, with lock_version) a lead. */
final class LeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware checks the permission, the controller the visibility
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $req = $creating ? 'required' : 'sometimes';

        return [
            'lock_version' => [$creating ? 'prohibited' : 'required', 'integer'],
            'first_name' => [$req, 'string', 'max:80'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:191'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'company_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'city' => ['sometimes', 'nullable', 'string', 'max:80'],
            'state' => ['sometimes', 'nullable', 'string', 'max:80'],
            'source' => [$req, Rule::in(Lead::SOURCES)],
            'campaign' => ['sometimes', 'nullable', 'string', 'max:160'],
            'utm' => ['sometimes', 'array:source,medium,campaign,term,content'],
            'utm.*' => ['nullable', 'string', 'max:160'],
            'status' => ['sometimes', Rule::in(array_values(array_diff(Lead::STATUSES, ['Converted'])))],
            'unqualified_reason' => ['required_if:status,Unqualified', 'nullable', 'string', 'max:160'],
            'owner_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:40'],
            'custom_fields' => ['sometimes', 'array'],
        ];
    }
}
