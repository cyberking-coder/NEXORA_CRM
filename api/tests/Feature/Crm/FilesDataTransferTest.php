<?php

declare(strict_types=1);

use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\File;
use App\Modules\Crm\Notifications\ExportReady;
use App\Modules\Tenancy\Support\Tenancy;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['files.disk' => 's3', 'files.scan_required' => false, 'files.clamav.host' => null]);
    Storage::fake('s3');
    Storage::disk('s3')->buildTemporaryUploadUrlsUsing(fn (string $path) => ['url' => "https://uploads.test/{$path}?signed=1", 'headers' => []]);
    Storage::disk('s3')->buildTemporaryUrlsUsing(fn (string $path) => "https://downloads.test/{$path}?signed=1");

    $this->tenant = $this->makeTenant();
    $this->owner = $this->makeMember($this->tenant, 'Owner');
    $this->rep = $this->makeMember($this->tenant, 'Sales rep');
});

/** Presign, "PUT" the bytes where the browser would, and confirm. */
function upload(object $test, string $name, string $bytes, string $purpose = 'document', string $mime = 'application/octet-stream'): array
{
    $presigned = $test->postJson('/api/v1/files', ['name' => $name, 'size' => strlen($bytes), 'mime' => $mime, 'purpose' => $purpose])->assertCreated()->json('data');
    expect($presigned['upload']['method'])->toBe('PUT')->and($presigned['file']['status'])->toBe('pending');
    $path = app(Tenancy::class)->run($test->tenant, fn () => File::query()->where('ulid', $presigned['file']['id'])->value('path'));
    expect($path)->not->toContain(pathinfo($name, PATHINFO_FILENAME));
    Storage::disk('s3')->put($path, $bytes);

    return $test->postJson("/api/v1/files/{$presigned['file']['id']}/confirm")->assertOk()->json('data');
}

function pdfBytes(): string
{
    return "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
}

it('uploads, verifies, attaches and downloads a document', function () {
    $this->signIn($this->owner);
    $contact = $this->postJson('/api/v1/contacts', ['first_name' => 'Meera', 'email' => 'meera@x.in', 'source' => 'Website'])->assertCreated()->json('data');

    $file = upload($this, 'Quote March.pdf', pdfBytes(), mime: 'application/pdf');
    expect($file['status'])->toBe('ready')->and($file['scan_status'])->toBe('not_configured')->and($file['mime'])->toBe('application/pdf');

    $docs = $this->postJson('/api/v1/documents', ['subject' => 'contact', 'id' => $contact['id'], 'file_ids' => [$file['id']]])->assertCreated()->json('data');
    expect($docs)->toHaveCount(1);
    $this->getJson("/api/v1/contacts/{$contact['id']}")->assertJsonPath('data.documents.0.name', 'Quote March.pdf');

    $download = $this->getJson("/api/v1/files/{$file['id']}/download")->assertOk()->json('data');
    expect($download['url'])->toStartWith('https://downloads.test/tenants/');

    // Someone who can't see the contact can't fetch the file.
    $this->newBrowser()->signIn($this->rep);
    assertProblem($this->getJson("/api/v1/files/{$file['id']}/download"), 404, 'resource.not_found');
});

it('refuses a file whose content doesn’t match its extension', function () {
    $this->signIn($this->owner);

    $file = upload($this, 'invoice.pdf', "MZ\x90\x00 this is an executable");

    expect($file['status'])->toBe('rejected')->and($file['reject_reason'])->toContain('doesn’t match .pdf');
    assertProblem($this->getJson("/api/v1/files/{$file['id']}/download"), 409, 'files.not_ready');
});

it('refuses files while scanning is required but no scanner is configured', function () {
    config(['files.scan_required' => true]);
    $this->signIn($this->owner);

    $file = upload($this, 'quote.pdf', pdfBytes());

    expect($file['status'])->toBe('rejected')->and($file['reject_reason'])->toContain('awaiting configuration');
});

