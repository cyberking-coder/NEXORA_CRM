<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 120);
            $table->string('legal_name', 200)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->char('state_code', 2)->nullable();
            $table->json('billing_address')->nullable();
            $table->foreignId('plan_id')->constrained('plans');
            // trial | active | suspended | cancelled
            $table->string('status', 20)->default('trial')->index();
            $table->timestamp('trial_ends_at')->nullable();
            $table->string('suspended_reason', 255)->nullable();
            $table->string('timezone', 40)->default('Asia/Kolkata');
            $table->unsignedTinyInteger('fy_start_month')->default(4);
            $table->char('currency', 3)->default('INR');
            $table->json('settings')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
