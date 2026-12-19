<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phim', function (Blueprint $table) {
            if (! Schema::hasColumn('phim', 'loai_bo_tu_phan_loai')) {
                $table->boolean('loai_bo_tu_phan_loai')->default(false)->after('trang_thai');
            }
        });
    }

    public function down(): void
    {
        Schema::table('phim', function (Blueprint $table) {
            if (Schema::hasColumn('phim', 'loai_bo_tu_phan_loai')) {
                $table->dropColumn('loai_bo_tu_phan_loai');
            }
        });
    }
};
