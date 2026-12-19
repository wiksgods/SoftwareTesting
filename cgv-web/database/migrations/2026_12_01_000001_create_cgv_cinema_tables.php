<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tham_so', function (Blueprint $table) {
            $table->string('ma_tham_so', 50)->primary();
            $table->string('ten_tham_so', 120);
            $table->string('gia_tri', 100);
            $table->string('mo_ta', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('rap_chieu', function (Blueprint $table) {
            $table->string('ma_rap', 10)->primary();
            $table->string('ten_rap', 100);
            $table->string('thanh_pho', 80);
            $table->string('dia_chi', 200);
            $table->string('so_dien_thoai', 15);
            $table->timestamps();
        });

        Schema::create('phong_chieu', function (Blueprint $table) {
            $table->string('ma_phong', 10)->primary();
            $table->string('ma_rap', 10);
            $table->string('ten_phong', 50);
            $table->string('dinh_dang_phong', 10);
            $table->integer('so_hang');
            $table->integer('so_cot');
            $table->integer('so_ghe');
            $table->string('trang_thai', 30);
            $table->timestamps();

            $table->foreign('ma_rap')->references('ma_rap')->on('rap_chieu')->cascadeOnDelete();
        });

        Schema::create('ghe', function (Blueprint $table) {
            $table->string('ma_ghe', 12)->primary();
            $table->string('ma_phong', 10);
            $table->char('hang_ghe', 1);
            $table->integer('so_thu_tu');
            $table->string('loai_ghe', 20);
            $table->string('trang_thai', 20)->default('Hoạt động');

            $table->unique(['ma_phong', 'hang_ghe', 'so_thu_tu'], 'uq_ghe_phong_vitri');
            $table->foreign('ma_phong')->references('ma_phong')->on('phong_chieu')->cascadeOnDelete();
        });

        Schema::create('phim', function (Blueprint $table) {
            $table->string('ma_phim', 15)->primary();
            $table->string('ten_phim', 200);
            $table->string('tagline', 255)->nullable();
            $table->text('tom_tat')->nullable();
            $table->string('the_loai', 100);
            $table->integer('thoi_luong');
            $table->string('nhan_do_tuoi', 5);
            $table->date('ngay_khoi_chieu');
            $table->string('dao_dien', 100)->nullable();
            $table->string('dien_vien', 255)->nullable();
            $table->json('dinh_dang_ho_tro')->nullable();
            $table->string('poster', 255);
            $table->string('hero', 255);
            $table->string('trailer_duration', 20)->default('02:15');
            $table->string('trang_thai', 30);
            $table->timestamps();
        });

        Schema::create('bang_gia', function (Blueprint $table) {
            $table->string('ma_bang_gia', 15)->primary();
            $table->string('loai_ghe', 20);
            $table->string('dinh_dang', 10);
            $table->string('loai_ngay', 30);
            $table->string('khung_gio', 30);
            $table->decimal('gia_co_ban', 12, 0);
            $table->timestamps();

            $table->unique(['loai_ghe', 'dinh_dang', 'loai_ngay', 'khung_gio'], 'uq_banggia_dieukien');
        });

        Schema::create('suat_chieu', function (Blueprint $table) {
            $table->string('ma_suat', 15)->primary();
            $table->string('ma_phim', 15);
            $table->string('ma_phong', 10);
            $table->string('ma_bang_gia', 15)->nullable();
            $table->date('ngay_chieu');
            $table->dateTime('bat_dau');
            $table->dateTime('ket_thuc');
            $table->string('dinh_dang_chieu', 20);
            $table->decimal('gia_co_ban', 12, 0);
            $table->string('trang_thai', 20);
            $table->timestamps();

            $table->index(['ma_phong', 'bat_dau'], 'idx_suat_phong_batdau');
            $table->foreign('ma_phim')->references('ma_phim')->on('phim')->cascadeOnDelete();
            $table->foreign('ma_phong')->references('ma_phong')->on('phong_chieu')->cascadeOnDelete();
            $table->foreign('ma_bang_gia')->references('ma_bang_gia')->on('bang_gia')->nullOnDelete();
        });

        Schema::create('khach_hang', function (Blueprint $table) {
            $table->string('ma_kh', 15)->primary();
            $table->string('ho_ten', 100);
            $table->string('so_dien_thoai', 15)->unique();
            $table->string('email', 100)->unique();
            $table->date('ngay_sinh');
            $table->string('mat_khau_bam', 255);
            $table->timestamps();
        });

        Schema::create('the_hoi_vien', function (Blueprint $table) {
            $table->string('ma_the', 20)->primary();
            $table->string('ma_kh', 15)->unique();
            $table->string('hang_the', 20)->default('Member');
            $table->integer('diem_tich_luy')->default(0);
            $table->decimal('tong_chi_tieu_nam', 14, 0)->default(0);
            $table->decimal('nguong_vip', 14, 0)->default(2500000);
            $table->string('trang_thai', 20)->default('Hoạt động');
            $table->timestamps();

            $table->foreign('ma_kh')->references('ma_kh')->on('khach_hang')->cascadeOnDelete();
        });

        Schema::create('lich_su_diem', function (Blueprint $table) {
            $table->id();
            $table->string('ma_the', 20);
            $table->string('ngay_giao_dich', 20);
            $table->string('tieu_de', 150);
            $table->integer('diem_thay_doi');
            $table->string('het_han', 20)->nullable();
            $table->timestamps();

            $table->foreign('ma_the')->references('ma_the')->on('the_hoi_vien')->cascadeOnDelete();
        });

        Schema::create('voucher', function (Blueprint $table) {
            $table->string('ma_voucher', 25)->primary();
            $table->string('tieu_de', 100);
            $table->string('badge', 100);
            $table->string('hien_thi_giam', 30);
            $table->string('loai_giam', 15);
            $table->decimal('gia_tri_giam', 12, 0);
            $table->decimal('don_toi_thieu', 12, 0);
            $table->date('han_su_dung');
            $table->integer('so_luot_con_lai')->default(1);
            $table->json('quy_tac')->nullable();
            $table->string('trang_thai', 30)->default('Còn hiệu lực');
            $table->boolean('da_luu')->default(false);
            $table->timestamps();
        });

        Schema::create('nhan_vien', function (Blueprint $table) {
            $table->string('ma_nv', 15)->primary();
            $table->string('ma_rap', 10);
            $table->string('ho_ten', 100);
            $table->string('chuc_vu', 40);
            $table->string('ca_lam_viec', 40);
            $table->string('ten_dang_nhap', 50)->unique();
            $table->string('mat_khau_bam', 255);
            $table->string('trang_thai', 20)->default('Hoạt động');
            $table->timestamps();

            $table->foreign('ma_rap')->references('ma_rap')->on('rap_chieu')->cascadeOnDelete();
        });

        Schema::create('phan_quyen', function (Blueprint $table) {
            $table->string('ma_nv', 15);
            $table->string('ma_quyen', 40);
            $table->primary(['ma_nv', 'ma_quyen']);

            $table->foreign('ma_nv')->references('ma_nv')->on('nhan_vien')->cascadeOnDelete();
        });

        Schema::create('don_hang', function (Blueprint $table) {
            $table->string('ma_don', 25)->primary();
            $table->string('ma_kh', 15)->nullable();
            $table->string('ma_nv', 15)->nullable();
            $table->string('ma_voucher', 25)->nullable();
            $table->string('kenh_ban', 20);
            $table->dateTime('thoi_gian_tao');
            $table->decimal('tong_tien_ve', 12, 0)->default(0);
            $table->decimal('tong_tien_combo', 12, 0)->default(0);
            $table->decimal('tien_giam_gia', 12, 0)->default(0);
            $table->decimal('tong_thanh_toan', 12, 0)->default(0);
            $table->string('phuong_thuc', 40)->nullable();
            $table->string('ma_suat', 15)->nullable();
            $table->string('ma_ve_hien_thi', 25)->nullable();
            $table->string('ma_fb_hien_thi', 20)->nullable();
            $table->string('ghe_tom_tat', 120)->nullable();
            $table->string('hang_ghe_label', 30)->nullable();
            $table->string('combo_tom_tat', 255)->nullable();
            $table->integer('so_luong_combo')->default(0);
            $table->string('ten_nguoi_giu', 100)->nullable();
            $table->integer('nam_sinh_nguoi_giu')->nullable();
            $table->string('gio_checkin_cuoi', 10)->nullable();
            $table->string('trang_thai', 30);
            $table->timestamps();

            $table->foreign('ma_kh')->references('ma_kh')->on('khach_hang')->nullOnDelete();
            $table->foreign('ma_nv')->references('ma_nv')->on('nhan_vien')->nullOnDelete();
            $table->foreign('ma_voucher')->references('ma_voucher')->on('voucher')->nullOnDelete();
        });

        Schema::create('ve', function (Blueprint $table) {
            $table->string('ma_ve', 25)->primary();
            $table->string('ma_suat', 15);
            $table->string('ma_ghe', 12);
            $table->string('ma_bang_gia', 15)->nullable();
            $table->string('ma_don', 25)->nullable();
            $table->string('ma_nv_soat', 15)->nullable();
            $table->string('trang_thai', 20)->default('Trống');
            $table->decimal('gia_ban', 12, 0)->default(0);
            $table->string('ma_qr', 64)->nullable()->unique();
            $table->dateTime('thoi_gian_giu_cho')->nullable();
            $table->dateTime('thoi_gian_checkin')->nullable();

            $table->unique(['ma_suat', 'ma_ghe'], 'uq_ve_suat_ghe');
            $table->foreign('ma_suat')->references('ma_suat')->on('suat_chieu')->cascadeOnDelete();
            $table->foreign('ma_ghe')->references('ma_ghe')->on('ghe')->cascadeOnDelete();
            $table->foreign('ma_bang_gia')->references('ma_bang_gia')->on('bang_gia')->nullOnDelete();
            $table->foreign('ma_don')->references('ma_don')->on('don_hang')->nullOnDelete();
            $table->foreign('ma_nv_soat')->references('ma_nv')->on('nhan_vien')->nullOnDelete();
        });

        Schema::create('combo', function (Blueprint $table) {
            $table->string('ma_combo', 15)->primary();
            $table->string('ten_combo', 100);
            $table->string('mo_ta', 255);
            $table->decimal('don_gia', 12, 0);
            $table->string('hinh_anh', 255);
            $table->string('trang_thai', 20)->default('Đang bán');
            $table->timestamps();
        });

        Schema::create('chi_tiet_combo', function (Blueprint $table) {
            $table->string('ma_don', 25);
            $table->string('ma_combo', 15);
            $table->integer('so_luong');
            $table->decimal('don_gia', 12, 0);
            $table->decimal('thanh_tien', 12, 0);

            $table->primary(['ma_don', 'ma_combo']);
            $table->foreign('ma_don')->references('ma_don')->on('don_hang')->cascadeOnDelete();
            $table->foreign('ma_combo')->references('ma_combo')->on('combo')->cascadeOnDelete();
        });

        Schema::create('giao_dich_thanh_toan', function (Blueprint $table) {
            $table->string('ma_giao_dich', 30)->primary();
            $table->string('ma_don', 25);
            $table->string('ma_ve', 25)->nullable();
            $table->string('loai_giao_dich', 20);
            $table->string('phuong_thuc', 40);
            $table->decimal('so_tien', 12, 0);
            $table->dateTime('thoi_gian');
            $table->string('ma_tham_chieu', 60)->nullable()->unique();
            $table->string('ly_do', 255)->nullable();
            $table->string('trang_thai', 25);
            $table->timestamps();

            $table->index(['ma_don', 'trang_thai'], 'idx_gd_don_trangthai');
            $table->foreign('ma_don')->references('ma_don')->on('don_hang')->cascadeOnDelete();
            $table->foreign('ma_ve')->references('ma_ve')->on('ve')->nullOnDelete();
        });

        Schema::create('bien_ban_ban_giao_ca', function (Blueprint $table) {
            $table->string('ma_bb', 20)->primary();
            $table->string('ma_nv', 15);
            $table->string('ma_nv_duyet', 15)->nullable();
            $table->date('ngay_doi_soat');
            $table->string('ca_lam_viec', 60);
            $table->decimal('doanh_thu_he_thong', 14, 0);
            $table->decimal('tien_mat_thuc_te', 14, 0);
            $table->decimal('chenh_lech', 14, 0);
            $table->string('ghi_chu', 255)->nullable();
            $table->string('trang_thai', 30);
            $table->timestamps();

            $table->foreign('ma_nv')->references('ma_nv')->on('nhan_vien')->cascadeOnDelete();
            $table->foreign('ma_nv_duyet')->references('ma_nv')->on('nhan_vien')->nullOnDelete();
        });

        Schema::create('nhat_ky_soat_ve', function (Blueprint $table) {
            $table->id();
            $table->string('ma_ve', 25);
            $table->string('phim_va_suat', 120);
            $table->string('ghe', 60);
            $table->string('gio_soat', 15);
            $table->string('ket_qua', 100);
            $table->boolean('cho_phep')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nhat_ky_soat_ve');
        Schema::dropIfExists('bien_ban_ban_giao_ca');
        Schema::dropIfExists('giao_dich_thanh_toan');
        Schema::dropIfExists('chi_tiet_combo');
        Schema::dropIfExists('combo');
        Schema::dropIfExists('ve');
        Schema::dropIfExists('don_hang');
        Schema::dropIfExists('phan_quyen');
        Schema::dropIfExists('nhan_vien');
        Schema::dropIfExists('voucher');
        Schema::dropIfExists('lich_su_diem');
        Schema::dropIfExists('the_hoi_vien');
        Schema::dropIfExists('khach_hang');
        Schema::dropIfExists('suat_chieu');
        Schema::dropIfExists('bang_gia');
        Schema::dropIfExists('phim');
        Schema::dropIfExists('ghe');
        Schema::dropIfExists('phong_chieu');
        Schema::dropIfExists('rap_chieu');
        Schema::dropIfExists('tham_so');
    }
};
