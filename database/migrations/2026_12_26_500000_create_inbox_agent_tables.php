<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $own = function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
        };

        Schema::create('conversations', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('channel')->index();
            $table->string('external_id')->index();
            $table->string('name');
            $table->string('handle')->nullable();
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('marketplace_shop_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('status')->index()->default('terbuka');
            $table->bigInteger('unread')->default(0);
            $table->string('last_text')->nullable();
            $table->dateTime('last_message_at')->nullable()->index();
            $table->dateTime('last_in_at')->nullable();
            $table->json('meta')->nullable();
            $table->json('tags')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'channel', 'external_id'], 'conversations_uq');
        });

        Schema::create('conversation_messages', function (Blueprint $table) use ($own) {
            $own($table);
            $table->foreignId('conversation_id')->nullable()->index();
            $table->string('direction')->default('masuk');
            $table->text('body')->nullable();
            $table->string('file')->nullable();
            $table->string('file_name')->nullable();
            $table->string('mime')->nullable();
            $table->string('external_id')->nullable()->index();
            $table->string('status')->default('diterima');
            $table->string('error')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->dateTime('at')->index();
            $table->timestamps();
        });

        Schema::create('quick_replies', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('shortcut');
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('agent_tasks', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('kind')->index();
            $table->string('title');
            $table->string('source')->default('pengguna');
            $table->text('input')->nullable();
            $table->json('files')->nullable();
            $table->string('status')->index()->default('antre');
            $table->json('proposal')->nullable();
            $table->text('notes')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('conversation_id')->nullable()->index();
            $table->foreignId('partner_id')->nullable()->index();
            $table->string('result_type')->nullable();
            $table->foreignId('result_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->foreignId('decided_by')->nullable()->index();
            $table->dateTime('decided_at')->nullable();
            $table->bigInteger('tokens_in')->default(0);
            $table->bigInteger('tokens_out')->default(0);
            $table->timestamps();
            $table->index(['result_type'], 'agent_tasks_result_ix');
        });

        Schema::table('marketplace_shops', function (Blueprint $table) {
            $table->text('options')->nullable();
            $table->dateTime('chats_synced_at')->nullable();
            $table->boolean('pull_chats')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_shops', fn (Blueprint $table) => $table->dropColumn(['options', 'chats_synced_at', 'pull_chats']));
        Schema::dropIfExists('agent_tasks');
        Schema::dropIfExists('quick_replies');
        Schema::dropIfExists('conversation_messages');
        Schema::dropIfExists('conversations');
    }
};
