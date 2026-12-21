# TIỂU LUẬN CUỐI KỲ A.2.6 – KIỂM THỬ PHẦN MỀM CƠ BẢN (COMP1307)

## 1. Thông tin chung
- **Học phần:** COMP1307 – Kiểm thử phần mềm cơ bản (Học kỳ I, năm học 2026–2027)
- **Giảng viên hướng dẫn:** ThS. Lê Thanh Thoại
- **Nhóm:** Nhóm 05 – **HuggingFace** | Lớp `2611COMP130702` (Ca 4)
- **Đề tài (Hướng B – Tự xây dựng rồi kiểm thử):** Kiểm thử Hệ thống Quản lý và Đặt vé xem phim tại hệ thống rạp CGV (`cgv-web` v1.0.0 – PHP Laravel 12 + Blade + Tailwind CSS v4 + SQLite)
- **Kho GitHub:** https://github.com/wiksgods/SoftwareTesting

## 2. Danh sách thành viên (5 sinh viên)

| STT | Họ và tên | MSSV | Vai trò & Mảng phụ trách chính |
|:---:|:---|:---:|:---|
| 1 | Nguyễn Cao Sang | `50.01.104.133` | Nhóm trưởng · Kế hoạch, Rủi ro, Ước lượng, Quản lý lỗi & `CN1 - Tài khoản` |
| 2 | Hồ Văn Tài | `50.01.104.137` | Hộp trắng (Hàm #1, #3), PHPUnit Unit Test, Coverage & `CN4 - Admin` |
| 3 | Phùng Văn Toàn | `50.01.104.164` | Automation UI/API (Playwright POM), CI/CD, Hộp trắng (Hàm #2) & `CN3 - Đặt vé & Combo` |
| 4 | Lê Thụy Ngọc Diễm | `50.01.104.029` | Chuyển trạng thái, Tổng hợp RTM & Thực thi (`CN5 - Thanh toán & Vé`, `CN6 - Hủy vé & Hoàn tiền`) |
| 5 | Nguyễn Lê Hương Trang | `50.01.104.166` | Đặc tả, Kiểm thử tĩnh, Thăm dò, Phụ lục AI, Hoàn thiện Tiểu luận/Slide/Video & `CN2 - Tìm kiếm & Lịch chiếu` |

## 3. Cấu trúc kho lưu trữ

```text
SoftwareTesting/
├── README.md                                  # Hướng dẫn cài đặt và chạy lại toàn bộ kiểm thử
├── run-cgv-web.bat                            # Script khởi chạy nhanh ứng dụng CGV trên Windows
├── cgv-web/                                   # Mã nguồn ứng dụng PHP Laravel 12 (PL/BLL/DAL/DTO)
│   ├── app/Services/                          # 3 hàm hộp trắng: validateSchedule, calculateSummary, verifyEmailChangeOtp
│   └── tests/
│       ├── Unit/                              # 56 ca Unit Test gốc (+1 ca MC/DC đổi điểm bổ sung = 57 ca Unit CI)
│       └── Feature/                           # 72 ca Feature/Integration Test PHPUnit
├── tests/
│   ├── data/                                  # Tập dữ liệu kiểm thử CSV tách khỏi mã nguồn (EP/BVA, Decision Table)
│   ├── ui/                                    # 10 kịch bản kiểm thử UI E2E Playwright (Page Object Model)
│   └── api/                                   # 6 kịch bản kiểm thử API Playwright + Postman Collection
├── docs/                                      # Hồ sơ kiểm thử, bảng phân công, báo cáo hoàn tất
├── evidence/                                  # Minh chứng đồ án CGV (bugs/, cgv-ui/, ci-logs/, ci-screenshots/, diagrams/, kiem_tra/)
│   └── lab-swaglabs/                          # Lưu trữ riêng ảnh minh chứng bài thực hành Lab Swag Labs trước đồ án (Issues #1–#10)
└── .github/
    ├── workflows/ci.yml                       # GitHub Actions: chạy PHPUnit + đo PCOV coverage + upload artifact
    ├── workflows/ui-api-tests.yml             # GitHub Actions: chạy 16 kịch bản Playwright UI & API
    ├── ISSUE_TEMPLATE/bug_report.md           # Mẫu báo cáo lỗi chuẩn bảng 5.1.3 giáo trình COMP1307
    └── tao-nhan.sh                            # Script tạo bộ nhãn severity/priority/status
```

## 4. Yêu cầu môi trường & Hướng dẫn cài đặt từ đầu (máy mới)

- **PHP:** `>= 8.2` (khuyến nghị PHP 8.3/8.4 kèm extensions: `pdo_sqlite`, `sqlite3`, `mbstring`, `openssl`, `curl`, `fileinfo`; thêm `pcov` hoặc `xdebug` nếu đo coverage cục bộ)
- **Composer:** `>= 2.6`
- **Node.js:** `>= 20` (khuyến nghị Node 22) và **npm**

### Bước 1: Cài đặt & khởi tạo ứng dụng `cgv-web`
```bash
git clone https://github.com/wiksgods/SoftwareTesting.git
cd SoftwareTesting/cgv-web
cp .env.example .env          # Windows CMD: copy .env.example .env
composer install
php artisan key:generate
touch database/database.sqlite # Windows PowerShell: New-Item database/database.sqlite
php artisan migrate:fresh --seed
npm install
npm run build
```

### Bước 2: Chạy kiểm thử đơn vị & hồi quy (PHPUnit)
```bash
cd SoftwareTesting/cgv-web
# Chạy riêng bộ Unit Test (56 ca gốc gồm 55 ca nghiệp vụ + 1 ExampleTest; +1 ca MC/DC bổ sung = 57 ca)
php artisan test --testsuite=Unit

# Chạy toàn bộ bộ PHPUnit trên CI (Unit + 72 Feature Regression = 129 ca)
php artisan test

# Chạy kèm báo cáo độ bao phủ dòng/phương thức (cần PCOV hoặc Xdebug)
./vendor/bin/phpunit --testsuite=Unit --coverage-html=coverage-html --coverage-text
```

### Phân biệt số lượng ca kiểm thử & độ phủ dòng / nhánh quyết định
- **Số lượng ca kiểm thử (không cộng dồn chéo):**
  - **Unit Test PHPUnit (CI):** `56` ca gốc tại mốc đối chiếu `2699425` (`55` ca nghiệp vụ dùng SQLite `:memory:` + `1` `ExampleTest`); sau khi bổ sung ca MC/DC chỉ đổi cờ `redeemPoints` tại `BookingServiceWhiteBoxTest` nâng lên **`57` ca Unit**.
  - **Feature / Integration Test PHPUnit (CI):** **`72` ca** hồi quy luồng nghiệp vụ đầu–cuối.
  - **Ca cô lập bổ sung ngoài CI (`IsolatedRulesTest.php` trong gói minh chứng `5_MinhChung/kiem_tra/`):** **`25` ca** không phụ thuộc CSDL (`14` ca xét hạng thành viên theo điểm + `11` ca chuẩn hóa nhãn độ tuổi) — tách riêng, **không cộng vào tổng số ca CI**.
  - **Playwright UI/API (CI):** **`16` kịch bản** (`10` UI Page Object + `6` API).
- **Phân biệt độ phủ dòng (PCOV) và độ phủ nhánh/quyết định khảo sát:**
  - **Độ phủ dòng (Line Coverage – PCOV, chạy bộ Unit gốc 56 ca):** toàn ứng dụng `12,27%` (`1.059/8.629` dòng); riêng `BookingService` đạt `69,88%` (`464/664`), `CinemaAdminService` `14,12%` (`72/510`), `AuthService` `8,39%` (`48/572`). PCOV chỉ đo **độ phủ dòng và phương thức**, không đo độ phủ nhánh bytecode.
  - **Độ phủ hướng quyết định khảo sát (`if` / `elseif` / `foreach` / `catch` của 3 hàm hộp trắng, đo độc lập với PCOV):**
    - `CinemaAdminService::validateSchedule()`: **10/10** hướng (**100,0%**).
    - `BookingService::calculateSummary()` (CFG `fig05`: **17 nút, 25 cạnh, V(G) = 10**): **29/30** hướng (**96,7%** — còn 1 hướng chưa đi là nhánh `Sai` tại dòng 119 khi suất chiếu không có phòng chiếu).
    - `AuthService::verifyEmailChangeOtp()`: **14/14** hướng (**100,0%**).
    - Phép đo này chỉ thống kê các quyết định liệt kê trong 3 hàm, không đại diện cho toàn bộ nhánh toán tử ba ngôi (`?:`), `??`, `?->` hay nhánh bytecode.

### Bước 3: Chạy kiểm thử tự động giao diện & API (16 kịch bản Playwright)
```bash
# Terminal 1: Khởi động server ứng dụng tại http://127.0.0.1:8000
cd SoftwareTesting/cgv-web
php artisan serve --host=127.0.0.1 --port=8000

# Terminal 2: Cài đặt và chạy Playwright (UI Page Object + API)
cd SoftwareTesting/tests
npm install
npx playwright install chromium
npx playwright test
npx playwright show-report
```

### Tài khoản demo kiểm thử (dữ liệu seed tổng hợp, không dùng dữ liệu cá nhân thật)
- **Khách hàng (Gold Member):** `0909123456` / `cgv2026demo`
- **Khách hàng (VIP):** `0912888999` / `cgv2026demo`
- **Nhân viên bán vé / Hoàn vé (POS):** `NV01` / `cgv2026demo`
- **Quản lý rạp (Admin):** `QL01` / `cgv2026demo`
