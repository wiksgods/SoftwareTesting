<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('voucher', function (Blueprint $table): void {
            if (! Schema::hasColumn('voucher', 'hang_yeu_cau')) {
                $table->string('hang_yeu_cau', 20)->default('ALL')->after('badge');
            }
        });

        if (! Schema::hasTable('khach_hang_voucher')) {
            Schema::create('khach_hang_voucher', function (Blueprint $table): void {
                $table->string('ma_kh', 15);
                $table->string('ma_voucher', 25);
                $table->timestamps();

                $table->primary(['ma_kh', 'ma_voucher']);
                $table->foreign('ma_kh')->references('ma_kh')->on('khach_hang')->cascadeOnDelete();
                $table->foreign('ma_voucher')->references('ma_voucher')->on('voucher')->cascadeOnDelete();
            });
        }

        // Gắn hạng yêu cầu mặc định cho các voucher hiện có dựa trên mã/nhãn
        DB::table('voucher')->where('ma_voucher', 'like', '%VIP%')->update(['hang_yeu_cau' => 'VIP']);
        DB::table('voucher')->where('ma_voucher', 'like', '%GOLD%')->update(['hang_yeu_cau' => 'GOLD']);
        DB::table('voucher')->where('ma_voucher', 'like', '%U22%')->update(['hang_yeu_cau' => 'U22']);
    }

    public function down(): void
    {
        Schema::dropIfExists('khach_hang_voucher');

        Schema::table('voucher', function (Blueprint $table): void {
            if (Schema::hasColumn('voucher', 'hang_yeu_cau')) {
                $table->dropColumn('hang_yeu_cau');
            }
        });
    }
};
