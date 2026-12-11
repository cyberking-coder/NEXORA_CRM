<?php

declare(strict_types=1);

use App\Modules\Automation\Providers\AutomationServiceProvider;
use App\Modules\Billing\Providers\BillingServiceProvider;
use App\Modules\Communication\Providers\CommunicationServiceProvider;
use App\Modules\Crm\Providers\CrmServiceProvider;
use App\Modules\Events\Providers\EventsServiceProvider;
use App\Modules\Finance\Providers\FinanceServiceProvider;
use App\Modules\Identity\Providers\IdentityServiceProvider;
use App\Modules\Integrations\Providers\IntegrationsServiceProvider;
use App\Modules\Reporting\Providers\ReportingServiceProvider;
use App\Modules\Sales\Providers\SalesServiceProvider;
use App\Modules\Tenancy\Providers\TenancyServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    HorizonServiceProvider::class,
    AdminPanelProvider::class,
    TenancyServiceProvider::class,
    IdentityServiceProvider::class,
    CrmServiceProvider::class,
    SalesServiceProvider::class,
    FinanceServiceProvider::class,
    CommunicationServiceProvider::class,
    EventsServiceProvider::class,
    AutomationServiceProvider::class,
    IntegrationsServiceProvider::class,
    ReportingServiceProvider::class,
    BillingServiceProvider::class,
];
