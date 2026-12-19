<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bang_gia', function (Blueprint $table): void {
            $table->dropUnique('uq_banggia_dieukien');
        });

        Schema::table('bang_gia', function (Blueprint $table): void {
            if (! Schema::hasColumn('bang_gia', 'hieu_luc_tu')) {
                $table->date('hieu_luc_tu')->nullable()->after('gia_co_ban');
            }
            if (! Schema::hasColumn('bang_gia', 'hieu_luc_den')) {
                $table->date('hieu_luc_den')->nullable()->after('hieu_luc_tu');
            }
            if (! Schema::hasColumn('bang_gia', 'trang_thai')) {
                $table->string('trang_thai', 30)->default('Đang áp dụng')->after('hieu_luc_den');
            }
        });

        Schema::table('khach_hang', function (Blueprint $table): void {
            if (! Schema::hasColumn('khach_hang', 'pending_email')) {
                $table->string('pending_email', 100)->nullable()->after('email_verified_at');
            }
            if (! Schema::hasColumn('khach_hang', 'pending_email_requested_at')) {
                $table->timestamp('pending_email_requested_at')->nullable()->after('pending_email');
            }
        });

        if (! Schema::hasTable('nguyen_lieu')) {
            Schema::create('nguyen_lieu', function (Blueprint $table): void {
                $table->string('ma_nl', 15)->primary();
                $table->string('ten_nl', 100);
                $table->string('don_vi', 30);
                $table->integer('ton_dau_ca')->default(0);
                $table->integer('nhap_trong_ca')->default(0);
                $table->integer('xuat_trong_ca')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dinh_luong_combo')) {
            Schema::create('dinh_luong_combo', function (Blueprint $table): void {
                $table->string('ma_combo', 15);
                $table->string('ma_nl', 15);
                $table->integer('so_luong_can')->default(1);
                $table->timestamps();

                $table->primary(['ma_combo', 'ma_nl']);
                $table->foreign('ma_combo')->references('ma_combo')->on('combo')->cascadeOnDelete();
                $table->foreign('ma_nl')->references('ma_nl')->on('nguyen_lieu')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('phieu_kho')) {
            Schema::create('phieu_kho', function (Blueprint $table): void {
                $table->id();
                $table->string('ma_nl', 15);
                $table->string('ma_don', 25)->nullable()->index();
                $table->string('ma_nv', 15)->nullable();
                $table->string('loai_phieu', 20);
                $table->integer('so_luong');
                $table->string('ghi_chu', 255)->nullable();
                $table->dateTime('thoi_gian');
                $table->timestamps();

                $table->foreign('ma_nl')->references('ma_nl')->on('nguyen_lieu')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('kiem_ke_kho_ca')) {
            Schema::create('kiem_ke_kho_ca', function (Blueprint $table): void {
                $table->string('ma_kiem_ke', 30)->primary();
                $table->string('ma_nl', 15);
                $table->string('ma_nv', 15)->nullable();
                $table->string('ca_lam_viec', 60);
                $table->date('ngay_kiem_ke');
                $table->integer('ton_dau');
                $table->integer('tong_nhap');
                $table->integer('tong_xuat');
                $table->integer('ton_so_cuoi_ca');
                $table->integer('ton_thuc_te');
                $table->integer('chenh_lech');
                $table->string('ghi_chu', 255)->nullable();
                $table->string('trang_thai', 30);
                $table->timestamps();

                $table->foreign('ma_nl')->references('ma_nl')->on('nguyen_lieu')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kiem_ke_kho_ca');
        Schema::dropIfExists('phieu_kho');
        Schema::dropIfExists('dinh_luong_combo');
        Schema::dropIfExists('nguyen_lieu');

        Schema::table('khach_hang', function (Blueprint $table): void {
            foreach (['pending_email_requested_at', 'pending_email'] as $col) {
                if (Schema::hasColumn('khach_hang', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('bang_gia', function (Blueprint $table): void {
            foreach (['trang_thai', 'hieu_luc_den', 'hieu_luc_tu'] as $col) {
                if (Schema::hasColumn('bang_gia', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
