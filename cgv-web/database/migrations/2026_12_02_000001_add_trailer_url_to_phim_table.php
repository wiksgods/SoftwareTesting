<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('phim', 'trailer_url')) {
            Schema::table('phim', function (Blueprint $table) {
                $table->string('trailer_url', 255)->nullable()->after('trailer_duration');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('phim', 'trailer_url')) {
            Schema::table('phim', function (Blueprint $table) {
                $table->dropColumn('trailer_url');
            });
        }
    }
};