it('checks type, size and that the upload happened', function () {
    $this->signIn($this->owner);

    assertProblem($this->postJson('/api/v1/files', ['name' => 'run.exe', 'size' => 10, 'mime' => 'application/x-msdownload', 'purpose' => 'document']), 422, 'validation.failed');
    assertProblem($this->postJson('/api/v1/files', ['name' => 'big.pdf', 'size' => 30 * 1048576, 'mime' => 'application/pdf', 'purpose' => 'document']), 422, 'validation.failed');
    assertProblem($this->postJson('/api/v1/files', ['name' => 'a.pdf', 'size' => 10, 'mime' => 'application/pdf', 'purpose' => 'import']), 422, 'validation.failed');

    $pending = $this->postJson('/api/v1/files', ['name' => 'a.pdf', 'size' => 10, 'mime' => 'application/pdf', 'purpose' => 'document'])->json('data.file');
    assertProblem($this->postJson("/api/v1/files/{$pending['id']}/confirm"), 409, 'files.not_uploaded');

    // Uploads in progress belong to their uploader.
    $this->newBrowser()->signIn($this->rep);
    assertProblem($this->postJson("/api/v1/files/{$pending['id']}/confirm"), 404, 'resource.not_found');
});

it('imports contacts: suggested mapping, preview, run, report and undo', function () {
    $this->signIn($this->owner);
    $this->postJson('/api/v1/contacts', ['first_name' => 'Existing', 'email' => 'dup@x.in', 'source' => 'Website'])->assertCreated();
    $csv = "\xEF\xBB\xBFFirst Name;E-mail;Mobile;City\n"
        ."Asha;asha@x.in;98765 43210;Pune\n"
        ."Bad;not-an-email;;Delhi\n"
        ."Existing;dup@x.in;;Mumbai\n"
        ."Asha again;asha@x.in;;Pune\n"
        ."=HYPERLINK(\"x\");h@x.in;;Goa\n";
    $file = upload($this, 'contacts.csv', $csv, 'import', 'text/csv');
    expect($file['status'])->toBe('ready');

    $import = $this->postJson('/api/v1/imports', ['entity' => 'contact', 'file_id' => $file['id']])->assertCreated()->json('data');
    expect($import['columns'])->toBe(['First Name', 'E-mail', 'Mobile', 'City'])
        ->and($import['total_rows'])->toBe(5)
        // MySQL JSON reorders object keys; the wizard takes column order from `columns`.
        ->and(collect($import['mapping'])->sortKeys()->all())->toBe(['City' => 'city', 'E-mail' => 'email', 'First Name' => 'first_name', 'Mobile' => 'phone']);

    $preview = $this->postJson("/api/v1/imports/{$import['id']}/preview", ['mapping' => $import['mapping'], 'duplicate_policy' => 'skip'])->assertOk()->json('data.preview');
    expect($preview['valid'])->toBe(3)->and($preview['invalid'])->toBe(1)->and($preview['duplicates_in_file'])->toBe(1)->and($preview['existing'])->toBe(1)
        ->and($preview['errors'][0]['row'])->toBe(3)
        ->and($preview['rows'])->toHaveCount(5)
        ->and($preview['rows'][0]['values']['phone'])->toBe('+919876543210')
        ->and($preview['rows'][1]['error'])->toContain('not a valid email');

    $done = $this->postJson("/api/v1/imports/{$import['id']}/start")->assertStatus(202);
    $result = $this->getJson("/api/v1/imports/{$import['id']}")->assertOk()->json('data');
    expect($result['status'])->toBe('completed')
        ->and($result['created'])->toBe(2)
        ->and($result['skipped'])->toBe(2)
        ->and($result['failed'])->toBe(1)
        ->and($result['has_report'])->toBeTrue()
        ->and($result['can_undo'])->toBeTrue();
    expect($this->getJson('/api/v1/imports/'.$import['id'].'/report')->assertOk()->json('data.url'))->toStartWith('https://downloads.test/');
    app(Tenancy::class)->run($this->tenant, function () {
        expect(Contact::query()->where('email', 'asha@x.in')->value('phone'))->toBe('+919876543210');
    });

    $this->postJson("/api/v1/imports/{$import['id']}/undo")->assertOk()->assertJsonPath('data.removed', 2)->assertJsonPath('data.status', 'undone');
    app(Tenancy::class)->run($this->tenant, fn () => expect(Contact::query()->count())->toBe(1));
    assertProblem($this->postJson("/api/v1/imports/{$import['id']}/undo"), 409, 'imports.undo_expired');
});

