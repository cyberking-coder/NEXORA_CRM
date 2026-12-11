<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Configurable pipelines and stages (D-007, D-025), deals with fractional position (D-006). */
    public function up(): void
    {
        Schema::create('pipelines', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 80);
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'position']);
        });

        Schema::create('deal_stages', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('pipeline_id')->constrained('pipelines')->cascadeOnDelete();
            $table->string('key', 40)->comment('stable slug used by the board, e.g. proposal');
            $table->string('name', 60);
            $table->string('kind', 10)->default('open')->comment('open | won | lost');
            $table->unsignedTinyInteger('probability')->default(0);
            $table->unsignedSmallInteger('rotting_days')->nullable();
            $table->json('required_fields')->nullable();
            $table->string('colour', 20)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['pipeline_id', 'key']);
            $table->index(['tenant_id', 'pipeline_id', 'position']);
        });

        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('pipeline_id')->constrained('pipelines');
            $table->foreignId('stage_id')->constrained('deal_stages');
            $table->string('name', 160);
            $table->decimal('value', 15, 2)->default(0);
            $table->char('currency', 3)->default('INR');
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 10)->default('Medium');
            $table->date('close_date')->nullable();
            $table->decimal('position', 20, 10)->default(0);
            $table->string('forecast_category', 12)->default('pipeline')->comment('pipeline | best_case | commit | closed | omitted');
            $table->timestamp('stage_entered_at', 6)->nullable();
            $table->timestamp('won_at', 6)->nullable();
            $table->timestamp('lost_at', 6)->nullable();
            $table->string('lost_reason', 120)->nullable();
            $table->string('lost_note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps(6);
            $table->softDeletes();
            $table->index(['tenant_id', 'pipeline_id', 'stage_id', 'position']);
            $table->index(['tenant_id', 'owner_id', 'stage_id']);
            $table->index(['tenant_id', 'contact_id']);
            $table->index(['tenant_id', 'company_id']);
            $table->index(['tenant_id', 'won_at']);
            $table->index(['tenant_id', 'close_date']);
        });

        Schema::create('deal_stage_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('deal_id')->constrained('deals')->cascadeOnDelete();
            $table->foreignId('from_stage_id')->nullable()->constrained('deal_stages')->nullOnDelete();
            $table->foreignId('to_stage_id')->constrained('deal_stages');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('value', 15, 2);
            $table->timestamp('moved_at', 6);
            $table->index(['tenant_id', 'deal_id', 'moved_at']);
            $table->index(['tenant_id', 'to_stage_id', 'moved_at']);
        });

        Schema::create('sales_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('period_start')->comment('first day of the month (IST)');
            $table->decimal('amount', 15, 2);
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id', 'period_start']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE deals ADD FULLTEXT INDEX deals_name_ft (name) WITH PARSER ngram');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_targets');
        Schema::dropIfExists('deal_stage_history');
        Schema::dropIfExists('deals');
        Schema::dropIfExists('deal_stages');
        Schema::dropIfExists('pipelines');
    }
};
