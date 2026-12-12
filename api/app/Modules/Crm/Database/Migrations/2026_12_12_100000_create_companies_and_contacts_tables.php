<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Companies and contacts (spec §7). tenant_id leads every composite index (D-046). */
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('legal_name', 160)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('industry', 80)->nullable();
            $table->string('size', 20)->nullable();
            $table->string('website', 191)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('state', 80)->nullable();
            $table->char('state_code', 2)->nullable();
            $table->json('billing_address')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('import_id')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'name']);
            $table->index(['tenant_id', 'owner_id']);
            $table->index(['tenant_id', 'gstin']);
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('first_name', 80);
            $table->string('last_name', 80)->nullable();
            $table->string('name', 161);
            $table->string('email', 191)->nullable();
            $table->string('phone', 20)->nullable()->comment('E.164');
            $table->string('job_title', 120)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('state', 80)->nullable();
            $table->string('source', 30);
            $table->string('status', 20)->default('New');
            $table->string('lifecycle', 20)->default('Opportunity');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_activity_at', 6)->nullable();
            $table->text('ai_summary')->nullable();
            $table->foreignId('lead_id')->nullable()->index();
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
            $table->index(['tenant_id', 'owner_id', 'created_at']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['tenant_id', 'company_id']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'last_activity_at']);
        });

        // Name search for 2+ characters in any language (D-023): FULLTEXT with the ngram parser.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE companies ADD FULLTEXT INDEX companies_name_ft (name) WITH PARSER ngram');
            DB::statement('ALTER TABLE contacts ADD FULLTEXT INDEX contacts_name_ft (name) WITH PARSER ngram');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('companies');
    }
};
