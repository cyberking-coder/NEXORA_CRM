<?php

declare(strict_types=1);

namespace App\Modules\Crm\Actions;

use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\File;
use App\Modules\Crm\Models\Import;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Support\CustomFields;
use App\Modules\Crm\Support\Files;
use App\Modules\Crm\Support\Notifier;
use App\Modules\Crm\Support\Phone;
use App\Modules\Crm\Support\Spreadsheet;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Tenancy\Support\PlanLimits;
use App\Modules\Tenancy\Support\Tenancy;
use App\Support\Audit\Audit;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * CSV / XLSX import (D-016, D-028, D-044): map columns, preview counts, import in chunks of
 * 500 with a report of every refused row, and Undo for 24 hours (removes what it created).
 */
final class ImportRecords
{
    public const UNDO_HOURS = 24;

    /** Importable fields per entity: key → [label, required]. */
    public const FIELDS = [
        'lead' => [
            'first_name' => ['First name', true], 'last_name' => ['Last name', false], 'name' => ['Full name', false],
            'email' => ['Email', false], 'phone' => ['Phone', false], 'company_name' => ['Company', false],
            'job_title' => ['Job title', false], 'city' => ['City', false], 'state' => ['State', false],
            'source' => ['Source', false], 'campaign' => ['Campaign', false], 'tags' => ['Tags', false], 'owner_email' => ['Owner email', false],
        ],
        'contact' => [
            'first_name' => ['First name', true], 'last_name' => ['Last name', false], 'name' => ['Full name', false],
            'email' => ['Email', false], 'phone' => ['Phone', false], 'company' => ['Company', false],
            'job_title' => ['Job title', false], 'city' => ['City', false], 'state' => ['State', false],
            'source' => ['Source', false], 'status' => ['Status', false], 'tags' => ['Tags', false], 'owner_email' => ['Owner email', false],
        ],
        'company' => [
            'name' => ['Name', true], 'legal_name' => ['Legal name', false], 'gstin' => ['GSTIN', false],
            'industry' => ['Industry', false], 'size' => ['Size', false], 'website' => ['Website', false],
            'email' => ['Email', false], 'phone' => ['Phone', false], 'city' => ['City', false], 'state' => ['State', false],
            'tags' => ['Tags', false], 'owner_email' => ['Owner email', false],
        ],
    ];

    /** @var array<string, int>|null email → user id */
    private ?array $owners = null;

    /** New leads or contacts the plan still allows during this run; null = no limit. */
    private ?int $room = null;

    public function __construct(
        private readonly Members $members,
        private readonly CustomFields $customFields,
        private readonly Files $files,
        private readonly Tenancy $tenancy,
        private readonly PlanLimits $limits,
    ) {}

    /** @return array<string, array{label: string, required: bool}> */
    public function fields(string $entity): array
    {
        $out = [];
        foreach (self::FIELDS[$entity] as $key => [$label, $required]) {
            $out[$key] = ['label' => $label, 'required' => $required];
        }
        foreach ($this->customFields->definitions($entity) as $def) {
            $out['custom.'.$def->key] = ['label' => $def->label, 'required' => false];
        }

        return $out;
    }

    /** Read headers and a sample, count rows (max 50,000). */
    public function inspect(Import $import): Import
    {
        $headers = null;
        $sample = [];
        $count = 0;
        foreach (Spreadsheet::rows($import->file) as $i => $row) {
            if ($i === 0) {
                $headers = $row;

                continue;
            }
            if ($this->blank($row)) {
                continue;
            }
            if (++$count > Import::MAX_ROWS) {
                throw new ProblemException(422, 'imports.too_many_rows', 'This file has more than 50,000 rows.', 'Split it into smaller files and import them one by one.');
            }
            if (count($sample) < 5) {
                $sample[] = $row;
            }
        }
        if ($headers === null || array_filter($headers) === []) {
            throw new ProblemException(422, 'imports.no_header', 'The first row must hold the column names.');
        }
        $import->forceFill([
            'headers' => ['columns' => $headers, 'sample' => $sample],
            'mapping' => $this->suggest($import->entity, $headers),
            'total_rows' => $count,
        ])->save();

        return $import;
    }

