# CGV Cinemas — Hệ thống Quản lý & Đặt vé Xem phim (PHP Laravel 12)

Ứng dụng Web chuẩn **PHP Laravel 12 + Blade + Tailwind CSS v4**, tổ chức theo **kiến trúc 3 lớp (`PL / BLL / DAL / DTO`)** và lược đồ CSDL quan hệ chuẩn hóa cho cả hai môn **Công nghệ phần mềm** và **Phân tích thiết kế hướng đối tượng**.

## Cấu trúc thư mục chuẩn 3 lớp

- **Tầng giao tiếp (PL / GUI)**: `app/Http/Controllers/`, `resources/views/`, `resources/css/`, `resources/js/`, `routes/web.php`
- **Tầng nghiệp vụ (BLL / BUS)**: `app/Services/` (`AuthService`, `BookingService`, `OperationsService`, `CinemaAdminService`)
- **Tầng truy cập dữ liệu (DAL / DB)**: `app/Repositories/` (`PhimRepository`, `PhongGheRepository`, `SuatChieuRepository`, `DonHangVeRepository`, `KhachHangRepository`, `BangGiaKhuyenMaiRepository`)
- **Thực thể dữ liệu (DTO / Entity)**: `app/Models/` (`20` Models ánh xạ `17` bảng từ đặc tả + `tham_so`, `lich_su_diem`, `nhat_ky_soat_ve`)
- **CSDL & Dữ liệu mẫu**: `database/migrations/`, `database/seeders/CgvDatabaseSeeder.php`

## Chạy nhanh ở local (PHP 8.2+ & Node 20+)

```bash
composer install
npm install
npm run build
php artisan migrate:fresh --seed
php artisan serve
```

Mở trình duyệt tại: `http://127.0.0.1:8000`

### Chuyển sang MySQL (XAMPP / phpMyAdmin)
1. Khởi động Apache & MySQL trong XAMPP, tạo database trống `cgv_cinemas`.
2. Mở `.env`, bỏ comment cụm `DB_CONNECTION=mysql` (và comment `DB_CONNECTION=sqlite`).
3. Chạy lại `php artisan migrate:fresh --seed`.

## Tài khoản demo nhanh
- **Khách hàng**: `0909123456` / `cgv2026demo`
- **Nhân viên bán vé (POS)**: `NV01` / `cgv2026demo`
- **Quản lý rạp (Admin)**: `QL01` / `cgv2026demo`
