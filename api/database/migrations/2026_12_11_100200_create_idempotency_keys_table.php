<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Responses to writes sent with an Idempotency-Key, replayed for 24 hours (spec §4). */
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            // SHA-256 of tenant + caller + key, so keys never collide across callers.
            $table->char('scope_hash', 64)->unique();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status');
            $table->json('headers');
            $table->longText('body');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