    /**
     * Header → field, by normalised name and common synonyms.
     *
     * @param  list<string>  $headers
     * @return array<string, string|null>
     */
    public function suggest(string $entity, array $headers): array
    {
        $synonyms = [
            'first_name' => ['first', 'firstname', 'given name'], 'last_name' => ['last', 'lastname', 'surname', 'family name'],
            'name' => ['full name', 'contact name', 'lead name', 'customer name', 'company name'], 'email' => ['email address', 'e-mail', 'mail'],
            'phone' => ['mobile', 'phone number', 'mobile number', 'contact number', 'whatsapp'], 'company_name' => ['company', 'organisation', 'organization', 'business'],
            'company' => ['company name', 'organisation', 'organization', 'account'], 'job_title' => ['title', 'designation', 'role'],
            'source' => ['lead source'], 'owner_email' => ['owner', 'assigned to'], 'gstin' => ['gst', 'gst number', 'gstin number'],
        ];
        $fields = $this->fields($entity);
        $mapping = [];
        $taken = [];
        // Headers and candidates are compared in the same form: "E-mail" and "e-mail" both become "e mail".
        $normalise = static fn (string $v): string => Str::of($v)->lower()->replaceMatches('/[^a-z0-9 ]+/', ' ')->squish()->toString();
        foreach ($headers as $header) {
            $norm = $normalise($header);
            $match = null;
            foreach ($fields as $key => $field) {
                $candidates = array_map($normalise, array_merge([str_replace('_', ' ', $key), $field['label']], $synonyms[$key] ?? []));
                if (in_array($norm, $candidates, true) && ! in_array($key, $taken, true)) {
                    $match = $key;
                    break;
                }
            }
            if ($entity === 'company' && $norm === 'company name') {
                $match = in_array('name', $taken, true) ? null : 'name';
            }
            if ($match !== null) {
                $taken[] = $match;
            }
            $mapping[$header] = $match;
        }

        return $mapping;
    }

    /**
     * Check a mapping and count what would happen, without writing anything.
     *
     * @param  array<string, string|null>  $mapping
     * @return array{valid: int, invalid: int, duplicates_in_file: int, existing: int, errors: list<array{row: int, error: string}>, rows: list<array{row: int, values: array<string, mixed>, error: string|null}>}
     */
    public function preview(Import $import, array $mapping, string $policy): array
    {
        $this->checkMapping($import, $mapping);
        // rows: the first 20, as they will be imported (spec §7: preview the first 20 rows).
        $stats = ['valid' => 0, 'invalid' => 0, 'duplicates_in_file' => 0, 'existing' => 0, 'errors' => [], 'rows' => []];
        $seen = [];
        $batch = [];
        foreach ($this->mapped($import, $mapping) as $rowNumber => $row) {
            [$attributes, $error] = $this->normalise($import->entity, $row);
            if (count($stats['rows']) < 20) {
                $stats['rows'][] = ['row' => $rowNumber, 'values' => $error === null ? $attributes : $row, 'error' => $error];
            }
            if ($error !== null) {
                $stats['invalid']++;
                if (count($stats['errors']) < 20) {
                    $stats['errors'][] = ['row' => $rowNumber, 'error' => $error];
                }

                continue;
            }
            $key = $this->dedupeKey($import->entity, $attributes);
            if ($key !== null && isset($seen[$key])) {
                $stats['duplicates_in_file']++;

                continue;
            }
            if ($key !== null) {
                $seen[$key] = true;
            }
            $stats['valid']++;
            $batch[] = $attributes;
            if (count($batch) === Import::CHUNK) {
                $stats['existing'] += count(array_filter($this->existing($import->entity, $batch)));
                $batch = [];
            }
        }
        if ($batch !== []) {
            $stats['existing'] += count(array_filter($this->existing($import->entity, $batch)));
        }

        return $stats;
    }

