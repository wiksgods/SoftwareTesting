<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('don_hang', function (Blueprint $table) {
            $table->string('ma_tra_cuu_cong', 64)->nullable()->after('phuong_thuc');
            $table->string('trang_thai_cong', 30)->nullable()->after('ma_tra_cuu_cong');
            $table->string('ly_do_cong', 255)->nullable()->after('trang_thai_cong');
            $table->decimal('so_tien_da_hoan', 12, 0)->default(0)->after('tong_thanh_toan');
            $table->string('email_gui_trang_thai', 30)->default('Chưa gửi')->after('email_nhan_ve');
            $table->string('email_gui_loi', 255)->nullable()->after('email_gui_trang_thai');
            $table->dateTime('email_gui_luc')->nullable()->after('email_gui_loi');
            $table->string('yeu_cau_ho_tro', 255)->nullable()->after('gio_checkin_cuoi');
            $table->dateTime('thoi_gian_ho_tro')->nullable()->after('yeu_cau_ho_tro');
        });
    }

    public function down(): void
    {
        Schema::table('don_hang', function (Blueprint $table) {
            $table->dropColumn([
                'ma_tra_cuu_cong',
                'trang_thai_cong',
                'ly_do_cong',
                'so_tien_da_hoan',
                'email_gui_trang_thai',
                'email_gui_loi',
                'email_gui_luc',
                'yeu_cau_ho_tro',
                'thoi_gian_ho_tro',
            ]);
        });
    }
};
