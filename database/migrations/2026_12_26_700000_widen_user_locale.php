<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Bahasa buatan perusahaan memakai kode yang lebih panjang. */
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('locale', 30)->default('id')->change());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('locale', 8)->default('id')->change());
    }
};
