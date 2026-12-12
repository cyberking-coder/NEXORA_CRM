<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use App\Modules\Crm\Models\CustomFieldDefinition;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Typed custom field values (spec §5): one row per field per record, with typed columns so
 * number and date fields can be filtered with an index. Unknown keys are refused.
 */
final class CustomFields
{
    /** @var array<string, Collection<int, CustomFieldDefinition>> */
    private array $definitions = [];

    /** @return Collection<int, CustomFieldDefinition> */
    public function definitions(string $entity): Collection
    {
        return $this->definitions[$entity] ??= CustomFieldDefinition::query()->where('entity', $entity)->orderBy('position')->get();
    }

    /**
     * Validate a {key: value} map for an entity; returns definition id → [typed column → value].
     *
     * @param  array<string, mixed>  $input
     * @return array<int, array<string, mixed>>
     */
    public function validate(string $entity, array $input, bool $creating): array
    {
        $defs = $this->definitions($entity)->keyBy('key');
        $errors = [];
        $out = [];
        foreach ($input as $key => $value) {
            $def = $defs->get((string) $key);
            if ($def === null) {
                $errors["custom_fields.{$key}"] = ['This field doesn’t exist.'];

                continue;
            }
            if ($value === null || $value === '' || $value === []) {
                if ($def->required) {
                    $errors["custom_fields.{$key}"] = ["{$def->label} is required."];
                }
                $out[$def->id] = ['value_text' => null, 'value_number' => null, 'value_date' => null, 'value_json' => null];

                continue;
            }
            $error = null;
            $typed = ['value_text' => null, 'value_number' => null, 'value_date' => null, 'value_json' => null];
            switch ($def->type) {
                case 'number':
                    is_numeric($value) ? $typed['value_number'] = (string) $value : $error = 'Enter a number.';
                    break;
                case 'date':
                    is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false ? $typed['value_date'] = $value : $error = 'Enter a date as YYYY-MM-DD.';
                    break;
                case 'boolean':
                    is_bool($value) ? $typed['value_number'] = $value ? '1' : '0' : $error = 'Choose yes or no.';
                    break;
                case 'select':
                    in_array($value, $def->options ?? [], true) ? $typed['value_text'] = $value : $error = 'Choose one of the options.';
                    break;
                case 'multiselect':
                    is_array($value) && array_diff($value, $def->options ?? []) === [] ? $typed['value_json'] = array_values($value) : $error = 'Choose from the options.';
                    break;
                default:
                    is_scalar($value) && mb_strlen((string) $value) <= 1000 ? $typed['value_text'] = (string) $value : $error = 'Enter up to 1,000 characters.';
            }
            if ($error !== null) {
                $errors["custom_fields.{$key}"] = [$error];
            }
            $out[$def->id] = $typed;
        }
        if ($creating) {
            foreach ($defs as $def) {
                if ($def->required && ! array_key_exists($def->key, $input)) {
                    $errors["custom_fields.{$def->key}"] = ["{$def->label} is required."];
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /** @param array<int, array<string, mixed>> $values */
    public function save(Model $record, array $values): void
    {
        $tenantId = app(Tenancy::class)->id();
        foreach ($values as $definitionId => $typed) {
            DB::table('custom_field_values')->updateOrInsert(
                ['definition_id' => $definitionId, 'record_type' => $record->getMorphClass(), 'record_id' => $record->getKey()],
                [
                    'tenant_id' => $tenantId,
                    'value_text' => $typed['value_text'],
                    'value_number' => $typed['value_number'],
                    'value_date' => $typed['value_date'],
                    'value_json' => $typed['value_json'] === null ? null : json_encode($typed['value_json']),
                ],
            );
        }
    }

    /** @return array<string, mixed> key → value */
    public function values(Model $record): array
    {
        $defs = $this->definitions($record->getMorphClass())->keyBy('id');
        if ($defs->isEmpty()) {
            return [];
        }
        $out = [];
        foreach (DB::table('custom_field_values')->where('record_type', $record->getMorphClass())->where('record_id', $record->getKey())->get() as $row) {
            $def = $defs->get($row->definition_id);
            if ($def === null) {
                continue;
            }
            $out[$def->key] = match ($def->type) {
                'number' => $row->value_number === null ? null : (float) $row->value_number,
                'boolean' => $row->value_number === null ? null : (bool) (float) $row->value_number,
                'date' => $row->value_date,
                'multiselect' => $row->value_json === null ? [] : json_decode((string) $row->value_json, true),
                default => $row->value_text,
            };
        }

        return $out;
    }
}
