<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Covering indexes for the contact list's per-owner, per-company and per-city counts (the
| facets and the owner/company sort windows). Each one ends in `deleted_at`, so a count of
| live contacts is read from the index alone instead of 100k row lookups. The new
| (tenant_id, company_id, deleted_at) index makes the older (tenant_id, company_id) one
| redundant. Reversible.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->index(['tenant_id', 'company_id', 'deleted_at'], 'contacts_tenant_company_live_index');
            $table->index(['tenant_id', 'owner_id', 'deleted_at'], 'contacts_tenant_owner_live_index');
            $table->index(['tenant_id', 'city', 'deleted_at'], 'contacts_tenant_city_live_index');
            $table->dropIndex(['tenant_id', 'company_id']);
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->index(['tenant_id', 'company_id']);
            $table->dropIndex('contacts_tenant_company_live_index');
            $table->dropIndex('contacts_tenant_owner_live_index');
            $table->dropIndex('contacts_tenant_city_live_index');
        });
    }
};
