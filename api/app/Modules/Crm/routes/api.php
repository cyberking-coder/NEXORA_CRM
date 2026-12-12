<?php

declare(strict_types=1);

use App\Modules\Crm\Http\Controllers\ActivityController;
use App\Modules\Crm\Http\Controllers\CompanyController;
use App\Modules\Crm\Http\Controllers\ContactController;
use App\Modules\Crm\Http\Controllers\CrmSettingsController;
use App\Modules\Crm\Http\Controllers\DashboardController;
use App\Modules\Crm\Http\Controllers\DataTransferController;
use App\Modules\Crm\Http\Controllers\DealController;
use App\Modules\Crm\Http\Controllers\FileController;
use App\Modules\Crm\Http\Controllers\LeadController;
use App\Modules\Crm\Http\Controllers\NotificationController;
use App\Modules\Crm\Http\Controllers\PipelineController;
use App\Modules\Crm\Http\Controllers\SearchController;
use App\Modules\Crm\Http\Controllers\TaskController;
use App\Modules\Crm\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

/*
| CRM & sales under /api/v1, inside a business (tenant.app: signed in, tenant resolved, 2FA
| for Owner/Admin, idempotency keys). `allowed:` checks the role permission; record
| visibility (own / team / all) is applied in the controllers, and a record outside it is 404.
|
| Lists: ?page=&per_page=25|50|100&sort=-created_at&q=&filter[status]=a,b (D-023).
| Several-record deletes are POST …/delete {ids}; restore is POST …/restore {ids} (D-005).
*/

$ulid = '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}';

