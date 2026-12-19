<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('khach_hang', function (Blueprint $table) {
            $table->string('so_dien_thoai', 15)->nullable()->change();
            $table->date('ngay_sinh')->nullable()->change();
            $table->string('trang_thai', 30)->default('Đã kích hoạt')->after('mat_khau_bam');
            $table->timestamp('email_verified_at')->nullable()->after('trang_thai');
        });

        DB::table('khach_hang')
            ->whereNull('email_verified_at')
            ->update([
                'trang_thai' => 'Đã kích hoạt',
                'email_verified_at' => now(),
            ]);

        Schema::table('nhan_vien', function (Blueprint $table) {
            $table->string('email', 100)->nullable()->unique()->after('ten_dang_nhap');
        });

        Schema::create('email_otps', function (Blueprint $table) {
            $table->id();
            $table->string('email', 120)->index();
            $table->string('purpose', 30)->default('register');
            $table->string('otp_hash', 255);
            $table->dateTime('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(5);
            $table->unsignedTinyInteger('resend_count')->default(1);
            $table->dateTime('last_sent_at');
            $table->timestamp('invalidated_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::table('password_reset_tokens', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('created_at');
            $table->timestamp('last_sent_at')->nullable()->after('expires_at');
            $table->unsignedTinyInteger('resend_count')->default(1)->after('last_sent_at');
            $table->timestamp('used_at')->nullable()->after('resend_count');
        });
    }

    public function down(): void
    {
        Schema::table('password_reset_tokens', function (Blueprint $table) {
            $table->dropColumn(['expires_at', 'last_sent_at', 'resend_count', 'used_at']);
        });

        Schema::dropIfExists('email_otps');

        Schema::table('nhan_vien', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->dropColumn('email');
        });

        Schema::table('khach_hang', function (Blueprint $table) {
            $table->dropColumn(['trang_thai', 'email_verified_at']);
            $table->string('so_dien_thoai', 15)->nullable(false)->change();
            $table->date('ngay_sinh')->nullable(false)->change();
        });
    }
};
