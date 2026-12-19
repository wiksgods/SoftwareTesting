<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('giaodich')) {
            Schema::create('giaodich', function (Blueprint $table) {
                $table->string('ma_giao_dich', 40)->primary();
                $table->string('ma_don', 25);
                $table->string('ma_ve', 25)->nullable();
                $table->string('ma_ghe', 12)->nullable();
                $table->string('so_ghe', 15)->nullable();
                $table->string('ma_qr_ve', 64)->nullable();
                $table->string('pham_vi', 30)->default('don_hang'); // don_hang | tung_ve | qua_han_giu_cho | combo
                $table->string('loai_giao_dich', 30); // Thanh toán | Thanh toán trễ | Hoàn tiền | Hoàn tiền một phần
                $table->string('phuong_thuc', 60);
                $table->decimal('so_tien', 12, 0);
                $table->decimal('gia_ve_goc', 12, 0)->default(0);
                $table->string('ma_tham_chieu', 80)->nullable();
                $table->string('ma_giao_dich_goc', 40)->nullable();
                $table->string('payos_order_code', 32)->nullable();
                $table->string('payos_payout_id', 64)->nullable();
                $table->string('so_tai_khoan_nhan', 40)->nullable();
                $table->string('ma_ngan_hang_nhan', 20)->nullable();
                $table->string('ten_ngan_hang_nhan', 80)->nullable();
                $table->string('ten_chu_tai_khoan', 100)->nullable();
                $table->string('ma_nv_thuc_hien', 15)->nullable();
                $table->string('ma_ql_duyet', 15)->nullable();
                $table->string('ly_do', 255)->nullable();
                $table->text('phan_hoi_cong')->nullable();
                $table->string('trang_thai', 30)->default('Thành công');
                $table->dateTime('thoi_gian');
                $table->timestamps();

                $table->index(['ma_don', 'loai_giao_dich'], 'idx_giaodich_don_loai');
                $table->index(['ma_ve', 'loai_giao_dich'], 'idx_giaodich_ve_loai');
                $table->index('ma_qr_ve', 'idx_giaodich_qr_ve');
                $table->index('ma_tham_chieu', 'idx_giaodich_tham_chieu');
                $table->index('payos_order_code', 'idx_giaodich_payos_order');

                $table->foreign('ma_don')->references('ma_don')->on('don_hang')->cascadeOnDelete();
                $table->foreign('ma_ve')->references('ma_ve')->on('ve')->nullOnDelete();
            });
        }

        Schema::table('don_hang', function (Blueprint $table) {
            if (! Schema::hasColumn('don_hang', 'so_tien_can_hoan')) {
                $table->decimal('so_tien_can_hoan', 12, 0)->default(0)->after('so_tien_da_hoan');
            }
            if (! Schema::hasColumn('don_hang', 'ghe_da_hoan')) {
                $table->string('ghe_da_hoan', 120)->nullable()->after('ghe_tom_tat');
            }
            if (! Schema::hasColumn('don_hang', 'so_ve_da_hoan')) {
                $table->unsignedInteger('so_ve_da_hoan')->default(0)->after('ghe_da_hoan');
            }
            if (! Schema::hasColumn('don_hang', 'ly_do_hoan_tien')) {
                $table->string('ly_do_hoan_tien', 255)->nullable()->after('phan_hoi_ho_tro');
            }
            if (! Schema::hasColumn('don_hang', 'thoi_gian_hoan_cuoi')) {
                $table->dateTime('thoi_gian_hoan_cuoi')->nullable()->after('ly_do_hoan_tien');
            }
            if (! Schema::hasColumn('don_hang', 'tai_khoan_hoan_bin')) {
                $table->string('tai_khoan_hoan_bin', 20)->nullable()->after('thoi_gian_hoan_cuoi');
            }
            if (! Schema::hasColumn('don_hang', 'tai_khoan_hoan_so')) {
                $table->string('tai_khoan_hoan_so', 40)->nullable()->after('tai_khoan_hoan_bin');
            }
            if (! Schema::hasColumn('don_hang', 'tai_khoan_hoan_ten')) {
                $table->string('tai_khoan_hoan_ten', 100)->nullable()->after('tai_khoan_hoan_so');
            }
        });

        Schema::table('giao_dich_thanh_toan', function (Blueprint $table) {
            if (! Schema::hasColumn('giao_dich_thanh_toan', 'so_ghe')) {
                $table->string('so_ghe', 30)->nullable()->after('ma_ve');
            }
            if (! Schema::hasColumn('giao_dich_thanh_toan', 'ma_qr_cu')) {
                $table->string('ma_qr_cu', 64)->nullable()->after('so_ghe');
            }
            if (! Schema::hasColumn('giao_dich_thanh_toan', 'pham_vi_hoan')) {
                $table->string('pham_vi_hoan', 30)->nullable()->after('loai_giao_dich');
            }
            if (! Schema::hasColumn('giao_dich_thanh_toan', 'ma_nv_thuc_hien')) {
                $table->string('ma_nv_thuc_hien', 15)->nullable()->after('ly_do');
            }
            if (! Schema::hasColumn('giao_dich_thanh_toan', 'ma_ql_duyet')) {
                $table->string('ma_ql_duyet', 15)->nullable()->after('ma_nv_thuc_hien');
            }
            if (! Schema::hasColumn('giao_dich_thanh_toan', 'payos_payout_id')) {
                $table->string('payos_payout_id', 64)->nullable()->after('ma_tham_chieu');
            }
            if (! Schema::hasColumn('giao_dich_thanh_toan', 'so_tai_khoan_nhan')) {
                $table->string('so_tai_khoan_nhan', 40)->nullable()->after('payos_payout_id');
            }
            if (! Schema::hasColumn('giao_dich_thanh_toan', 'ma_ngan_hang_nhan')) {
                $table->string('ma_ngan_hang_nhan', 20)->nullable()->after('so_tai_khoan_nhan');
            }
            if (! Schema::hasColumn('giao_dich_thanh_toan', 'ten_chu_tai_khoan')) {
                $table->string('ten_chu_tai_khoan', 100)->nullable()->after('ma_ngan_hang_nhan');
            }
            if (! Schema::hasColumn('giao_dich_thanh_toan', 'phan_hoi_cong')) {
                $table->text('phan_hoi_cong')->nullable()->after('trang_thai');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('giaodich');

        Schema::table('don_hang', function (Blueprint $table) {
            foreach ([
                'so_tien_can_hoan',
                'ghe_da_hoan',
                'so_ve_da_hoan',
                'ly_do_hoan_tien',
                'thoi_gian_hoan_cuoi',
                'tai_khoan_hoan_bin',
                'tai_khoan_hoan_so',
                'tai_khoan_hoan_ten',
            ] as $col) {
                if (Schema::hasColumn('don_hang', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('giao_dich_thanh_toan', function (Blueprint $table) {
            foreach ([
                'so_ghe',
                'ma_qr_cu',
                'pham_vi_hoan',
                'ma_nv_thuc_hien',
                'ma_ql_duyet',
                'payos_payout_id',
                'so_tai_khoan_nhan',
                'ma_ngan_hang_nhan',
                'ten_chu_tai_khoan',
                'phan_hoi_cong',
            ] as $col) {
                if (Schema::hasColumn('giao_dich_thanh_toan', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
