<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Requests;

use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Lead;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) or change (PATCH, with lock_version) a contact. */
final class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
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
            'company_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'city' => ['sometimes', 'nullable', 'string', 'max:80'],
            'state' => ['sometimes', 'nullable', 'string', 'max:80'],
            'source' => [$req, Rule::in(Lead::SOURCES)],
            'status' => ['sometimes', Rule::in(Contact::STATUSES)],
            'lifecycle' => ['sometimes', Rule::in(Contact::LIFECYCLES)],
            'owner_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'tags' => ['sometimes', 'array', 'max:20'],
            'tags.*' => ['string', 'max:40'],
            'custom_fields' => ['sometimes', 'array'],
        ];
    }
}
