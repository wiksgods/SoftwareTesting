<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('phim', 'hero_media_mode')) {
            Schema::table('phim', function (Blueprint $table) {
                $table->string('hero_media_mode', 10)->default('image')->after('trailer_url');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('phim', 'hero_media_mode')) {
            Schema::table('phim', function (Blueprint $table) {
                $table->dropColumn('hero_media_mode');
            });
        }
    }
};
