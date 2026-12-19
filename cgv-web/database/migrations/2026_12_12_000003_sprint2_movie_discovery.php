<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phim', function (Blueprint $table) {
            if (! Schema::hasColumn('phim', 'ngon_ngu')) {
                $table->string('ngon_ngu', 120)->default('Phụ đề Tiếng Việt')->after('nhan_do_tuoi');
            }
            if (! Schema::hasColumn('phim', 'trailer_url')) {
                $table->string('trailer_url', 255)->nullable()->after('hero');
            }
        });
    }

    public function down(): void
    {
        Schema::table('phim', function (Blueprint $table) {
            foreach (['ngon_ngu', 'trailer_url'] as $col) {
                if (Schema::hasColumn('phim', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
