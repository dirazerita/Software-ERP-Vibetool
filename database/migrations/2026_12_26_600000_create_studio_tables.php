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

        Schema::create('studio_modules', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('name');
            $table->string('slug')->index();
            $table->string('icon')->default('heroicon-o-squares-2x2');
            $table->string('description')->nullable();
            $table->string('prefix')->default('DATA');
            $table->json('fields')->nullable();
            $table->json('statuses')->nullable();
            $table->json('access')->nullable();
            $table->boolean('public_form')->default(false);
            $table->text('public_note')->nullable();
            $table->string('token')->nullable()->index();
            $table->bigInteger('last_number')->default(0);
            $table->boolean('is_active')->default(true);
            $table->bigInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'slug'], 'studio_modules_uq');
        });

        Schema::create('studio_records', function (Blueprint $table) use ($own) {
            $own($table);
            $table->foreignId('studio_module_id')->nullable()->index();
            $table->string('app')->index();
            $table->string('number')->index();
            $table->string('title')->nullable();
            $table->string('status')->nullable()->index();
            $table->json('data')->nullable();
            $table->text('search')->nullable();
            $table->string('source')->default('pengguna');
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('studio_records');
        Schema::dropIfExists('studio_modules');
    }
};