    /** The queued run: chunks of 500, each in its own transaction. */
    public function run(Import $import): void
    {
        $import->forceFill(['status' => 'running', 'started_at' => now(), 'processed_rows' => 0, 'created_count' => 0, 'updated_count' => 0, 'skipped_count' => 0, 'failed_count' => 0])->save();
        $failures = [];
        $seen = [];
        $chunk = [];
        $this->room = $this->roomOnPlan($import->entity);
        try {
            foreach ($this->mapped($import, (array) $import->mapping) as $rowNumber => $row) {
                [$attributes, $error] = $this->normalise($import->entity, $row);
                if ($error !== null) {
                    $failures[] = [$rowNumber, $error, ...array_values($row)];
                    $import->failed_count++;

                    continue;
                }
                $key = $this->dedupeKey($import->entity, $attributes);
                if ($key !== null && isset($seen[$key])) {
                    $import->skipped_count++;
                    $failures[] = [$rowNumber, 'Same email, phone or GSTIN as an earlier row in this file', ...array_values($row)];

                    continue;
                }
                if ($key !== null) {
                    $seen[$key] = true;
                }
                $chunk[] = [$rowNumber, $attributes, array_values($row)];
                if (count($chunk) === Import::CHUNK) {
                    array_push($failures, ...$this->write($import, $chunk));
                    $chunk = [];
                }
            }
            if ($chunk !== []) {
                array_push($failures, ...$this->write($import, $chunk));
            }
            $import->forceFill(['status' => 'completed', 'finished_at' => now(), 'report_file_id' => $failures === [] ? null : $this->report($import, $failures)->id])->save();
        } catch (\Throwable $e) {
            $import->forceFill(['status' => 'failed', 'error' => 'The import stopped: '.Str::limit($e->getMessage(), 150), 'finished_at' => now()])->save();
            throw $e;
        } finally {
            Notifier::notifyAlways($import->created_by, 'import', $import->status === 'completed'
                ? "Import finished: {$import->created_count} added, {$import->updated_count} updated, ".($import->failed_count + $import->skipped_count).' not imported'
                : 'Your import stopped before it finished', '/settings?section=imports&import='.$import->ulid);
        }
        Audit::record('imports.completed', $import, ['created' => $import->created_count, 'updated' => $import->updated_count, 'failed' => $import->failed_count]);
    }

    /** Remove what the import created (soft delete, restorable for 30 days). */
    public function undo(Import $import): int
    {
        if ($import->status !== 'completed' || $import->finished_at === null || $import->finished_at->lt(now()->subHours(self::UNDO_HOURS))) {
            throw new ProblemException(409, 'imports.undo_expired', 'This import can’t be undone any more.', 'Undo is available for 24 hours after an import finishes.');
        }
        $class = $this->modelClass($import->entity);
        $count = 0;
        DB::transaction(function () use ($class, $import, &$count): void {
            $class::query()->where('import_id', $import->id)->chunkById(500, function ($records) use (&$count): void {
                foreach ($records as $record) {
                    $record->delete();
                    $count++;
                }
            });
            $import->forceFill(['status' => 'undone', 'undone_at' => now()])->save();
        });
        Audit::record('imports.undone', $import, ['removed' => $count]);

        return $count;
    }