it('imports only as many contacts as the plan still allows', function () {
    $this->signIn($this->owner);
    $this->postJson('/api/v1/contacts', ['first_name' => 'Existing', 'email' => 'e@x.in', 'source' => 'Website'])->assertCreated();
    $this->tenant->plan->forceFill(['limits' => array_merge($this->tenant->plan->limits, ['contacts' => 3])])->save();
    $file = upload($this, 'contacts.csv', "Name,Email\nA,a@x.in\nB,b@x.in\nC,c@x.in\nExisting,e@x.in\n", 'import', 'text/csv');
    $import = $this->postJson('/api/v1/imports', ['entity' => 'contact', 'file_id' => $file['id']])->assertCreated()->json('data');
    $this->postJson("/api/v1/imports/{$import['id']}/preview", ['mapping' => ['Name' => 'first_name', 'Email' => 'email'], 'duplicate_policy' => 'update'])->assertOk();

    $this->postJson("/api/v1/imports/{$import['id']}/start")->assertStatus(202);

    // One existing + two new fill the limit of 3; the third new row is refused, the update still applies.
    $result = $this->getJson("/api/v1/imports/{$import['id']}")->assertOk()->json('data');
    expect($result['created'])->toBe(2)->and($result['updated'])->toBe(1)->and($result['failed'])->toBe(1)->and($result['has_report'])->toBeTrue();
    app(Tenancy::class)->run($this->tenant, fn () => expect(Contact::query()->count())->toBe(3));
});

it('needs the required field mapped and the import permission', function () {
    $this->signIn($this->owner);
    $file = upload($this, 'leads.csv', "Email\na@b.in\n", 'import', 'text/csv');
    $import = $this->postJson('/api/v1/imports', ['entity' => 'lead', 'file_id' => $file['id']])->assertCreated()->json('data');

    $response = $this->postJson("/api/v1/imports/{$import['id']}/preview", ['mapping' => ['Email' => 'email'], 'duplicate_policy' => 'skip']);
    assertProblem($response, 422, 'validation.failed');
    assertProblem($this->postJson("/api/v1/imports/{$import['id']}/start"), 409, 'imports.not_ready');

    $this->getJson('/api/v1/imports/template/lead')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $accountant = $this->makeMember($this->tenant, 'Accountant');
    $this->newBrowser()->signIn($accountant);
    assertProblem($this->getJson('/api/v1/imports/template/lead'), 403, 'auth.forbidden');
});

