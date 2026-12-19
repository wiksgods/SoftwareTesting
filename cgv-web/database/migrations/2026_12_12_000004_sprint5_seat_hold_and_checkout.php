<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rap_chieu', function (Blueprint $table) {
            $table->integer('phu_thu_rap')->default(0)->after('so_dien_thoai');
        });

        Schema::table('don_hang', function (Blueprint $table) {
            $table->dateTime('han_giu_cho')->nullable()->after('thoi_gian_tao');
            $table->string('email_nhan_ve', 120)->nullable()->after('ten_nguoi_giu');
            $table->string('hold_token', 64)->nullable()->after('email_nhan_ve');
        });
    }

    public function down(): void
    {
        Schema::table('don_hang', function (Blueprint $table) {
            $table->dropColumn(['han_giu_cho', 'email_nhan_ve', 'hold_token']);
        });

        Schema::table('rap_chieu', function (Blueprint $table) {
            $table->dropColumn('phu_thu_rap');
        });
    }
};
