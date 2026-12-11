<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Raw enquiries kept apart from contacts until converted (D-022). */
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('first_name', 80);
            $table->string('last_name', 80)->nullable();
            $table->string('name', 161);
            $table->string('email', 191)->nullable();
            $table->string('phone', 20)->nullable()->comment('E.164');
            $table->string('company_name', 160)->nullable();
            $table->string('job_title', 120)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('state', 80)->nullable();
            $table->string('source', 30);
            $table->string('campaign', 160)->nullable();
            $table->string('utm_source', 120)->nullable();
            $table->string('utm_medium', 120)->nullable();
            $table->string('utm_campaign', 160)->nullable();
            $table->string('utm_term', 160)->nullable();
            $table->string('utm_content', 160)->nullable();
            $table->string('status', 20)->default('New');
            $table->string('unqualified_reason', 160)->nullable();
            $table->string('lifecycle', 20)->default('Lead');
            $table->smallInteger('score')->default(0);
            $table->string('score_band', 4)->default('Cold');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('assignment_rule_id')->nullable();
            $table->timestamp('assigned_at', 6)->nullable();
            $table->timestamp('first_contacted_at', 6)->nullable();
            $table->timestamp('last_activity_at', 6)->nullable();
            $table->timestamp('converted_at', 6)->nullable();
            $table->foreignId('converted_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('converted_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('converted_deal_id')->nullable();
            $table->foreignId('import_id')->nullable()->index();
            $table->foreignId('merged_into_id')->nullable();
            $table->timestamp('anonymised_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps(6);
            $table->softDeletes();
            $table->index(['tenant_id', 'email']);
            $table->index(['tenant_id', 'phone']);
            $table->index(['tenant_id', 'name']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['tenant_id', 'owner_id', 'status']);
            $table->index(['tenant_id', 'source', 'created_at']);
            $table->index(['tenant_id', 'score']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'status', 'first_contacted_at', 'assigned_at'], 'leads_reassign_idx');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE leads ADD FULLTEXT INDEX leads_name_ft (name, company_name) WITH PARSER ngram');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
