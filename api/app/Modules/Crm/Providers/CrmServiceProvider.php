<?php

declare(strict_types=1);

namespace App\Modules\Crm\Providers;

use App\Modules\Crm\Console\CrmMaintenance;
use App\Modules\Crm\Http\Presenters\CrmPresenter;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Crm\Models\Company;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\CrmSettings;
use App\Modules\Crm\Models\CustomFieldDefinition;
use App\Modules\Crm\Models\Deal;
use App\Modules\Crm\Models\DealStage;
use App\Modules\Crm\Models\Document;
use App\Modules\Crm\Models\Export;
use App\Modules\Crm\Models\File;
use App\Modules\Crm\Models\Import;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\Pipeline;
use App\Modules\Crm\Models\SavedView;
use App\Modules\Crm\Models\ScoringRule;
use App\Modules\Crm\Models\Segment;
use App\Modules\Crm\Models\Task;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Support\CustomFields;
use App\Modules\Crm\Support\Records;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\PlanLimits;
use App\Support\Modules\ModuleServiceProvider;
use Illuminate\Database\Eloquent\Relations\Relation;

/** CRM & sales: leads, contacts, companies, pipelines and deals, timeline, tasks, tickets, files. */
final class CrmServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        // Per request (and per queued job): they cache people and field definitions.
        $this->app->scoped(Records::class);
        $this->app->scoped(CrmPresenter::class);
        $this->app->scoped(CustomFields::class);
    }

    public function boot(): void
    {
        parent::boot();

        // Stable type names in polymorphic columns (taggables, documents, history, audit).
        Relation::enforceMorphMap([
            'lead' => Lead::class,
            'contact' => Contact::class,
            'company' => Company::class,
            'deal' => Deal::class,
            'pipeline' => Pipeline::class,
            'ticket' => Ticket::class,
            'task' => Task::class,
            'activity' => Activity::class,
            'document' => Document::class,
            'file' => File::class,
            'crm_settings' => CrmSettings::class,
            'assignment_rule' => AssignmentRule::class,
            'scoring_rule' => ScoringRule::class,
            'custom_field' => CustomFieldDefinition::class,
            'deal_stage' => DealStage::class,
            'import' => Import::class,
            'export' => Export::class,
            'saved_view' => SavedView::class,
            'segment' => Segment::class,
        ]);

        $limits = $this->app->make(PlanLimits::class);
        // "Contacts" on the plan = contacts plus open leads (converted leads became contacts).
        $limits->registerCounter('contacts', fn (Tenant $tenant) => Contact::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereNull('deleted_at')->count()
            + Lead::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereNull('deleted_at')->whereNull('merged_into_id')->where('status', '!=', 'Converted')->count());
        $limits->registerCounter('storage_mb', fn (Tenant $tenant) => (int) ceil((int) File::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->whereIn('status', ['pending', 'verifying', 'ready'])->whereIn('purpose', ['document', 'import'])->sum('size') / 1048576));

        if ($this->app->runningInConsole()) {
            $this->commands([CrmMaintenance::class]);
        }
    }
}
