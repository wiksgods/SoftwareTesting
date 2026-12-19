<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('khach_hang', function (Blueprint $table) {
            if (! Schema::hasColumn('khach_hang', 'tai_khoan_hoan_bin')) {
                $table->string('tai_khoan_hoan_bin', 20)->nullable()->after('pending_email_requested_at');
            }
            if (! Schema::hasColumn('khach_hang', 'tai_khoan_hoan_so')) {
                $table->string('tai_khoan_hoan_so', 40)->nullable()->after('tai_khoan_hoan_bin');
            }
            if (! Schema::hasColumn('khach_hang', 'tai_khoan_hoan_ten')) {
                $table->string('tai_khoan_hoan_ten', 100)->nullable()->after('tai_khoan_hoan_so');
            }
        });
    }

    public function down(): void
    {
        Schema::table('khach_hang', function (Blueprint $table) {
            foreach (['tai_khoan_hoan_bin', 'tai_khoan_hoan_so', 'tai_khoan_hoan_ten'] as $col) {
                if (Schema::hasColumn('khach_hang', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
