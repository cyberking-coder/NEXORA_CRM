<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Models\Admin;
use App\Modules\Identity\Support\TwoFactor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates a NEXORA staff account for the super-admin panel. Staff accounts are never created
 * through the web. Prints the authenticator setup link once.
 */
final class CreateAdmin extends Command
{
    protected $signature = 'nexora:admin:create {--name=} {--email=}';

    protected $description = 'Create a super-admin (NEXORA staff) account with two-factor authentication';

    public function handle(TwoFactor $twoFactor): int
    {
        $name = $this->option('name') ?: text('Name', required: true);
        $email = mb_strtolower((string) ($this->option('email') ?: text('Email', required: true)));
        $secret = password('Password (at least 12 characters)', required: true);

        $validator = Validator::make(['email' => $email, 'password' => $secret], [
            'email' => ['required', 'email', 'unique:admins,email'],
            'password' => ['required', Password::min(12)],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $totp = $twoFactor->newSecret();
        $admin = Admin::query()->create(['name' => $name, 'email' => $email, 'password' => $secret, 'two_factor_secret' => $totp]);

        $this->components->info("Admin {$admin->email} created.");
        $this->line('Add this to an authenticator app now (shown once):');
        $this->line('  Secret: '.$totp);
        $this->line('  otpauth://totp/'.rawurlencode('NEXORA Admin:'.$email).'?secret='.$totp.'&issuer=NEXORA%20Admin');

        return self::SUCCESS;
    }
}
