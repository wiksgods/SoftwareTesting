ĐỐI CHIẾU CỤC BỘ • 21/12/2026 • 2699425
PHP 8.5.1, PHPUnit 11.5.58, cấu hình testing, SQLite :memory:, mail array, không có giao dịch ngoại vi.
Dùng bản sao riêng của kho SoftwareTesting cùng composer.lock và tests/data. Đứng tại cgv-web, chuẩn bị dependencies và APP_KEY dành riêng cho thử nghiệm. Không dùng CSDL đang hoạt động.
Đặt APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, CACHE_STORE=array, QUEUE_CONNECTION=sync, SESSION_DRIVER=array, MAIL_MAILER=array, BCRYPT_ROUNDS=4. Chỉ chạy trên bản sao có dữ liệu mẫu.
1. php vendor/bin/phpunit --no-configuration tests/Unit
   third.log và local.xml ghi 56 ca gốc. 55 ca nghiệp vụ có CSDL. Một ca ExampleTest.
2. Chép IsolatedRulesTest.php vào cgv-web rồi chạy php vendor/bin/phpunit --no-configuration IsolatedRulesTest.php
   isolated.log và isolated.xml ghi 25 ca cô lập, không cộng vào số ca CI.
3. Chép ReviewTest.php vào tests/Feature. Chạy php vendor/bin/phpunit --no-configuration tests/Feature/ReviewTest.php
   review.log và review.xml có 8 ca. 5 thất bại theo quy tắc mong đợi, tương ứng 4 lỗi vì BUG-01 có hai dữ liệu thử. BUG-11 ghi hai giá liên tiếp. Với giá 0, quan sát trả về 135000 sau khi lưu -50000. Biên 9 và 31 ký tự và cặp đổi điểm đạt. Ca tuổi dùng ngày sinh cố định so với suất tạo theo ngày seed, cần cố định ngày thử 21/12/2026 để tái lập.
4. Chép measure.py vào cgv-web. Chạy python measure.py, sau đó chạy
   php -d auto_prepend_file=probe_output/bootstrap.php vendor/bin/phpunit --no-configuration tests/Unit
   Script tạo bản sao ba dịch vụ kèm bộ đếm trong probe_output. Không sửa mã ứng dụng. mapping.json lưu mã băm nguồn và dòng, counts.json lưu mỗi cặp [số lượt sai, số lượt đúng]. Với foreach, hai phần tử lần lượt là số lần thoát và vào thân vòng. Với catch, lần lượt là số lần đọc giờ thành công và có ngoại lệ. Các hướng có bộ đếm dương được tính một lần. probe.xml và probe.log là kết quả lần chạy có bộ đếm. Không cộng thêm 56 ca này vào thống kê.
   Phạm vi gồm if, elseif, foreach và catch trong ba hàm. Tách hai vế tại dòng 52, còn lại tính quyết định ghép theo kết quả chung. Không đo mọi nhánh của toán tử ba ngôi, ??, ?->, điều kiện con hay chỉ thị máy ảo. Đây là báo cáo tùy chỉnh độc lập với PCOV, không phải Xdebug. CFG #2 nhóm nhiều quyết định theo nghiệp vụ nên có số nút quyết định khác bộ đếm.
5. Chép SupplementalBsTest.php vào tests/Feature. Chạy php vendor/bin/phpunit --no-configuration tests/Feature/SupplementalBsTest.php
   supplemental_bs.log và supplemental_bs.xml ghi 26 ca bổ sung (BS-03..BS-26, BS-29 kiểm soát ứng dụng, BS-30 kiểm tra ký hiệu & aria-label). 19 đạt, 7 thất bại (BS-03, BS-06, BS-09 do BUG-CGV-04; BS-12 tự ép -1->0; BS-17 do BUG-CGV-07; BS-18, BS-23 do BUG-CGV-08). Cần cố định ngày thử 21/12/2026.
6. Chạy python nfr_live_probe.py trên bản sao có vendor & public/build (khởi chạy hai tiến trình php -S tại cổng 18081 và 18082 dùng chung SQLite).
   nfr_live_probe.json ghi kết quả BS-28 (đo 10 lượt /, /movie/PH01, /booking/SC-101/seats, /movie/PH01?partial=1 đều đạt ngưỡng <= 2.000 ms và API <= 500 ms), BS-29 (CSRF HTTP 419, không có .env hay bí mật trên Git), BS-30 (HTML thực tế đủ 4 trạng thái), và BS-31 (hai phiên giữ A1 đồng thời: 1 thành công và tạo đúng 1 vé Đã bán, 1 bị khóa DB).
