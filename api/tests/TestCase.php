<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Roles;
use App\Modules\Tenancy\Models\Plan;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\Tenancy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response;

/**
 * Feature tests talk to the API like the web app does: requests come from the app's origin
 * (Sanctum stateful), cookies are kept between requests like a browser, and nothing about the
 * signed-in user or tenant carries over between requests except through those cookies.
 */
abstract class TestCase extends BaseTestCase
{
    public const ORIGIN = 'https://app.nexora.test';

    public const PASSWORD = 'correct-horse-battery';

    /** Reference data (plans, roles) is seeded once per migration. */
    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    /**
     * Each request starts from nothing but its cookies. Tests of server-rendered pages that use
     * actingAs() (the admin panel) switch this off.
     */
    protected bool $isolateRequests = true;

    /** @var array<string, string> */
    protected array $cookieJar = [];

    /** @var array<string, string> */
    protected array $browserHeaders = ['HTTP_ORIGIN' => self::ORIGIN, 'HTTP_REFERER' => self::ORIGIN.'/'];

    /**
     * @param  array<string, mixed>  $parameters
     * @param  array<string, string>  $cookies
     * @param  array<string, mixed>  $files
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if ($this->isolateRequests) {
            // A new request knows nothing but what its cookies and headers say.
            $this->app['auth']->forgetGuards();
            $this->app->forgetScopedInstances();
            // The in-memory session object must not carry data into the next request; only the
            // stored session (found through the cookie) may.
            $this->app['session.store']->flush();
            // Routes keep controller instances; a real request builds them fresh.
            foreach ($this->app['router']->getRoutes() as $route) {
                $route->flushController();
            }
        }

        $response = parent::call($method, $uri, $parameters, $this->cookieJar + $cookies, $files, $this->browserHeaders + $server, $content);

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->cookieJar[$cookie->getName()]);
            } else {
                $this->cookieJar[$cookie->getName()] = (string) $cookie->getValue();
            }
        }

        $this->app->forgetScopedInstances();

        return $response;
    }

    /** Drops cookies: the next request comes from a new browser. */
    protected function newBrowser(): static
    {
        $this->cookieJar = [];

        return $this;
    }

    /** Sends no Origin/Referer, like a server-side API client. */
    protected function asApiClient(): static
    {
        $this->browserHeaders = [];
        $this->cookieJar = [];

        return $this;
    }

    protected function makeTenant(string $name = 'Acme Traders', string $status = Tenant::STATUS_TRIAL): Tenant
    {
        return Tenant::query()->create([
            'name' => $name,
            'plan_id' => Plan::query()->where('code', Plan::TRIAL)->value('id'),
            'status' => $status,
            'trial_ends_at' => now()->addDays(14),
        ]);
    }

    /**
     * A member of the tenant with the role. Owners and Admins get two-factor turned on, as the
     * app requires, unless $twoFactor says otherwise.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function makeMember(Tenant $tenant, string $role = 'Sales rep', ?bool $twoFactor = null, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $this->addMember($tenant, $user, $role);

        if ($twoFactor ?? app(Roles::class)->requiresTwoFactor($role)) {
            $user->forceFill([
                'two_factor_secret' => app(Google2FA::class)->generateSecretKey(32),
                'two_factor_confirmed_at' => now(),
                'two_factor_recovery_codes' => ['aaaaa-bbbbb', 'ccccc-ddddd'],
            ])->save();
        }

        return $user->refresh();
    }

    protected function addMember(Tenant $tenant, User $user, string $role, string $status = Membership::STATUS_ACTIVE): Membership
    {
        $membership = app(Tenancy::class)->run($tenant, fn () => Membership::query()->create([
            'user_id' => $user->id,
            'status' => $status,
            'joined_at' => now(),
        ]));
        app(Roles::class)->assign($user, $tenant, $role);
        if ($user->last_tenant_id === null) {
            $user->forceFill(['last_tenant_id' => $tenant->id])->save();
        }

        return $membership;
    }

    /** Signs in through the real endpoints (password, then TOTP if enabled). */
    protected function signIn(User $user, ?Tenant $tenant = null): static
    {
        $response = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $response->assertOk();

        if ($response->json('status') === 'two_factor_required') {
            $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->totp($user)])->assertOk();
        }

        if ($tenant !== null) {
            $this->postJson('/api/v1/me/switch-tenant', ['tenant' => $tenant->ulid])->assertOk();
        }

        return $this;
    }

    /** The current TOTP code for the user, with replay protection reset (tests sign in often). */
    protected function totp(User $user): string
    {
        Cache::forget('2fa-last-step:user:'.$user->getKey());

        return app(Google2FA::class)->getCurrentOtp((string) $user->refresh()->two_factor_secret);
    }

    /** A real API token for the member in the tenant. */
    protected function tokenFor(User $user, Tenant $tenant, ?array $abilities = null): string
    {
        $abilities ??= app(Roles::class)->permissionsOf(app(Roles::class)->roleIn($user, $tenant->id));
        $plain = 'nxr_'.str_repeat('t', 30).bin2hex(random_bytes(5));
        $token = $user->tokens()->create([
            'name' => 'test',
            'token' => hash('sha256', $plain),
            'abilities' => $abilities,
            'expires_at' => now()->addDays(30),
            'tenant_id' => $tenant->id,
        ]);

        return $token->getKey().'|'.$plain;
    }
}