Route::middleware('tenant.app')->group(function () use ($ulid) {
    // ── Leads ───────────────────────────────────────────────────────────────────────────
    Route::get('leads', [LeadController::class, 'index'])->middleware('allowed:leads.view')->name('leads.index');
    Route::post('leads', [LeadController::class, 'store'])->middleware('allowed:leads.create')->name('leads.store');
    Route::post('leads/duplicates', [LeadController::class, 'duplicates'])->middleware('allowed:leads.view')->name('leads.duplicates');
    Route::post('leads/delete', [LeadController::class, 'destroy'])->middleware('allowed:leads.delete')->name('leads.destroy');
    Route::post('leads/restore', [LeadController::class, 'restore'])->middleware('allowed:leads.delete')->name('leads.restore');
    Route::get('leads/{lead}', [LeadController::class, 'show'])->middleware('allowed:leads.view')->name('leads.show')->where('lead', $ulid);
    Route::patch('leads/{lead}', [LeadController::class, 'update'])->middleware('allowed:leads.update')->name('leads.update')->where('lead', $ulid);
    Route::post('leads/{lead}/convert', [LeadController::class, 'convert'])->middleware('allowed:leads.convert')->name('leads.convert')->where('lead', $ulid);
    Route::post('leads/{lead}/merge', [LeadController::class, 'merge'])->middleware('allowed:leads.update')->name('leads.merge')->where('lead', $ulid);

    // ── Contacts ────────────────────────────────────────────────────────────────────────
    Route::get('contacts', [ContactController::class, 'index'])->middleware('allowed:contacts.view')->name('contacts.index');
    Route::post('contacts', [ContactController::class, 'store'])->middleware('allowed:contacts.create')->name('contacts.store');
    Route::get('contacts/facets', [ContactController::class, 'facets'])->middleware('allowed:contacts.view')->name('contacts.facets');
    Route::post('contacts/delete', [ContactController::class, 'destroy'])->middleware('allowed:contacts.delete')->name('contacts.destroy');
    Route::post('contacts/restore', [ContactController::class, 'restore'])->middleware('allowed:contacts.delete')->name('contacts.restore');
    Route::get('contacts/{contact}', [ContactController::class, 'show'])->middleware('allowed:contacts.view')->name('contacts.show')->where('contact', $ulid);
    Route::patch('contacts/{contact}', [ContactController::class, 'update'])->middleware('allowed:contacts.update')->name('contacts.update')->where('contact', $ulid);
    Route::post('contacts/{contact}/merge', [ContactController::class, 'merge'])->middleware('allowed:contacts.merge')->name('contacts.merge')->where('contact', $ulid);
    Route::put('contacts/{contact}/follow', [ContactController::class, 'follow'])->middleware('allowed:contacts.view')->name('contacts.follow')->where('contact', $ulid);
    Route::delete('contacts/{contact}/follow', [ContactController::class, 'unfollow'])->middleware('allowed:contacts.view')->name('contacts.unfollow')->where('contact', $ulid);
    Route::get('contacts/{contact}/personal-data', [ContactController::class, 'personalData'])->middleware('allowed:contacts.export')->name('contacts.personal-data')->where('contact', $ulid);
    Route::post('contacts/{contact}/erase', [ContactController::class, 'erase'])->middleware('allowed:contacts.delete')->name('contacts.erase')->where('contact', $ulid);

    // ── Companies ───────────────────────────────────────────────────────────────────────
    Route::get('companies', [CompanyController::class, 'index'])->middleware('allowed:companies.view')->name('companies.index');
    Route::post('companies', [CompanyController::class, 'store'])->middleware('allowed:companies.create')->name('companies.store');
    Route::post('companies/delete', [CompanyController::class, 'destroy'])->middleware('allowed:companies.delete')->name('companies.destroy');
    Route::post('companies/restore', [CompanyController::class, 'restore'])->middleware('allowed:companies.delete')->name('companies.restore');
    Route::get('companies/{company}', [CompanyController::class, 'show'])->middleware('allowed:companies.view')->name('companies.show')->where('company', $ulid);
    Route::patch('companies/{company}', [CompanyController::class, 'update'])->middleware('allowed:companies.update')->name('companies.update')->where('company', $ulid);

    // ── Pipelines (Settings → Pipelines) ────────────────────────────────────────────────
    Route::get('pipelines', [PipelineController::class, 'index'])->middleware('allowed:deals.view')->name('pipelines.index');
    Route::middleware('allowed:pipelines.manage')->group(function () use ($ulid) {
        Route::post('pipelines', [PipelineController::class, 'store'])->name('pipelines.store');
        Route::patch('pipelines/{pipeline}', [PipelineController::class, 'update'])->name('pipelines.update')->where('pipeline', $ulid);
        Route::delete('pipelines/{pipeline}', [PipelineController::class, 'destroy'])->name('pipelines.destroy')->where('pipeline', $ulid);
        Route::put('pipelines/{pipeline}/stages', [PipelineController::class, 'stages'])->name('pipelines.stages')->where('pipeline', $ulid);
    });

    // ── Deals ───────────────────────────────────────────────────────────────────────────
    Route::get('deals', [DealController::class, 'index'])->middleware('allowed:deals.view')->name('deals.index');
    Route::get('deals/board', [DealController::class, 'board'])->middleware('allowed:deals.view')->name('deals.board');
    Route::get('deals/forecast', [DealController::class, 'forecast'])->middleware('allowed:deals.view')->name('deals.forecast');
    Route::post('deals', [DealController::class, 'store'])->middleware('allowed:deals.create')->name('deals.store');
    Route::post('deals/delete', [DealController::class, 'destroy'])->middleware('allowed:deals.delete')->name('deals.destroy');
    Route::post('deals/restore', [DealController::class, 'restore'])->middleware('allowed:deals.delete')->name('deals.restore');
    Route::get('deals/{deal}', [DealController::class, 'show'])->middleware('allowed:deals.view')->name('deals.show')->where('deal', $ulid);
    Route::patch('deals/{deal}', [DealController::class, 'update'])->middleware('allowed:deals.update')->name('deals.update')->where('deal', $ulid);
    Route::post('deals/{deal}/move', [DealController::class, 'move'])->middleware('allowed:deals.update')->name('deals.move')->where('deal', $ulid);

    // ── Timeline ────────────────────────────────────────────────────────────────────────
    Route::get('activities', [ActivityController::class, 'index'])->middleware('allowed:activities.view')->name('activities.index');
    Route::get('activities/feed', [ActivityController::class, 'feed'])->middleware('allowed:activities.view')->name('activities.feed');
    Route::post('activities', [ActivityController::class, 'store'])->middleware('allowed:activities.create')->name('activities.store');

    // ── Tasks and tickets ───────────────────────────────────────────────────────────────
    Route::get('tasks', [TaskController::class, 'index'])->middleware('allowed:tasks.view')->name('tasks.index');
    Route::post('tasks', [TaskController::class, 'store'])->middleware('allowed:tasks.create')->name('tasks.store');
    Route::patch('tasks/{task}', [TaskController::class, 'update'])->middleware('allowed:tasks.update')->name('tasks.update')->where('task', $ulid);
    Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->middleware('allowed:tasks.delete')->name('tasks.destroy')->where('task', $ulid);

    Route::get('tickets', [TicketController::class, 'index'])->middleware('allowed:tickets.view')->name('tickets.index');
    Route::post('tickets', [TicketController::class, 'store'])->middleware('allowed:tickets.create')->name('tickets.store');
    Route::post('tickets/delete', [TicketController::class, 'destroy'])->middleware('allowed:tickets.delete')->name('tickets.destroy');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->middleware('allowed:tickets.view')->name('tickets.show')->where('ticket', $ulid);
    Route::patch('tickets/{ticket}', [TicketController::class, 'update'])->middleware('allowed:tickets.update')->name('tickets.update')->where('ticket', $ulid);

    // ── Home, bell and search ───────────────────────────────────────────────────────────
    Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard.show');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::get('search', [SearchController::class, 'search'])->middleware('throttle:search')->name('search');
    Route::get('lookups/{type}', [SearchController::class, 'lookup'])->middleware('throttle:search')->name('lookups')->where('type', '[a-z]+');

    // ── Files and documents (D-027) ─────────────────────────────────────────────────────
    Route::post('files', [FileController::class, 'presign'])->middleware('throttle:uploads')->name('files.presign');
    Route::post('files/{file}/confirm', [FileController::class, 'confirm'])->name('files.confirm')->where('file', $ulid);
    Route::get('files/{file}', [FileController::class, 'show'])->name('files.show')->where('file', $ulid);
    Route::get('files/{file}/download', [FileController::class, 'download'])->name('files.download')->where('file', $ulid);
    Route::post('documents', [FileController::class, 'attach'])->name('documents.attach');
    Route::delete('documents/{document}', [FileController::class, 'detach'])->name('documents.detach')->where('document', $ulid);

    // ── Imports, exports, bulk changes ──────────────────────────────────────────────────
    Route::get('imports', [DataTransferController::class, 'imports'])->name('imports.index');
    Route::post('imports', [DataTransferController::class, 'createImport'])->name('imports.store');
    Route::get('imports/template/{entity}', [DataTransferController::class, 'template'])->name('imports.template')->where('entity', '[a-z]+');
    Route::get('imports/{import}', [DataTransferController::class, 'showImport'])->name('imports.show')->where('import', $ulid);
    Route::post('imports/{import}/preview', [DataTransferController::class, 'previewImport'])->name('imports.preview')->where('import', $ulid);
    Route::post('imports/{import}/start', [DataTransferController::class, 'startImport'])->name('imports.start')->where('import', $ulid);
    Route::post('imports/{import}/undo', [DataTransferController::class, 'undoImport'])->name('imports.undo')->where('import', $ulid);
    Route::get('imports/{import}/report', [DataTransferController::class, 'importReport'])->name('imports.report')->where('import', $ulid);
    Route::get('exports', [DataTransferController::class, 'exports'])->name('exports.index');
    Route::post('exports', [DataTransferController::class, 'createExport'])->name('exports.store');
    Route::get('exports/{export}/download', [DataTransferController::class, 'downloadExport'])->name('exports.download')->where('export', $ulid);
    Route::post('bulk', [DataTransferController::class, 'bulk'])->name('bulk.store');
    Route::get('bulk/{operation}', [DataTransferController::class, 'showBulk'])->name('bulk.show')->where('operation', $ulid);
    Route::post('bulk/{operation}/undo', [DataTransferController::class, 'undoBulk'])->name('bulk.undo')->where('operation', $ulid);

    // ── Settings → CRM ──────────────────────────────────────────────────────────────────
    Route::get('crm/settings', [CrmSettingsController::class, 'show'])->name('crm.settings.show');
    Route::get('crm/custom-fields', [CrmSettingsController::class, 'customFields'])->name('crm.custom-fields.index');
    Route::get('crm/tags', [CrmSettingsController::class, 'tags'])->name('crm.tags');
    Route::get('crm/targets', [CrmSettingsController::class, 'targets'])->middleware('allowed:reports.view')->name('crm.targets.index');
    Route::get('views', [CrmSettingsController::class, 'views'])->name('views.index');
    Route::post('views', [CrmSettingsController::class, 'saveView'])->name('views.store');
    Route::patch('views/{view}', [CrmSettingsController::class, 'saveView'])->name('views.update')->where('view', $ulid);
    Route::delete('views/{view}', [CrmSettingsController::class, 'deleteView'])->name('views.destroy')->where('view', $ulid);

    Route::middleware('allowed:crm.configure')->group(function () use ($ulid) {
        Route::put('crm/settings', [CrmSettingsController::class, 'update'])->name('crm.settings.update');
        Route::get('crm/assignment-rules', [CrmSettingsController::class, 'assignmentRules'])->name('crm.assignment-rules.index');
        Route::post('crm/assignment-rules', [CrmSettingsController::class, 'saveAssignmentRule'])->name('crm.assignment-rules.store');
        Route::patch('crm/assignment-rules/{rule}', [CrmSettingsController::class, 'saveAssignmentRule'])->name('crm.assignment-rules.update')->where('rule', $ulid);
        Route::delete('crm/assignment-rules/{rule}', [CrmSettingsController::class, 'deleteAssignmentRule'])->name('crm.assignment-rules.destroy')->where('rule', $ulid);
        Route::get('crm/scoring-rules', [CrmSettingsController::class, 'scoringRules'])->name('crm.scoring-rules.index');
        Route::post('crm/scoring-rules', [CrmSettingsController::class, 'saveScoringRule'])->name('crm.scoring-rules.store');
        Route::patch('crm/scoring-rules/{rule}', [CrmSettingsController::class, 'saveScoringRule'])->name('crm.scoring-rules.update')->where('rule', $ulid);
        Route::delete('crm/scoring-rules/{rule}', [CrmSettingsController::class, 'deleteScoringRule'])->name('crm.scoring-rules.destroy')->where('rule', $ulid);
        Route::post('crm/rescore', [CrmSettingsController::class, 'rescore'])->name('crm.rescore');
        Route::post('crm/custom-fields', [CrmSettingsController::class, 'saveCustomField'])->name('crm.custom-fields.store');
        Route::patch('crm/custom-fields/{field}', [CrmSettingsController::class, 'saveCustomField'])->name('crm.custom-fields.update')->where('field', $ulid);
        Route::delete('crm/custom-fields/{field}', [CrmSettingsController::class, 'deleteCustomField'])->name('crm.custom-fields.destroy')->where('field', $ulid);
        Route::put('crm/targets', [CrmSettingsController::class, 'saveTargets'])->name('crm.targets.update');
    });
});
