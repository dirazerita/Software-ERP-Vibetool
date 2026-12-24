<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('legal_name')->nullable();
            $table->string('npwp')->nullable();
            $table->string('nitku')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('logo')->nullable();
            $table->string('base_currency')->default('IDR');
            $table->foreignId('parent_id')->nullable()->index();
            $table->longText('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->json('permissions')->nullable();
            $table->timestamps();
        });

        Schema::create('company_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->nullable()->index();
            $table->foreignId('branch_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('key');
            $table->string('period');
            $table->bigInteger('last')->default(0);
            $table->unique(['company_id', 'key', 'period'], 'sequences_uq');
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->index();
            $table->nullableMorphs('auditable', 'audit_logs_auditable_ix');
            $table->string('event');
            $table->string('label')->nullable();
            $table->json('changes')->nullable();
            $table->string('ip')->nullable();
            $table->timestamps();
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->index();
            $table->nullableMorphs('commentable', 'comments_commentable_ix');
            $table->text('body')->nullable();
            $table->string('author_name')->nullable();
            $table->boolean('is_public')->default(false);
            $table->timestamps();
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->index();
            $table->nullableMorphs('attachable', 'attachments_attachable_ix');
            $table->string('name');
            $table->string('path');
            $table->bigInteger('size')->default(0);
            $table->timestamps();
        });

        Schema::create('approval_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('doc_type');
            $table->decimal('min_amount', 20, 2)->default(0);
            $table->bigInteger('level')->default(1);
            $table->foreignId('role_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->nullableMorphs('approvable', 'approvals_approvable_ix');
            $table->bigInteger('level')->default(1);
            $table->foreignId('role_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('status')->default('menunggu');
            $table->foreignId('decided_by')->nullable()->index();
            $table->dateTime('decided_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('entity');
            $table->string('key');
            $table->string('label');
            $table->string('type')->default('text');
            $table->json('options')->nullable();
            $table->boolean('required')->default(false);
            $table->boolean('show_in_table')->default(false);
            $table->timestamps();
        });

        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('event');
            $table->string('field')->nullable();
            $table->string('operator')->nullable();
            $table->string('value')->nullable();
            $table->string('action');
            $table->json('params')->nullable();
            $table->boolean('is_active')->default(true);
            $table->bigInteger('run_count')->default(0);
            $table->dateTime('last_run_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webhooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('url');
            $table->json('events')->nullable();
            $table->string('secret')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webhook_id')->constrained('webhooks')->cascadeOnDelete();
            $table->string('event');
            $table->json('payload')->nullable();
            $table->bigInteger('status_code')->nullable();
            $table->text('response')->nullable();
            $table->bigInteger('attempts')->default(0);
            $table->timestamps();
        });

        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('name');
            $table->string('token')->unique();
            $table->json('abilities')->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('doc_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('folder')->nullable();
            $table->string('path');
            $table->string('tags')->nullable();
            $table->bigInteger('version')->default(1);
            $table->date('expires_at')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('sign_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->nullableMorphs('signable', 'sign_requests_signable_ix');
            $table->string('title');
            $table->string('token')->unique();
            $table->string('signer_name');
            $table->string('signer_email')->nullable();
            $table->string('status')->default('menunggu');
            $table->longText('signature')->nullable();
            $table->dateTime('signed_at')->nullable();
            $table->string('ip')->nullable();
            $table->string('content_hash')->nullable();
            $table->timestamps();
        });

        Schema::create('saved_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('source');
            $table->json('columns')->nullable();
            $table->string('group_by')->nullable();
            $table->string('measure')->nullable();
            $table->string('aggregate')->default('sum');
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->string('chart')->default('tabel');
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('outbox_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('channel');
            $table->string('recipient');
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            $table->string('status')->default('antre');
            $table->text('error')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->nullableMorphs('related', 'outbox_messages_related_ix');
            $table->bigInteger('campaign_id')->nullable();
            $table->timestamps();
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('source');
            $table->string('filename')->nullable();
            $table->bigInteger('total')->default(0);
            $table->bigInteger('success')->default(0);
            $table->bigInteger('failed')->default(0);
            $table->json('errors')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
        Schema::dropIfExists('outbox_messages');
        Schema::dropIfExists('saved_reports');
        Schema::dropIfExists('sign_requests');
        Schema::dropIfExists('doc_files');
        Schema::dropIfExists('api_tokens');
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhooks');
        Schema::dropIfExists('automations');
        Schema::dropIfExists('custom_fields');
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('approval_rules');
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('comments');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('sequences');
        Schema::dropIfExists('company_user');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('companies');
    }
};
