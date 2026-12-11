<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tags, followers, custom fields, external ids, files and documents, segments, saved views,
     * assignment and scoring rules, CRM settings, sequences, imports, exports, notifications.
     */
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 40);
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('taggables', function (Blueprint $table) {
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->string('taggable_type', 20);
            $table->unsignedBigInteger('taggable_id');
            $table->primary(['tag_id', 'taggable_type', 'taggable_id']);
            $table->index(['taggable_type', 'taggable_id']);
        });

        Schema::create('followers', function (Blueprint $table) {
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('followable_type', 20);
            $table->unsignedBigInteger('followable_id');
            $table->timestamp('created_at')->nullable();
            $table->primary(['followable_type', 'followable_id', 'user_id']);
            $table->index(['tenant_id', 'user_id']);
        });

        Schema::create('custom_field_definitions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('entity', 20)->comment('lead | contact | company | deal');
            $table->string('key', 40);
            $table->string('label', 80);
            $table->string('type', 12)->comment('text | number | date | select | multiselect | boolean');
            $table->json('options')->nullable();
            $table->boolean('required')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'entity', 'key']);
        });

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('definition_id')->constrained('custom_field_definitions')->cascadeOnDelete();
            $table->string('record_type', 20);
            $table->unsignedBigInteger('record_id');
            $table->text('value_text')->nullable();
            $table->decimal('value_number', 20, 4)->nullable();
            $table->date('value_date')->nullable();
            $table->json('value_json')->nullable();
            $table->timestamps();
            $table->unique(['definition_id', 'record_type', 'record_id']);
            $table->index(['tenant_id', 'record_type', 'record_id']);
            $table->index(['tenant_id', 'definition_id', 'value_number']);
            $table->index(['tenant_id', 'definition_id', 'value_date']);
        });

        Schema::create('external_ids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('external_id', 191);
            $table->string('record_type', 20);
            $table->unsignedBigInteger('record_id');
            $table->timestamps();
            $table->unique(['tenant_id', 'provider', 'record_type', 'external_id']);
            $table->index(['record_type', 'record_id']);
        });

        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('purpose', 20)->comment('document | import | export | import_report');
            $table->string('disk', 20);
            $table->string('path', 255);
            $table->string('name', 191);
            $table->string('declared_mime', 120);
            $table->string('detected_mime', 120)->nullable();
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64)->nullable();
            $table->string('status', 12)->default('pending')->comment('pending | verifying | ready | rejected');
            $table->string('reject_reason', 191)->nullable();
            $table->string('scan_status', 16)->nullable()->comment('clean | infected | not_configured | error');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'purpose', 'created_at']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->string('documentable_type', 20);
            $table->unsignedBigInteger('documentable_id');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'documentable_type', 'documentable_id']);
        });

        Schema::create('segments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('entity', 20);
            $table->string('name', 80);
            $table->json('filters');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'entity']);
        });

        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('entity', 20);
            $table->string('name', 80);
            $table->json('query');
            $table->boolean('shared')->default(false);
            $table->timestamps();
            $table->index(['tenant_id', 'entity', 'user_id']);
        });

        Schema::create('assignment_rules', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 80);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->json('conditions')->nullable()->comment('{sources:[], states:[], cities:[]}');
            $table->string('strategy', 16)->comment('round_robin | load | user');
            $table->json('user_ids');
            $table->json('working_hours')->nullable()->comment('{days:[1..7], start:"09:30", end:"18:30"}');
            $table->unsignedSmallInteger('reassign_after_minutes')->nullable();
            $table->unsignedInteger('cursor')->default(0);
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'active', 'position']);
        });

        Schema::create('scoring_rules', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 80);
            $table->boolean('active')->default(true);
            $table->string('field', 30);
            $table->string('operator', 12);
            $table->string('value', 160)->nullable();
            $table->smallInteger('points');
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'active']);
        });

        Schema::create('crm_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->json('settings');
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
        });

        Schema::create('record_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 30);
            $table->unsignedBigInteger('next_value')->default(1);
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('entity', 20);
            $table->foreignId('file_id')->constrained('files');
            $table->string('status', 12)->default('uploaded')->comment('uploaded | queued | running | completed | failed | undone');
            $table->json('headers')->nullable();
            $table->json('mapping')->nullable();
            $table->string('duplicate_policy', 10)->default('skip')->comment('skip | update | create');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->foreignId('report_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('error', 191)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('previewed_at')->nullable()->comment('Set by the preview step; an import starts only after one.');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('exports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('entity', 20);
            $table->string('format', 4);
            $table->json('query')->nullable();
            $table->string('status', 12)->default('queued')->comment('queued | running | completed | failed');
            $table->unsignedInteger('row_count')->default(0);
            $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->string('error', 191)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'created_by', 'created_at']);
        });

        // "Select all N matching" bulk changes run as queued jobs with progress and Undo (D-023).
        Schema::create('bulk_operations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('entity', 20);
            $table->string('action', 20)->comment('update | add_tag | delete');
            $table->json('payload')->nullable();
            $table->json('query')->nullable();
            $table->string('status', 12)->default('queued');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('processed')->default(0);
            $table->longText('snapshot')->nullable()->comment('previous values for Undo');
            $table->string('error', 191)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'created_by', 'created_at']);
        });

        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 12)->comment('payment | deal | task | mention | invoice | lead | ticket | import | export');
            $table->string('text', 255);
            $table->string('href', 255);
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at', 6);
            $table->index(['tenant_id', 'user_id', 'read_at', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['user_notifications', 'bulk_operations', 'exports', 'imports', 'record_sequences', 'crm_settings', 'scoring_rules', 'assignment_rules', 'saved_views', 'segments', 'documents', 'files', 'external_ids', 'custom_field_values', 'custom_field_definitions', 'followers', 'taggables', 'tags'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