    /** @param array<string, string|null> $mapping */
    private function checkMapping(Import $import, array $mapping): void
    {
        $columns = $import->headers['columns'] ?? [];
        $fields = $this->fields($import->entity);
        $errors = [];
        $used = [];
        foreach ($mapping as $header => $field) {
            if (! in_array($header, $columns, true)) {
                $errors["mapping.{$header}"] = ['This column isn’t in the file.'];
            } elseif ($field !== null && ! isset($fields[$field])) {
                $errors["mapping.{$header}"] = ['Choose a field from the list.'];
            } elseif ($field !== null && in_array($field, $used, true)) {
                $errors["mapping.{$header}"] = ['Two columns are mapped to the same field.'];
            }
            if ($field !== null) {
                $used[] = $field;
            }
        }
        foreach ($fields as $key => $field) {
            $satisfied = in_array($key, $used, true) || ($key === 'first_name' && in_array('name', $used, true));
            if ($field['required'] && ! $satisfied) {
                $errors['mapping'] = ["Map a column to {$field['label']}."];
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Rows as field → value (row numbers as people see them in a spreadsheet: header is 1).
     *
     * @param  array<string, string|null>  $mapping
     * @return \Generator<int, array<string, string>>
     */
    private function mapped(Import $import, array $mapping): \Generator
    {
        $columns = null;
        foreach (Spreadsheet::rows($import->file) as $i => $row) {
            if ($i === 0) {
                $columns = $row;

                continue;
            }
            if ($this->blank($row)) {
                continue;
            }
            $out = [];
            foreach ((array) $columns as $index => $header) {
                $field = $mapping[$header] ?? null;
                if ($field !== null) {
                    $out[$field] = $row[$index] ?? '';
                }
            }
            yield $i + 1 => $out;
        }
    }

    /**
     * Clean one row into model attributes, or explain why it can't be imported.
     *
     * @param  array<string, string>  $row
     * @return array{0: array<string, mixed>, 1: string|null}
     */
    private function normalise(string $entity, array $row): array
    {
        $a = [];
        $custom = [];
        foreach ($row as $field => $value) {
            $value = trim($value);
            if (str_starts_with($field, 'custom.')) {
                if ($value !== '') {
                    $custom[substr($field, 7)] = $value;
                }

                continue;
            }
            $a[$field] = $value === '' ? null : $value;
        }
        if ($entity !== 'company' && empty($a['first_name']) && ! empty($a['name'])) {
            $parts = preg_split('/\s+/', (string) $a['name'], 2) ?: [];
            $a['first_name'] = $parts[0] ?? null;
            $a['last_name'] ??= $parts[1] ?? null;
        }
        if ($entity !== 'company') {
            unset($a['name']);
        }
        $required = $entity === 'company' ? 'name' : 'first_name';
        if (empty($a[$required])) {
            return [[], $entity === 'company' ? 'Name is missing' : 'First name is missing'];
        }
        foreach (['first_name' => 80, 'last_name' => 80, 'name' => 160, 'company_name' => 160, 'company' => 160, 'job_title' => 120, 'city' => 80, 'state' => 80, 'campaign' => 160] as $field => $max) {
            if (isset($a[$field]) && mb_strlen((string) $a[$field]) > $max) {
                return [[], "{$field} is longer than {$max} characters"];
            }
        }
        if (isset($a['email'])) {
            $a['email'] = mb_strtolower((string) $a['email']);
            if (filter_var($a['email'], FILTER_VALIDATE_EMAIL) === false) {
                return [[], "“{$a['email']}” is not a valid email"];
            }
        }
        if (isset($a['phone'])) {
            $phone = Phone::normalise((string) $a['phone']);
            if ($phone === null) {
                return [[], "“{$a['phone']}” is not a valid phone number"];
            }
            $a['phone'] = $phone;
        }
        if ($entity !== 'company') {
            $source = $a['source'] ?? 'Import';
            $match = collect(Lead::SOURCES)->first(fn (string $s) => strcasecmp($s, (string) $source) === 0);
            if ($match === null) {
                return [[], "Source “{$source}” isn’t one of: ".implode(', ', Lead::SOURCES)];
            }
            $a['source'] = $match;
        }
        if ($entity === 'contact' && isset($a['status'])) {
            $match = collect(Contact::STATUSES)->first(fn (string $s) => strcasecmp($s, (string) $a['status']) === 0);
            if ($match === null) {
                return [[], "Status “{$a['status']}” isn’t one of: ".implode(', ', Contact::STATUSES)];
            }
            $a['status'] = $match;
        }
        if ($entity === 'company' && isset($a['gstin'])) {
            $a['gstin'] = strtoupper((string) $a['gstin']);
            if (preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $a['gstin']) !== 1) {
                return [[], "“{$a['gstin']}” is not a valid GSTIN"];
            }
            $a['state_code'] = substr($a['gstin'], 0, 2);
        }
        if (isset($a['owner_email'])) {
            $owner = $this->ownerByEmail((string) $a['owner_email']);
            if ($owner === null) {
                return [[], "Owner “{$a['owner_email']}” isn’t an active member"];
            }
            $a['owner_id'] = $owner;
        }
        unset($a['owner_email']);
        if ($custom !== []) {
            try {
                $typed = [];
                foreach ($custom as $key => $value) {
                    $typed[$key] = $this->customValue($entity, $key, $value);
                }
                $a['_custom'] = $this->customFields->validate($entity, $typed, false);
            } catch (ValidationException $e) {
                return [[], $e->getMessage()];
            }
        }
        $tagText = $a['tags'] ?? null;
        $a['_tags'] = is_string($tagText) ? array_values(array_filter(array_map('trim', preg_split('/[,;|]/', $tagText) ?: []))) : [];
        unset($a['tags']);

        return [$a, null];
    }

    /** Spreadsheet text → the type the custom field expects. */
    private function customValue(string $entity, string $key, string $value): mixed
    {
        $def = $this->customFields->definitions($entity)->firstWhere('key', $key);

        return match ($def?->type) {
            'boolean' => in_array(mb_strtolower($value), ['yes', 'y', 'true', '1'], true) ? true : (in_array(mb_strtolower($value), ['no', 'n', 'false', '0'], true) ? false : $value),
            'multiselect' => array_values(array_filter(array_map('trim', preg_split('/[,;|]/', $value) ?: []))),
            'date' => ($t = strtotime($value)) !== false && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1 ? date('Y-m-d', $t) : $value,
            default => $value,
        };
    }

    /** @param array<string, mixed> $a */
    private function dedupeKey(string $entity, array $a): ?string
    {
        if ($entity === 'company') {
            return isset($a['gstin']) ? 'g:'.$a['gstin'] : null;
        }

        return isset($a['email']) ? 'e:'.$a['email'] : (isset($a['phone']) ? 'p:'.$a['phone'] : null);
    }

    /**
     * For each row, the id of an existing record with the same email / phone / GSTIN, or null.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<int|null>
     */
    private function existing(string $entity, array $rows): array
    {
        $class = $this->modelClass($entity);
        if ($entity === 'company') {
            $byGstin = $class::query()->whereIn('gstin', array_filter(array_column($rows, 'gstin')))->pluck('id', 'gstin');

            return array_map(fn ($r) => isset($r['gstin']) ? ($byGstin[$r['gstin']] ?? null) : null, $rows);
        }
        $query = $class::query()->whereNull('merged_into_id');
        if ($entity === 'lead') {
            $query->where('status', '!=', 'Converted');
        }
        $emails = array_values(array_filter(array_column($rows, 'email')));
        $phones = array_values(array_filter(array_column($rows, 'phone')));
        $found = $query->where(fn ($q) => $q->whereIn('email', $emails ?: [''])->orWhereIn('phone', $phones ?: ['']))->get(['id', 'email', 'phone']);
        $byEmail = $found->whereNotNull('email')->pluck('id', 'email');
        $byPhone = $found->whereNotNull('phone')->pluck('id', 'phone');

        return array_map(fn ($r) => (isset($r['email']) ? ($byEmail[$r['email']] ?? null) : null) ?? (isset($r['phone']) ? ($byPhone[$r['phone']] ?? null) : null), $rows);
    }

    /** @param list<array<string, mixed>> $chunk */
    /**
     * Writes one chunk and returns the report rows of what the plan limit refused.
     *
     * @param  list<array{0: int, 1: array<string, mixed>, 2: list<mixed>}>  $chunk  row number, attributes, raw cells
     * @return list<list<mixed>>
     */
    private function write(Import $import, array $chunk): array
    {
        $existing = $this->existing($import->entity, array_column($chunk, 1));
        $class = $this->modelClass($import->entity);
        $refused = [];
        DB::transaction(function () use ($import, $chunk, $existing, $class, &$refused): void {
            foreach ($chunk as $i => [$rowNumber, $attributes, $raw]) {
                $tags = $attributes['_tags'];
                $custom = $attributes['_custom'] ?? [];
                unset($attributes['_tags'], $attributes['_custom']);
                if ($import->entity === 'contact' && array_key_exists('company', $attributes)) {
                    $name = $attributes['company'];
                    unset($attributes['company']);
                    if ($name !== null) {
                        $attributes['company_id'] = Company::query()->where('name', $name)->value('id')
                            ?? Company::query()->create(['name' => $name, 'owner_id' => $attributes['owner_id'] ?? $import->created_by, 'import_id' => $import->id])->id;
                    }
                }
                $id = $existing[$i];
                if ($id !== null) {
                    if ($import->duplicate_policy === 'skip') {
                        $import->skipped_count++;

                        continue;
                    }
                    if ($import->duplicate_policy === 'update') {
                        /** @var Model $record */
                        $record = $class::query()->findOrFail($id);
                        // Fill blanks and overwrite with what the file has; never clear a value.
                        $record->fill(array_filter($attributes, static fn ($v) => $v !== null))->save();
                        $this->extras($record, $tags, $custom);
                        $import->updated_count++;

                        continue;
                    }
                }
                if ($this->room !== null && $this->room <= 0) {
                    $import->failed_count++;
                    $refused[] = [$rowNumber, 'Over your plan’s contact limit', ...$raw];

                    continue;
                }
                if ($this->room !== null) {
                    $this->room--;
                }
                $defaults = match ($import->entity) {
                    'lead' => ['status' => 'New', 'lifecycle' => 'Lead', 'owner_id' => $import->created_by],
                    'contact' => ['status' => 'New', 'owner_id' => $import->created_by],
                    default => ['owner_id' => $import->created_by],
                };
                /** @var Model $record */
                $record = $class::query()->create(array_merge($defaults, array_filter($attributes, static fn ($v) => $v !== null), ['import_id' => $import->id]));
                $this->extras($record, $tags, $custom);
                $import->created_count++;
            }
            $import->processed_rows += count($chunk);
            $import->save();
        });

        return $refused;
    }

    /** Leads and contacts count against the plan's contact limit (companies do not). */
    private function roomOnPlan(string $entity): ?int
    {
        if (! in_array($entity, ['lead', 'contact'], true)) {
            return null;
        }
        $tenant = $this->tenancy->require();
        $max = $tenant->plan->limit('contacts');

        return $max === null ? null : max(0, $max - $this->limits->used($tenant, 'contacts'));
    }

    /**
     * @param  list<string>  $tags
     * @param  array<int, array<string, mixed>>  $custom
     */
    private function extras(Model $record, array $tags, array $custom): void
    {
        if ($tags !== [] && method_exists($record, 'addTagName')) {
            foreach ($tags as $tag) {
                $record->addTagName(mb_substr($tag, 0, 40));
            }
        }
        if ($custom !== []) {
            $this->customFields->save($record, $custom);
        }
    }

    /** @param list<list<string|int>> $failures */
    private function report(Import $import, array $failures): File
    {
        $path = Spreadsheet::write('csv', array_merge(['Row', 'Problem'], array_map('strval', array_keys(array_filter((array) $import->mapping)))), function (\Closure $add) use ($failures): void {
            foreach ($failures as $row) {
                $add($row);
            }
        });
        $file = File::query()->create([
            'purpose' => 'import_report',
            'disk' => (string) config('files.disk'),
            'path' => '',
            'name' => "import-{$import->ulid}-problems.csv",
            'declared_mime' => 'text/csv',
            'detected_mime' => 'text/csv',
            'size' => (int) filesize($path),
            'status' => 'ready',
            'scan_status' => 'clean',
            'uploaded_by' => $import->created_by,
            'expires_at' => now()->addDays(30),
        ]);
        $tenant = app(Tenancy::class)->require();
        $file->forceFill(['path' => "tenants/{$tenant->ulid}/import_report/{$file->ulid}.csv"])->save();
        $this->files->disk()->putFileAs(dirname($file->path), new \Illuminate\Http\File($path), basename($file->path));
        @unlink($path);

        return $file;
    }

    private function ownerByEmail(string $email): ?int
    {
        if ($this->owners === null) {
            $this->owners = [];
            foreach ($this->members->active() as $m) {
                $this->owners[mb_strtolower($m['email'])] = $m['internal_id'];
            }
        }

        return $this->owners[mb_strtolower(trim($email))] ?? null;
    }

    /** @param list<string> $row */
    private function blank(array $row): bool
    {
        return implode('', $row) === '';
    }

    /** @return class-string<Lead|Contact|Company> */
    private function modelClass(string $entity): string
    {
        return ['lead' => Lead::class, 'contact' => Contact::class, 'company' => Company::class][$entity];
    }
}
