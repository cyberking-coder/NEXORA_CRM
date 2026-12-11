<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Requests;

use App\Modules\Crm\Models\Deal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) or change (PATCH, with lock_version) a deal. Stage changes go through /move. */
final class DealRequest extends FormRequest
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
            'value' => [$creating ? 'required' : 'sometimes', 'numeric', 'min:0', 'max:9999999999999'],
            'pipeline_id' => [$creating ? 'nullable' : 'prohibited', 'string', 'size:26'],
            'stage_id' => [$creating ? 'nullable' : 'prohibited', 'string', 'size:26'],
            'contact_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'company_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'owner_id' => ['sometimes', 'nullable', 'string', 'size:26'],
            'priority' => ['sometimes', Rule::in(Deal::PRIORITIES)],
            'close_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'forecast_category' => ['sometimes', Rule::in(['pipeline', 'best_case', 'commit'])],
            'custom_fields' => ['sometimes', 'array'],
        ];
    }
}
