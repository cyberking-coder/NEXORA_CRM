<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // API tokens belong to one user in one tenant (D-031): the tenant comes from the token.
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('tokenable_id')->constrained('tenants')->cascadeOnDelete();
            $table->index(['tenant_id', 'tokenable_id']);
        });

        Schema::table('activity_log', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('id')->constrained('tenants')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropColumn('ip_address');
        });
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'tokenable_id']);
            $table->dropConstrainedForeignId('tenant_id');
        });
    }
};
