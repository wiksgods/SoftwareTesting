<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('don_hang', function (Blueprint $table): void {
            if (! Schema::hasColumn('don_hang', 'ma_yeu_cau')) {
                $table->string('ma_yeu_cau', 24)->nullable()->after('yeu_cau_ho_tro');
            }
            if (! Schema::hasColumn('don_hang', 'trang_thai_ho_tro')) {
                $table->string('trang_thai_ho_tro', 40)->nullable()->after('ma_yeu_cau');
            }
            if (! Schema::hasColumn('don_hang', 'phan_hoi_ho_tro')) {
                $table->string('phan_hoi_ho_tro', 255)->nullable()->after('trang_thai_ho_tro');
            }
        });
    }

    public function down(): void
    {
        Schema::table('don_hang', function (Blueprint $table): void {
            foreach (['phan_hoi_ho_tro', 'trang_thai_ho_tro', 'ma_yeu_cau'] as $column) {
                if (Schema::hasColumn('don_hang', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