it('exports what the person can see, safe against spreadsheet formulas', function () {
    Notification::fake();
    $this->signIn($this->owner);
    $this->postJson('/api/v1/contacts', ['first_name' => '=cmd|calc', 'email' => 'f@x.in', 'source' => 'Website'])->assertCreated();
    $this->postJson('/api/v1/contacts', ['first_name' => 'Plain', 'email' => 'p@x.in', 'source' => 'Website'])->assertCreated();

    $export = $this->postJson('/api/v1/exports', ['entity' => 'contact', 'format' => 'csv'])->assertStatus(202)->json('data');
    $listed = $this->getJson('/api/v1/exports')->assertOk()->json('data.0');
    expect($listed['id'])->toBe($export['id'])->and($listed['status'])->toBe('completed')->and($listed['rows'])->toBe(2);

    $url = $this->getJson("/api/v1/exports/{$export['id']}/download")->assertOk()->json('data.url');
    $path = (string) str($url)->after('https://downloads.test/')->before('?');
    $content = Storage::disk('s3')->get($path);
    expect($content)->toContain("'=cmd|calc")->toContain('Plain');
    Notification::assertSentOnDemand(ExportReady::class, function (ExportReady $mail, array $channels, object $notifiable) use ($export) {
        return $notifiable->routes['mail'] === $this->owner->email && str_contains($mail->url(), $export['id']);
    });

    $this->newBrowser()->signIn($this->rep);
    assertProblem($this->postJson('/api/v1/exports', ['entity' => 'contact', 'format' => 'xlsx']), 403, 'auth.forbidden');
    assertProblem($this->getJson("/api/v1/exports/{$export['id']}/download"), 404, 'resource.not_found');

    // A manager whose team owns nothing exports an empty, but valid, workbook.
    $this->newBrowser()->signIn($this->makeMember($this->tenant, 'Sales manager'));
    $this->postJson('/api/v1/exports', ['entity' => 'contact', 'format' => 'xlsx'])->assertStatus(202);
    $mine = $this->getJson('/api/v1/exports')->json('data.0');
    expect($mine['format'])->toBe('xlsx')->and($mine['status'])->toBe('completed');
});

it('bulk-changes the owner of selected leads and undoes it', function () {
    $this->signIn($this->owner);
    $ids = collect(range(1, 3))->map(fn ($i) => $this->postJson('/api/v1/leads', ['first_name' => "Lead {$i}", 'email' => "l{$i}@x.in", 'source' => 'Website'])->assertCreated()->json('data.id'))->all();

    $op = $this->postJson('/api/v1/bulk', ['entity' => 'lead', 'action' => 'update', 'ids' => array_slice($ids, 0, 2), 'changes' => ['owner_id' => $this->rep->ulid]])->assertOk()->json('data');
    expect($op['status'])->toBe('completed')->and($op['processed'])->toBe(2)->and($op['can_undo'])->toBeTrue();
    expect($this->getJson("/api/v1/leads/{$ids[0]}")->json('data.owner.id'))->toBe($this->rep->ulid);

    $this->newBrowser()->signIn($this->rep);
    expect($this->getJson('/api/v1/notifications')->json('meta.unread'))->toBe(1);

    $this->newBrowser()->signIn($this->owner);
    $this->postJson("/api/v1/bulk/{$op['id']}/undo")->assertOk()->assertJsonPath('data.status', 'undone');
    expect($this->getJson("/api/v1/leads/{$ids[0]}")->json('data.owner.id'))->toBe($this->owner->ulid);
});

it('bulk-tags and deletes everything matching the filters', function () {
    $this->signIn($this->owner);
    foreach (['Website', 'Website', 'Referral'] as $i => $source) {
        $this->postJson('/api/v1/leads', ['first_name' => "L{$i}", 'email' => "t{$i}@x.in", 'source' => $source])->assertCreated();
    }

    $this->postJson('/api/v1/bulk?filter[source]=Website', ['entity' => 'lead', 'action' => 'add_tag', 'select_all' => true, 'tag' => 'Webinar 2027'])->assertOk()->assertJsonPath('data.processed', 2);
    expect($this->getJson('/api/v1/leads?filter[tag]=Webinar 2027')->json('meta.total'))->toBe(2);

    $deleted = $this->postJson('/api/v1/bulk?filter[source]=Website', ['entity' => 'lead', 'action' => 'delete', 'select_all' => true])->assertOk()->json('data');
    expect($this->getJson('/api/v1/leads')->json('meta.total'))->toBe(1);
    $this->postJson("/api/v1/bulk/{$deleted['id']}/undo")->assertOk();
    expect($this->getJson('/api/v1/leads')->json('meta.total'))->toBe(3);

    assertProblem($this->postJson('/api/v1/bulk', ['entity' => 'lead', 'action' => 'update', 'ids' => [], 'changes' => ['score' => 99]]), 422, 'validation.failed');
});
