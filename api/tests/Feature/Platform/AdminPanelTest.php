<?php

declare(strict_types=1);

use App\Filament\Pages\FailedJobs;
use App\Filament\Resources\TenantResource\Pages\ListTenants;
use App\Models\Admin;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

function makeAdmin(): Admin
{
    return Admin::query()->create([
        'name' => 'Staff', 'email' => 'staff@nexora.in', 'password' => 'staff-password-123',
        'two_factor_secret' => app(Google2FA::class)->generateSecretKey(32),
    ]);
}

beforeEach(function () {
    // The panel is a browser app; these tests drive it in-process like Filament's own tests.
    $this->browserHeaders = [];
    $this->isolateRequests = false;
    config(['ops.admin_ip_allowlist' => ['127.0.0.1']]);
});

it('hides the panel from addresses outside the allowlist', function () {
    config(['ops.admin_ip_allowlist' => ['10.9.9.9']]);

    $this->get('/admin/login')->assertNotFound();
});

it('sends visitors to the panel login', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/admin/login')->assertOk()->assertSee('Sign in');
});

it('never lets a customer account in', function () {
    $owner = $this->makeMember($this->makeTenant(), 'Owner');
    $this->actingAs($owner, 'web');

    $this->get('/admin/tenants')->assertRedirect('/admin/login');
    $this->get('/horizon')->assertForbidden();
});

it('asks staff for a TOTP code after the password', function () {
    $admin = makeAdmin();
    $this->actingAs($admin, 'admin');

    $this->get('/admin/tenants')->assertRedirect(route('admin.two-factor'));
    $this->get('/admin/two-factor')->assertOk()->assertSee('Enter your code');
    $this->post('/admin/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->get('/admin/tenants')->assertRedirect(route('admin.two-factor'));

    Cache::forget('2fa-last-step:admin:'.$admin->id);
    $this->post('/admin/two-factor', ['code' => app(Google2FA::class)->getCurrentOtp($admin->two_factor_secret)])->assertRedirect('/admin');
    $this->get('/admin/tenants')->assertOk()->assertSee('Businesses');
});

it('suspends and reactivates a business', function () {
    $admin = makeAdmin();
    $tenant = $this->makeTenant('Wayward Ltd');
    $this->actingAs($admin, 'admin');
    session([Admin::TWO_FACTOR_SESSION_KEY => $admin->id]);

    Livewire::test(ListTenants::class)
        ->assertCanSeeTableRecords([$tenant])
        ->callTableAction('suspend', $tenant, ['reason' => 'Unpaid invoices'])
        ->assertHasNoTableActionErrors();
    expect($tenant->refresh()->status)->toBe(Tenant::STATUS_SUSPENDED)
        ->and($tenant->suspended_reason)->toBe('Unpaid invoices');

    Livewire::test(ListTenants::class)->callTableAction('activate', $tenant);
    expect($tenant->refresh()->status)->toBe(Tenant::STATUS_TRIAL);
});

it('lists failed jobs and deletes them', function () {
    $admin = makeAdmin();
    $uuid = (string) Str::uuid();
    DB::table('failed_jobs')->insert([
        'uuid' => $uuid, 'connection' => 'redis', 'queue' => 'integrations',
        'payload' => json_encode(['displayName' => 'App\\Jobs\\SendWhatsApp', 'tenant_id' => 7]),
        'exception' => "RuntimeException: provider timeout\n#0 trace", 'failed_at' => now(),
    ]);
    $this->actingAs($admin, 'admin');
    session([Admin::TWO_FACTOR_SESSION_KEY => $admin->id]);

    $component = Livewire::test(FailedJobs::class)->assertSee('App\\Jobs\\SendWhatsApp')->assertSee('RuntimeException: provider timeout');
    $component->callTableAction('delete', DB::table('failed_jobs')->where('uuid', $uuid)->value('id'));

    expect(DB::table('failed_jobs')->count())->toBe(0);
});

it('opens Horizon only to staff who passed two-factor', function () {
    $this->get('/horizon')->assertForbidden();

    $admin = makeAdmin();
    $this->actingAs($admin, 'admin');
    $this->get('/horizon')->assertForbidden();

    session([Admin::TWO_FACTOR_SESSION_KEY => $admin->id]);
    $this->get('/horizon')->assertOk();
});
