<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $own = fn (Blueprint $t) => $t->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();

        Schema::create('chat_rooms', function (Blueprint $t) use ($own) {
            $t->id();
            $own($t);
            $t->string('kind')->default('grup');
            $t->string('name')->nullable();
            $t->string('pair_key')->nullable();
            $t->foreignId('user_id')->nullable()->index();
            $t->dateTime('last_at')->nullable()->index();
            $t->timestamps();
            $t->unique(['company_id', 'pair_key']);
        });
        Schema::create('chat_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('chat_room_id')->constrained('chat_rooms')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedBigInteger('read_id')->default(0);
            $t->timestamps();
            $t->unique(['chat_room_id', 'user_id']);
        });
        Schema::create('chat_messages', function (Blueprint $t) use ($own) {
            $t->id();
            $own($t);
            $t->foreignId('chat_room_id')->constrained('chat_rooms')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->index();
            $t->text('body')->nullable();
            $t->string('file')->nullable();
            $t->string('file_name')->nullable();
            $t->dateTime('removed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('courses', function (Blueprint $t) use ($own) {
            $t->id();
            $own($t);
            $t->string('name');
            $t->string('category')->nullable();
            $t->text('description')->nullable();
            $t->foreignId('department_id')->nullable()->index();
            $t->bigInteger('pass_score')->default(70);
            $t->bigInteger('max_attempts')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('course_lessons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $t->bigInteger('position')->default(1);
            $t->string('title');
            $t->text('body')->nullable();
            $t->string('video_url')->nullable();
            $t->string('file')->nullable();
            $t->timestamps();
        });
        Schema::create('course_questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $t->text('question');
            $t->string('option_a');
            $t->string('option_b');
            $t->string('option_c')->nullable();
            $t->string('option_d')->nullable();
            $t->string('answer', 1);
            $t->timestamps();
        });
        Schema::create('course_enrollments', function (Blueprint $t) use ($own) {
            $t->id();
            $own($t);
            $t->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $t->date('due_at')->nullable();
            $t->json('progress')->nullable();
            $t->bigInteger('attempts')->default(0);
            $t->bigInteger('score')->nullable();
            $t->string('status')->default('belum');
            $t->dateTime('passed_at')->nullable();
            $t->string('certificate_no')->nullable();
            $t->string('token')->nullable()->index();
            $t->timestamps();
            $t->unique(['course_id', 'employee_id']);
        });

        Schema::create('attendance_devices', function (Blueprint $t) use ($own) {
            $t->id();
            $own($t);
            $t->string('name');
            $t->string('serial')->unique();
            $t->foreignId('branch_id')->nullable()->index();
            $t->bigInteger('utc_offset')->default(7);
            $t->boolean('is_active')->default(true);
            $t->dateTime('last_seen_at')->nullable();
            $t->string('last_ip')->nullable();
            $t->timestamps();
        });
        Schema::create('attendance_logs', function (Blueprint $t) use ($own) {
            $t->id();
            $own($t);
            $t->foreignId('attendance_device_id')->nullable()->index();
            $t->foreignId('employee_id')->nullable()->index();
            $t->string('pin');
            $t->dateTime('at');
            $t->string('direction')->nullable();
            $t->string('verify')->nullable();
            $t->string('status')->default('dicatat');
            $t->string('note')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'pin', 'at']);
        });
        Schema::table('attendances', function (Blueprint $t) {
            $t->string('photo_in')->nullable();
            $t->string('photo_out')->nullable();
            $t->string('flags')->nullable();
        });
        Schema::table('employees', function (Blueprint $t) {
            $t->string('device_pin')->nullable()->index();
        });

        Schema::table('partners', function (Blueprint $t) {
            $t->string('vendor_status')->nullable();
            $t->text('vendor_profile')->nullable();
        });
        Schema::create('vendor_codes', function (Blueprint $t) use ($own) {
            $t->id();
            $own($t);
            $t->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $t->string('code');
            $t->bigInteger('tries')->default(0);
            $t->dateTime('expires_at');
            $t->timestamps();
        });
        Schema::create('vendor_invoices', function (Blueprint $t) use ($own) {
            $t->id();
            $own($t);
            $t->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $t->foreignId('order_id')->nullable()->index();
            $t->foreignId('document_id')->nullable()->index();
            $t->string('number');
            $t->date('date');
            $t->decimal('amount', 20, 2);
            $t->string('tax_number')->nullable();
            $t->string('file')->nullable();
            $t->text('notes')->nullable();
            $t->string('status')->default('menunggu');
            $t->string('reason')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'partner_id', 'number']);
        });
    }

    public function down(): void
    {
        foreach (['vendor_invoices', 'vendor_codes', 'attendance_logs', 'attendance_devices', 'course_enrollments', 'course_questions', 'course_lessons', 'courses', 'chat_messages', 'chat_members', 'chat_rooms'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('partners', fn (Blueprint $t) => $t->dropColumn(['vendor_status', 'vendor_profile']));
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn('device_pin'));
        Schema::table('attendances', fn (Blueprint $t) => $t->dropColumn(['photo_in', 'photo_out', 'flags']));
    }
};
