<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Timeline, tasks and support tickets (spec §7, D-029). */
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('type', 20)->comment('call, email, whatsapp, sms, note, meeting, payment, stage, change, task, ticket, webinar, system');
            $table->string('title', 191);
            $table->text('body')->nullable();
            $table->json('meta')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained('deals')->nullOnDelete();
            $table->foreignId('ticket_id')->nullable();
            $table->timestamp('occurred_at', 6);
            $table->timestamps(6);
            $table->index(['tenant_id', 'contact_id', 'occurred_at', 'id']);
            $table->index(['tenant_id', 'lead_id', 'occurred_at', 'id']);
            $table->index(['tenant_id', 'company_id', 'occurred_at', 'id']);
            $table->index(['tenant_id', 'deal_id', 'occurred_at', 'id']);
            $table->index(['tenant_id', 'ticket_id', 'occurred_at', 'id']);
            $table->index(['tenant_id', 'occurred_at', 'id']);
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('number', 16);
            $table->string('subject', 191);
            $table->text('description')->nullable();
            $table->string('status', 10)->default('Open');
            $table->string('priority', 10)->default('Medium');
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('due_at', 6)->nullable();
            $table->timestamp('resolved_at', 6)->nullable();
            $table->timestamp('closed_at', 6)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps(6);
            $table->softDeletes();
            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status', 'due_at']);
            $table->index(['tenant_id', 'assignee_id', 'status']);
            $table->index(['tenant_id', 'contact_id']);
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->foreign('ticket_id')->references('id')->on('tickets')->cascadeOnDelete();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('title', 191);
            $table->text('notes')->nullable();
            $table->string('priority', 10)->default('Medium');
            $table->timestamp('due_at', 6);
            $table->timestamp('done_at', 6)->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained('deals')->nullOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps(6);
            $table->softDeletes();
            $table->index(['tenant_id', 'assignee_id', 'done_at', 'due_at']);
            $table->index(['tenant_id', 'contact_id']);
            $table->index(['tenant_id', 'lead_id']);
            $table->index(['tenant_id', 'deal_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
        Schema::table('activities', fn (Blueprint $table) => $table->dropForeign(['ticket_id']));
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('activities');
    }
};
