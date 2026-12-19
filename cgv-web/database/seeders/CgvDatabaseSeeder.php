<?php

namespace Database\Seeders;

use App\Models\BangGia;
use App\Models\BienBanBanGiaoCa;
use App\Models\ChiTietCombo;
use App\Models\Combo;
use App\Models\DinhLuongCombo;
use App\Models\DonHang;
use App\Models\Ghe;
use App\Models\GiaoDich;
use App\Models\GiaoDichThanhToan;
use App\Models\KhachHang;
use App\Models\LichSuDiem;
use App\Models\NguyenLieu;
use App\Models\NhanVien;
use App\Models\NhatKySoatVe;
use App\Models\PhanQuyen;
use App\Models\Phim;
use App\Models\PhongChieu;
use App\Models\RapChieu;
use App\Models\SuatChieu;
use App\Models\ThamSo;
use App\Models\TheHoiVien;
use App\Models\Ve;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CgvDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Bảng THAM_SO (CNPM SE04 + toàn bộ cấu hình tính năng Web & Vận hành)
        $thamSos = [
            ['THOI_GIAN_GIU_GHE', 'Thời gian giữ ghế tạm (phút)', '10', 'Hạn giữ ghế mặc định trước khi thanh toán (Bảng 2.12)'],
            ['SO_GHE_TOI_DA', 'Số ghế tối đa mỗi đơn', '8', 'Giới hạn tối đa số ghế chọn trong 1 đơn (RB5)'],
            ['KHOANG_DON_PHONG', 'Khoảng nghỉ dọn phòng (phút)', '15', 'Khoảng cách tối thiểu giữa 2 suất cùng phòng (RB1)'],
            ['SO_PHUT_QUANG_CAO', 'Thời lượng quảng cáo đầu giờ (phút)', '10', 'Cộng thêm vào thời lượng phim khi tính giờ kết thúc'],
            ['NGUONG_GOLD', 'Ngưỡng chi tiêu hạng Gold Member (VNĐ/năm)', '4000000', 'Ngưỡng xét lên hạng Gold Member'],
            ['NGUONG_VIP', 'Ngưỡng chi tiêu hạng VIP (VNĐ/năm)', '10000000', 'Ngưỡng xét lên hạng VIP (Bảng 2.19)'],
            ['GIO_HOAN_TOI_THIEU', 'Thời gian hoàn vé tối thiểu trước giờ chiếu (giờ)', '2', 'Điều kiện thời gian cho phép hoàn vé tại quầy'],
            ['NGUONG_DUYET_HOAN', 'Ngưỡng tiền hoàn cần quản lý duyệt (VNĐ)', '500000', 'Đơn hoàn vượt ngưỡng cần quản lý rạp duyệt'],
            ['BRAND_SUBTITLE', 'Nhãn phụ thương hiệu trên header', 'CINEMAS', 'Hiển thị cạnh logo CGV ở trang khách hàng'],
            ['ACTIVE_CINEMA_ID', 'Cụm rạp mặc định đang vận hành', 'RAP01', 'Cụm rạp hiển thị mặc định cho quầy & web'],
            ['HERO_PINNED_MOVIE', 'Phim ghim đứng đầu Hero trang chủ', 'AUTO', 'Mã phim đứng vị trí Slide 01 trang chủ (AUTO = theo mã phim)'],
            ['HERO_MAX_SLIDES', 'Số slide banner tối đa trang chủ', '3', 'Số lượng phim hiển thị trên slider Hero trang chủ'],
            ['EXPLORE_HEADLINE', 'Tiêu đề mục khám phá trang chủ', 'Tối nay, xem gì?', 'Tiêu đề chính khu vực chọn phim trang chủ'],
            ['EXPLORE_SUBTITLE', 'Mô tả phụ mục khám phá trang chủ', 'Chọn phim. Chọn ghế. Tận hưởng.', 'Dòng phụ bên dưới tiêu đề khám phá'],
            ['FOOTER_TAGLINE', 'Khẩu hiệu chân trang (Footer)', 'Điện ảnh kết nối mọi cảm xúc.', 'Thông điệp hiển thị dưới footer trang khách hàng'],
            ['HOTLINE', 'Tổng đài hỗ trợ khách hàng', '1900 6017', 'Số hotline hiển thị ở footer và popup Trợ giúp'],
            ['SUPPORT_HOURS', 'Khung giờ hỗ trợ tổng đài', '08:00 – 22:00', 'Giờ làm việc tổng đài hiển thị khi bấm Trợ giúp'],
            ['PROMO_BANNER_EYEBROW', 'Dòng dẫn banner trang Ưu đãi', 'THÊM ƯU ĐÃI. THÊM TRẢI NGHIỆM.', 'Nhãn nhỏ phía trên banner trang /promotions'],
            ['PROMO_BANNER_TITLE', 'Tiêu đề banner trang Ưu đãi', 'Một tấm vé. Nhiều đặc quyền.', 'Tiêu đề lớn banner trang /promotions'],
            ['PROMO_BANNER_STAT', 'Số nổi bật banner trang Ưu đãi', '50K', 'Con số nổi bật góc phải banner /promotions'],
            ['PROMO_BANNER_SUBTITLE', 'Nhãn phụ số nổi bật trang Ưu đãi', 'DÀNH CHO HỘI VIÊN GOLD', 'Mô tả ngắn dưới con số nổi bật trang /promotions'],
            ['LOYALTY_VND_PER_POINT', 'Tỷ lệ tích điểm (VNĐ = 1 điểm)', '10000', 'Số tiền thanh toán để tích 1 điểm thưởng hội viên'],
            ['REDEEM_POINTS_COST', 'Số điểm chuẩn để đổi ưu đãi', '500', 'Số điểm trừ khi đổi nhanh hoặc dùng điểm khi đặt vé'],
            ['REDEEM_DISCOUNT_AMOUNT', 'Giá trị giảm tương ứng (VNĐ)', '50000', 'Mức giảm tương ứng khi đổi điểm trực tiếp'],
            ['ONLINE_BOOKING_ENABLED', 'Cho phép đặt vé trực tuyến', '1', 'Bật (1) hoặc Tạm bảo trì (0) luồng đặt vé online'],
            ['PAY_PAYOS_ENABLED', 'Bật cổng thanh toán VietQR (payOS)', '1', 'Hiển thị phương thức VietQR / Ngân hàng (payOS)'],
            ['PAY_WALLET_ENABLED', 'Bật ví điện tử MoMo / ZaloPay', '1', 'Hiển thị phương thức MoMo / ZaloPay khi thanh toán'],
            ['PAY_CARD_ENABLED', 'Bật thẻ ATM / Visa / Mastercard', '1', 'Hiển thị phương thức thanh toán thẻ ngân hàng/quốc tế'],
            ['AUTO_CLASSIFY_MOVIES', 'Tự phân loại phim theo ngày khởi chiếu', '0', 'Tắt (0) = dùng trạng thái thủ công; Bật (1) = tự phân loại Đang chiếu / Sắp chiếu theo ngày khởi chiếu'],
        ];
        foreach ($thamSos as [$ma, $ten, $val, $desc]) {
            ThamSo::updateOrCreate(['ma_tham_so' => $ma], [
                'ten_tham_so' => $ten,
                'gia_tri' => $val,
                'mo_ta' => $desc,
            ]);
        }

        // 2. Cụm rạp (đa khu vực: TP. Hồ Chí Minh, Hà Nội, Đà Nẵng, Cần Thơ; phụ thu/ưu đãi theo cụm rạp cho GH05)
        $raps = [
            ['RAP01', 'CGV Hùng Vương Plaza', 'TP. Hồ Chí Minh', '126 Hồng Bàng, Phường 12, Quận 5, TP.HCM', '19006017', 0],
            ['RAP02', 'CGV Crescent Mall', 'TP. Hồ Chí Minh', '101 Tôn Dật Tiên, Quận 7, TP.HCM', '19006017', 0],
            ['RAP03', 'CGV Vincom Đồng Khởi', 'TP. Hồ Chí Minh', '72 Lê Thánh Tôn, Quận 1, TP.HCM', '19006017', 10000],
            ['RAP04', 'CGV Vincom Bà Triệu', 'Hà Nội', '191 Bà Triệu, Hai Bà Trưng, Hà Nội', '19006017', 0],
            ['RAP05', 'CGV Vĩnh Trung Plaza', 'Đà Nẵng', '255-257 Hùng Vương, Thanh Khê, Đà Nẵng', '19006017', -10000],
            ['RAP06', 'CGV Sense City Cần Thơ', 'Cần Thơ', '01 Đại lộ Hòa Bình, Ninh Kiều, Cần Thơ', '19006017', 0],
        ];
        foreach ($raps as [$id, $ten, $city, $addr, $phone, $cinemaSurcharge]) {
            RapChieu::updateOrCreate(['ma_rap' => $id], [
                'ten_rap' => $ten,
                'thanh_pho' => $city,
                'dia_chi' => $addr,
                'so_dien_thoai' => $phone,
                'phu_thu_rap' => $cinemaSurcharge,
            ]);
        }

        $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
        $today = $nowVn->copy()->startOfDay();
        $tomorrow = $today->copy()->addDay();
        $dayAfter = $today->copy()->addDays(2);
        $yesterday = $today->copy()->subDay();

        // 3. Phòng chiếu & Sơ đồ ghế (đầy đủ 6 cụm rạp với kích thước sơ đồ khác nhau cho RP03)
        $rooms = [
            ['P01', 'RAP01', 'Phòng 01', '2D', 10, 12, 'Hoạt động', []],
            ['P02', 'RAP01', 'Phòng 02', '3D', 9, 10, 'Hoạt động', []],
            ['P03', 'RAP01', 'Phòng 03', 'IMAX', 10, 12, 'Hoạt động', ['E3']],
            ['P04', 'RAP01', 'Phòng 04', '4DX', 8, 10, 'Bảo trì ghế E3', ['E3']],
            ['P05', 'RAP02', 'Phòng 05 · Crescent', '2D', 8, 10, 'Hoạt động', []],
            ['P06', 'RAP02', 'Phòng 06 · Crescent IMAX', 'IMAX', 8, 10, 'Hoạt động', []],
            ['P07', 'RAP03', 'Phòng 07 · Đồng Khởi', '2D', 8, 10, 'Hoạt động', []],
            ['P08', 'RAP03', 'Phòng 08 · Đồng Khởi 3D', '3D', 8, 10, 'Hoạt động', []],
            ['P09', 'RAP04', 'Phòng 09 · Bà Triệu 2D', '2D', 9, 11, 'Hoạt động', []],
            ['P10', 'RAP05', 'Phòng 10 · Vĩnh Trung 2D', '2D', 7, 9, 'Hoạt động', []],
            ['P11', 'RAP01', 'Phòng 11 · Hùng Vương Gold', '2D', 6, 8, 'Hoạt động', []],
            ['P12', 'RAP06', 'Phòng 12 · Sense City', '2D', 6, 8, 'Hoạt động', []],
        ];
        $letters = 'ABCDEFGHIJ';
        foreach ($rooms as [$maPhong, $maRap, $tenPhong, $dinhDang, $rows, $cols, $status, $maint]) {
            PhongChieu::updateOrCreate(['ma_phong' => $maPhong], [
                'ma_rap' => $maRap,
                'ten_phong' => $tenPhong,
                'dinh_dang_phong' => $dinhDang,
                'so_hang' => $rows,
                'so_cot' => $cols,
                'so_ghe' => $rows * $cols,
                'trang_thai' => $status,
            ]);

            for ($r = 0; $r < $rows; $r++) {
                $rowChar = $letters[$r];
                $loaiGhe = 'Thường';
                if ($r === 2 || $r === 3) {
                    $loaiGhe = 'VIP';
                } elseif ($r === 4) {
                    $loaiGhe = 'Sweetbox';
                }
                for ($c = 1; $c <= $cols; $c++) {
                    $code = $rowChar.$c;
                    $maGhe = $maPhong.'-'.$code;
                    Ghe::updateOrCreate(['ma_ghe' => $maGhe], [
                        'ma_phong' => $maPhong,
                        'hang_ghe' => $rowChar,
                        'so_thu_tu' => $c,
                        'loai_ghe' => $loaiGhe,
                        'trang_thai' => in_array($code, $maint, true) ? 'Bảo trì' : 'Hoạt động',
                    ]);
                }
            }
        }

        // 4. Phim (chuẩn nhãn Luật Điện ảnh 2022: P, K, T13, T16, T18, C; hỗ trợ video hero MP4 nội bộ)
        $defaultVideoRel = 'videos/ph01-gatto-1080p.mp4';
        $hasDefaultVideo = is_file(public_path($defaultVideoRel));
        $movies = [
            [
                'ma_phim' => 'PH01',
                'ten_phim' => 'Lật Mặt 8',
                'tagline' => 'Khi gia đình là điều không thể đánh mất.',
                'tom_tat' => 'Câu chuyện gia đình nhiều thế hệ đối diện biến cố bất ngờ và hành trình tìm lại sự gắn kết.',
                'the_loai' => 'Tâm lý, Hành động',
                'thoi_luong' => 132,
                'nhan_do_tuoi' => 'T16',
                'ngon_ngu' => 'Tiếng Việt · Phụ đề Tiếng Anh',
                'ngay_khoi_chieu' => $today->copy()->subDays(10)->toDateString(),
                'dao_dien' => 'Lý Hải',
                'dien_vien' => 'Quốc Cường, Minh Khuê, Võ Thành Tâm',
                'dinh_dang_ho_tro' => ['2D Phụ đề', '3D', 'IMAX', '4DX'],
                'poster' => '/images/lat-mat-8-poster.jpg',
                'hero' => '/images/lat-mat-8-hero.jpg',
                'trailer_duration' => '02:15',
                'trailer_url' => $hasDefaultVideo ? '/'.$defaultVideoRel : null,
                'hero_media_mode' => $hasDefaultVideo ? 'video' : 'image',
                'trang_thai' => 'Đang chiếu',
            ],
            [
                'ma_phim' => 'PH02',
                'ten_phim' => 'Kung Fu Panda 4',
                'tagline' => 'Hành trình tìm kiếm Chiến Binh Rồng kế nhiệm.',
                'tom_tat' => 'Po phải đối mặt với Tắc Kè Hoa đầy mưu mô trong lúc tìm kiếm người kế vị danh hiệu Thần Long Đại Hiệp.',
                'the_loai' => 'Hoạt hình, Gia đình',
                'thoi_luong' => 94,
                'nhan_do_tuoi' => 'P',
                'ngon_ngu' => 'Tiếng Anh · Lồng tiếng / Phụ đề Việt',
                'ngay_khoi_chieu' => $today->copy()->subDays(15)->toDateString(),
                'dao_dien' => 'Mike Mitchell',
                'dien_vien' => 'Jack Black, Awkwafina, Viola Davis',
                'dinh_dang_ho_tro' => ['2D Phụ đề', '3D'],
                'poster' => '/images/kung-fu-panda-4.jpg',
                'hero' => '/images/kung-fu-panda-4.jpg',
                'trailer_url' => null,
                'trailer_duration' => '01:58',
                'hero_media_mode' => 'image',
                'trang_thai' => 'Đang chiếu',
            ],
            [
                'ma_phim' => 'PH03',
                'ten_phim' => 'Dune: Phần Hai',
                'tagline' => 'Định mệnh của hành tinh cát Arrakis.',
                'tom_tat' => 'Paul Atreides liên minh với người Fremen để trả thù những kẻ đã hủy hoại gia tộc mình giữa sa mạc khắc nghiệt.',
                'the_loai' => 'Khoa học viễn tưởng',
                'thoi_luong' => 166,
                'nhan_do_tuoi' => 'T13',
                'ngon_ngu' => 'Tiếng Anh · Phụ đề Tiếng Việt',
                'ngay_khoi_chieu' => $today->copy()->subDays(22)->toDateString(),
                'dao_dien' => 'Denis Villeneuve',
                'dien_vien' => 'Timothée Chalamet, Zendaya, Rebecca Ferguson',
                'dinh_dang_ho_tro' => ['IMAX', '4DX', '2D Phụ đề'],
                'poster' => '/images/dune-poster.jpg',
                'hero' => '/images/dune-poster.jpg',
                'trailer_url' => null,
                'trailer_duration' => '02:44',
                'hero_media_mode' => 'image',
                'trang_thai' => 'Đang chiếu',
            ],
            [
                'ma_phim' => 'PH04',
                'ten_phim' => 'Địa Đạo: Mặt Trời Trong Bóng Tối',
                'tagline' => 'Bản hùng ca dưới lòng đất thép Củ Chi.',
                'tom_tat' => 'Bộ phim chiến tranh tái hiện tinh thần quả cảm của đội du kích Củ Chi trong những năm tháng gian khổ.',
                'the_loai' => 'Tâm lý, Hành động',
                'thoi_luong' => 128,
                'nhan_do_tuoi' => 'T16',
                'ngon_ngu' => 'Tiếng Việt · Phụ đề Tiếng Anh',
                'ngay_khoi_chieu' => $today->copy()->addDays(7)->toDateString(),
                'dao_dien' => 'Bùi Thạc Chuyên',
                'dien_vien' => 'Thái Hòa, Quang Tuấn, Hồ Thu Anh',
                'dinh_dang_ho_tro' => ['2D Phụ đề', 'IMAX'],
                'poster' => '/images/lat-mat-8-hero.jpg',
                'hero' => '/images/lat-mat-8-hero.jpg',
                'trailer_url' => null,
                'trailer_duration' => '02:05',
                'trang_thai' => 'Sắp chiếu',
            ],
            [
                'ma_phim' => 'PH05',
                'ten_phim' => 'Thám Tử Lừng Danh Conan 28',
                'tagline' => 'Dư ảnh của Độc Nhãn.',
                'tom_tat' => 'Vụ án bí ẩn mới tại vùng núi tuyết Nagano kéo Conan và Sở Cảnh sát vào cuộc truy tìm hung thủ.',
                'the_loai' => 'Hoạt hình, Gia đình',
                'thoi_luong' => 110,
                'nhan_do_tuoi' => 'K',
                'ngon_ngu' => 'Tiếng Nhật · Phụ đề Tiếng Việt',
                'ngay_khoi_chieu' => $today->copy()->addDays(14)->toDateString(),
                'dao_dien' => 'Katsuya Shigehara',
                'dien_vien' => 'Minami Takayama, Wakana Yamazaki',
                'dinh_dang_ho_tro' => ['2D Phụ đề'],
                'poster' => '/images/kung-fu-panda-4.jpg',
                'hero' => '/images/kung-fu-panda-4.jpg',
                'trailer_url' => null,
                'trailer_duration' => '',
                'trang_thai' => 'Sắp chiếu',
            ],
        ];
        foreach ($movies as $mv) {
            Phim::updateOrCreate(['ma_phim' => $mv['ma_phim']], $mv);
        }

        // 5. Bảng giá vé (mở rộng đầy đủ 2D/3D/IMAX/4DX và loại ghế để tra động theo RB2)
        $pricing = [
            ['BG01', 'Thường', '2D', 'Ngày thường', 'Trước 17:00', 75000],
            ['BG02', 'VIP', '2D', 'Cuối tuần', 'Sau 17:00', 110000],
            ['BG03', 'VIP', 'IMAX', 'Cuối tuần', 'Sau 17:00', 135000],
            ['BG04', 'Sweetbox', '4DX', 'Ngày lễ', 'Cả ngày', 185000],
            ['BG05', 'Thường', 'IMAX', 'Cuối tuần', 'Sau 17:00', 120000],
            ['BG06', 'Sweetbox', 'IMAX', 'Cuối tuần', 'Sau 17:00', 155000],
            ['BG07', 'Thường', '2D', 'Cuối tuần', 'Sau 17:00', 95000],
            ['BG08', 'Sweetbox', '2D', 'Cuối tuần', 'Sau 17:00', 125000],
            ['BG09', 'Thường', '3D', 'Cuối tuần', 'Sau 17:00', 110000],
            ['BG10', 'VIP', '3D', 'Cuối tuần', 'Sau 17:00', 125000],
            ['BG11', 'Thường', '4DX', 'Cuối tuần', 'Sau 17:00', 155000],
            ['BG12', 'VIP', '4DX', 'Cuối tuần', 'Sau 17:00', 175000],
        ];
        foreach ($pricing as [$id, $seatType, $fmt, $dayType, $slot, $price]) {
            BangGia::updateOrCreate(['ma_bang_gia' => $id], [
                'loai_ghe' => $seatType,
                'dinh_dang' => $fmt,
                'loai_ngay' => $dayType,
                'khung_gio' => $slot,
                'gia_co_ban' => $price,
            ]);
        }

        // 6. Khách hàng & Thẻ hội viên & Lịch sử điểm
        $members = [
            ['KH01', 'Nguyễn Minh Anh', '0909123456', 'minhanh@gmail.com', '2004-08-15', 'CGV-HV-009182', 'Gold Member', 1450, 8200000, 10000000],
            ['KH02', 'Trần Quốc Bảo', '0912888999', 'quocbao@gmail.com', '1996-03-12', 'CGV-HV-004120', 'VIP', 3820, 14500000, 10000000],
            ['KH03', 'Lê Thu Thảo', '0987654321', 'thuthao@gmail.com', '2007-10-21', 'CGV-HV-011502', 'Member', 240, 2100000, 10000000],
        ];
        $pwKhach = Hash::make('cgv2026demo');
        foreach ($members as [$maKh, $hoTen, $sdt, $email, $dob, $maThe, $hang, $diem, $chiTieu, $nguong]) {
            KhachHang::updateOrCreate(['ma_kh' => $maKh], [
                'ho_ten' => $hoTen,
                'so_dien_thoai' => $sdt,
                'email' => $email,
                'ngay_sinh' => $dob,
                'mat_khau_bam' => $pwKhach,
                'trang_thai' => 'Đã kích hoạt',
                'email_verified_at' => now(),
            ]);
            TheHoiVien::updateOrCreate(['ma_the' => $maThe], [
                'ma_kh' => $maKh,
                'hang_the' => $hang,
                'diem_tich_luy' => $diem,
                'tong_chi_tieu_nam' => $chiTieu,
                'nguong_vip' => $nguong,
                'trang_thai' => 'Hoạt động',
            ]);
        }

        if (LichSuDiem::count() === 0) {
            LichSuDiem::insert([
                ['ma_the' => 'CGV-HV-009182', 'ngay_giao_dich' => '30/11', 'tieu_de' => 'Tích điểm đặt vé', 'diem_thay_doi' => 30, 'het_han' => '31/12/2027'],
                ['ma_the' => 'CGV-HV-009182', 'ngay_giao_dich' => '15/10', 'tieu_de' => 'Tích điểm đặt vé', 'diem_thay_doi' => 24, 'het_han' => '31/12/2027'],
                ['ma_the' => 'CGV-HV-009182', 'ngay_giao_dich' => '02/10', 'tieu_de' => 'Đổi voucher 50K', 'diem_thay_doi' => -500, 'het_han' => '30/11/2026'],
            ]);
        }

        // 7. Nhân viên & Phân quyền
        $staff = [
            ['NV01', 'RAP01', 'Trần Hùng', 'Nhân viên bán vé', 'Ca tối', 'NV01', 'nv01@cgv.vn', ['BAN_VE_HOAN_VE', 'TRA_CUU_HOI_VIEN']],
            ['NV02', 'RAP01', 'Lê Hoàng', 'Nhân viên soát vé', 'Ca tối', 'NV02', 'nv02@cgv.vn', ['TRA_CUU_HOI_VIEN', 'SOAT_VE']],
            ['NV03', 'RAP01', 'Nguyễn Lan', 'Kế toán rạp', 'Hành chính', 'NV03', 'nv03@cgv.vn', ['BAN_VE_HOAN_VE', 'TRA_CUU_HOI_VIEN', 'LICH_CHIEU_DOI_SOAT']],
            ['QL01', 'RAP01', 'Phạm Tuấn', 'Quản lý rạp', 'Ca tối', 'QL01', 'ql01@cgv.vn', ['BAN_VE_HOAN_VE', 'TRA_CUU_HOI_VIEN', 'LICH_CHIEU_DOI_SOAT', 'QUAN_LY_RAP']],
        ];
        $pwNv = Hash::make('cgv2026demo');
        foreach ($staff as [$maNv, $maRap, $hoTen, $chucVu, $ca, $user, $email, $perms]) {
            NhanVien::updateOrCreate(['ma_nv' => $maNv], [
                'ma_rap' => $maRap,
                'ho_ten' => $hoTen,
                'chuc_vu' => $chucVu,
                'ca_lam_viec' => $ca,
                'ten_dang_nhap' => $user,
                'email' => $email,
                'mat_khau_bam' => $pwNv,
                'trang_thai' => 'Hoạt động',
            ]);
            PhanQuyen::where('ma_nv', $maNv)->delete();
            foreach ($perms as $p) {
                PhanQuyen::create(['ma_nv' => $maNv, 'ma_quyen' => $p]);
            }
        }

        // 8. Combo & Voucher
        $combos = [
            ['CB01', 'My Combo', '1 bắp lớn + 1 nước', 89000, '/images/combo-my.jpg', 'Đang bán'],
            ['CB02', 'CGV Couple', '1 bắp lớn + 2 nước', 119000, '/images/combo-couple.jpg', 'Đang bán'],
            ['CB03', 'Family Combo', '2 bắp lớn + 4 nước', 219000, '/images/combo-family.jpg', 'Đang bán'],
            ['CB04', 'Bắp Phô Mai L', '1 hộp bắp lớn phô mai', 69000, '/images/popcorn-cheese.jpg', 'Đang bán'],
        ];
        foreach ($combos as [$id, $ten, $mota, $gia, $img, $st]) {
            Combo::updateOrCreate(['ma_combo' => $id], [
                'ten_combo' => $ten,
                'mo_ta' => $mota,
                'don_gia' => $gia,
                'hinh_anh' => $img,
                'trang_thai' => $st,
            ]);
        }

        $vouchers = [
            [
                'ma_voucher' => 'CGV-VIP-80K',
                'tieu_de' => 'ĐẶC QUYỀN HỘI VIÊN VIP',
                'badge' => 'VIP ONLY',
                'hang_yeu_cau' => 'VIP',
                'hien_thi_giam' => '80.000 đ',
                'loai_giam' => 'fixed',
                'gia_tri_giam' => 80000,
                'don_toi_thieu' => 200000,
                'han_su_dung' => $today->copy()->addDays(45)->toDateString(),
                'so_luot_con_lai' => 8,
                'quy_tac' => [
                    'Chỉ dành riêng cho tài khoản hội viên hạng VIP (từ 10.000.000 đ chi tiêu/năm).',
                    'Giảm 80.000 đ cho đơn vé từ 200.000 đ trên mọi định dạng 2D, 3D, IMAX, 4DX.',
                    'Không lưu và không áp dụng được trên tài khoản Member thường, U22 hoặc Gold Member.',
                ],
                'trang_thai' => 'Còn hiệu lực',
                'da_luu' => false,
            ],
            [
                'ma_voucher' => 'CGV-GOLD-50K',
                'tieu_de' => 'GOLD MEMBER',
                'badge' => 'GOLD MEMBER',
                'hang_yeu_cau' => 'GOLD',
                'hien_thi_giam' => '50.000 đ',
                'loai_giam' => 'fixed',
                'gia_tri_giam' => 50000,
                'don_toi_thieu' => 200000,
                'han_su_dung' => $today->copy()->addDays(45)->toDateString(),
                'so_luot_con_lai' => 5,
                'quy_tac' => [
                    'Giảm 50.000 đ cho đơn vé từ 200.000 đ (dành cho Gold Member / VIP).',
                    'Áp dụng trực tuyến và tại quầy: 2D, 3D, IMAX, 4DX.',
                    'Thời gian áp dụng: 01/11 – 31/12/2026.',
                    'Không cộng dồn với voucher hoặc ưu đãi U22 khác.',
                ],
                'trang_thai' => 'Còn hiệu lực',
                'da_luu' => true,
            ],
            [
                'ma_voucher' => 'U22-WED-20',
                'tieu_de' => 'THỨ TƯ VUI VẺ · U22',
                'badge' => 'THỨ TƯ VUI VẺ · U22',
                'hang_yeu_cau' => 'U22',
                'hien_thi_giam' => '20%',
                'loai_giam' => 'percent',
                'gia_tri_giam' => 20,
                'don_toi_thieu' => 90000,
                'han_su_dung' => $today->copy()->addDays(45)->toDateString(),
                'so_luot_con_lai' => 10,
                'quy_tac' => [
                    'Giảm 20% giá vé cho thành viên U22 vào thứ Tư hàng tuần.',
                    'Áp dụng cho ghế Thường và VIP định dạng 2D.',
                ],
                'trang_thai' => 'Còn hiệu lực',
                'da_luu' => false,
            ],
            [
                'ma_voucher' => 'IMAX-COMBO-30',
                'tieu_de' => 'IMAX + MY COMBO',
                'badge' => 'IMAX + MY COMBO',
                'hang_yeu_cau' => 'ALL',
                'hien_thi_giam' => '30.000 đ',
                'loai_giam' => 'fixed',
                'gia_tri_giam' => 30000,
                'don_toi_thieu' => 150000,
                'han_su_dung' => $today->copy()->addDays(3)->toDateString(),
                'so_luot_con_lai' => 3,
                'quy_tac' => [
                    'Giảm 30.000 đ khi đặt vé IMAX kèm My Combo hoặc CGV Couple (mọi thành viên).',
                    'Áp dụng tại CGV Hùng Vương Plaza và các cụm rạp IMAX.',
                ],
                'trang_thai' => 'Còn hiệu lực',
                'da_luu' => false,
            ],
            [
                'ma_voucher' => 'OLD-EXP-20',
                'tieu_de' => 'ƯU ĐÃI CŨ HẾT HẠN',
                'badge' => 'HẾT HẠN',
                'hang_yeu_cau' => 'ALL',
                'hien_thi_giam' => '20%',
                'loai_giam' => 'percent',
                'gia_tri_giam' => 20,
                'don_toi_thieu' => 50000,
                'han_su_dung' => $yesterday->toDateString(),
                'so_luot_con_lai' => 0,
                'quy_tac' => [
                    'Chương trình đã kết thúc vào '.$yesterday->format('d/m/Y').'.',
                ],
                'trang_thai' => 'Hết hạn',
                'da_luu' => false,
            ],
        ];
        foreach ($vouchers as $v) {
            Voucher::updateOrCreate(['ma_voucher' => $v['ma_voucher']], $v);
        }

        // Lưu mẫu voucher riêng theo từng tài khoản (không dùng chung da_luu giữa các tài khoản)
        DB::table('khach_hang_voucher')->updateOrInsert(
            ['ma_kh' => 'KH01', 'ma_voucher' => 'CGV-GOLD-50K'],
            ['created_at' => now(), 'updated_at' => now()]
        );

        // 9. Suất chiếu & Vé (sinh suất theo ngày thực Việt Nam, trải đều 3 rạp, có suất đã qua giờ & suất hết ghế)
        $tomorrowStr = $tomorrow->toDateString();
        $dayAfterStr = $dayAfter->toDateString();
        $tenDaysStr = $today->copy()->addDays(10)->toDateString();
        $yesterdayStr = $yesterday->toDateString();
        $todayOpenHour = min(23, $nowVn->copy()->addHours(2)->hour);
        $todayOpenStart = $nowVn->hour < 21
            ? $today->copy()->setTime($todayOpenHour, 0, 0)
            : $tomorrow->copy()->setTime(10, 30, 0);
        $pastShowStart = $nowVn->hour >= 2
            ? $nowVn->copy()->subHours(2)->startOfMinute()
            : ($nowVn->gt($today->copy()->startOfDay())
                ? $today->copy()->startOfDay()
                : $yesterday->copy()->setTime(19, 0, 0));

        $showtimes = [
            // Suất chuẩn P03 IMAX ngày mai (luôn mở bán để đặt & test RB1)
            ['SC-101', 'PH01', 'P03', 'BG03', $tomorrowStr, "{$tomorrowStr} 19:45:00", "{$tomorrowStr} 21:57:00", 'IMAX', 135000, ['B3', 'B4', 'C5', 'C6', 'D2'], 'Mở bán', false],
            ['SC-102', 'PH01', 'P01', 'BG07', $tomorrowStr, "{$tomorrowStr} 16:30:00", "{$tomorrowStr} 18:42:00", '2D Phụ đề', 95000, ['B2', 'C4', 'C5'], 'Mở bán', false],
            ['SC-103', 'PH01', 'P04', 'BG12', $tomorrowStr, "{$tomorrowStr} 22:30:00", "{$dayAfterStr} 00:42:00", '4DX', 165000, ['C3', 'C4', 'D4'], 'Mở bán', false],
            ['SC-104', 'PH01', 'P01', 'BG07', $tomorrowStr, "{$tomorrowStr} 21:15:00", "{$tomorrowStr} 23:27:00", '2D Phụ đề', 95000, ['C3', 'C4'], 'Mở bán', false],
            // Suất hôm nay còn mở bán (hoặc sáng mai nếu đã khuya)
            ['SC-105', 'PH01', 'P01', 'BG07', $todayOpenStart->toDateString(), $todayOpenStart->format('Y-m-d H:i:s'), $todayOpenStart->copy()->addMinutes(142)->format('Y-m-d H:i:s'), '2D Phụ đề', 95000, ['A1', 'A2'], 'Mở bán', false],
            // Suất đã qua giờ chiếu hôm nay/hôm qua (PH05)
            ['SC-199', 'PH01', 'P01', 'BG07', $pastShowStart->toDateString(), $pastShowStart->format('Y-m-d H:i:s'), $pastShowStart->copy()->addMinutes(142)->format('Y-m-d H:i:s'), '2D Phụ đề', 95000, ['B1', 'B2'], 'Mở bán', false],
            ['SC-198', 'PH02', 'P02', 'BG09', $yesterdayStr, "{$yesterdayStr} 20:00:00", "{$yesterdayStr} 21:44:00", '3D', 110000, ['C1'], 'Mở bán', false],
            // Suất hết ghế 0/90 tại RAP01 (PH05)
            ['SC-190', 'PH01', 'P02', 'BG09', $tomorrowStr, "{$tomorrowStr} 14:30:00", "{$tomorrowStr} 16:52:00", '3D', 110000, [], 'Mở bán', true],

            // Kung Fu Panda 4 & Dune tại RAP01
            ['SC-201', 'PH02', 'P02', 'BG09', $tomorrowStr, "{$tomorrowStr} 17:00:00", "{$tomorrowStr} 18:34:00", '2D Phụ đề', 90000, ['B5', 'B6'], 'Mở bán', false],
            ['SC-202', 'PH02', 'P02', 'BG09', $tomorrowStr, "{$tomorrowStr} 19:00:00", "{$tomorrowStr} 20:34:00", '3D', 110000, ['B5', 'B6', 'C4'], 'Mở bán', false],
            ['SC-203', 'PH02', 'P07', 'BG07', $dayAfterStr, "{$dayAfterStr} 20:10:00", "{$dayAfterStr} 21:44:00", '2D Phụ đề', 95000, ['C2'], 'Mở bán', false],
            ['SC-301', 'PH03', 'P03', 'BG03', $dayAfterStr, "{$dayAfterStr} 19:00:00", "{$dayAfterStr} 21:46:00", 'IMAX', 150000, ['C4', 'C5', 'D3'], 'Mở bán', false],
            ['SC-302', 'PH03', 'P04', 'BG12', $tomorrowStr, "{$tomorrowStr} 20:00:00", "{$tomorrowStr} 22:46:00", '4DX', 165000, ['B4', 'B5', 'D5'], 'Mở bán', false],

            // Suất chiếu tại RAP02 (CGV Crescent Mall) & RAP03 (CGV Vincom Đồng Khởi)
            ['SC-501', 'PH01', 'P05', 'BG07', $dayAfterStr, "{$dayAfterStr} 19:00:00", "{$dayAfterStr} 21:22:00", '2D Phụ đề', 95000, ['C1', 'C2'], 'Mở bán', false],
            ['SC-502', 'PH02', 'P05', 'BG07', $tomorrowStr, "{$tomorrowStr} 18:15:00", "{$tomorrowStr} 19:59:00", '2D Phụ đề', 95000, ['D1'], 'Mở bán', false],
            ['SC-601', 'PH03', 'P06', 'BG03', $tomorrowStr, "{$tomorrowStr} 20:15:00", "{$tomorrowStr} 23:11:00", 'IMAX', 150000, ['D3', 'D4'], 'Mở bán', false],
            ['SC-701', 'PH03', 'P07', 'BG07', $tomorrowStr, "{$tomorrowStr} 16:00:00", "{$tomorrowStr} 18:56:00", '2D Phụ đề', 95000, ['B3'], 'Mở bán', false],
            ['SC-801', 'PH01', 'P08', 'BG09', $tomorrowStr, "{$tomorrowStr} 20:45:00", "{$tomorrowStr} 23:07:00", '3D', 110000, ['E1', 'E2'], 'Mở bán', false],
            // Hai suất cùng giờ 19:30 ngày mai cho cùng phim PH02 tại hai rạp khác nhau (RAP01 P11 6x8 vs RAP03 P07 8x10)
            ['SC-111', 'PH02', 'P11', 'BG07', $tomorrowStr, "{$tomorrowStr} 19:30:00", "{$tomorrowStr} 21:14:00", '2D Phụ đề', 95000, ['B2', 'C3'], 'Mở bán', false],
            ['SC-702', 'PH02', 'P07', 'BG07', $tomorrowStr, "{$tomorrowStr} 19:30:00", "{$tomorrowStr} 21:14:00", '2D Lồng tiếng', 95000, ['B4'], 'Mở bán', false],
            ['SC-703', 'PH02', 'P05', 'BG07', $tomorrowStr, "{$tomorrowStr} 20:30:00", "{$tomorrowStr} 22:14:00", '2D Lồng tiếng', 95000, ['C4'], 'Mở bán', false],
            // Suất tại các khu vực Hà Nội, Đà Nẵng, Cần Thơ (RP01)
            ['SC-901', 'PH01', 'P09', 'BG07', $tomorrowStr, "{$tomorrowStr} 19:30:00", "{$tomorrowStr} 21:52:00", '2D Phụ đề', 95000, ['B3'], 'Mở bán', false],
            ['SC-902', 'PH01', 'P09', 'BG07', $todayOpenStart->toDateString(), $todayOpenStart->format('Y-m-d H:i:s'), $todayOpenStart->copy()->addMinutes(142)->format('Y-m-d H:i:s'), '2D Phụ đề', 95000, ['A1'], 'Mở bán', false],
            ['SC-951', 'PH02', 'P10', 'BG07', $tomorrowStr, "{$tomorrowStr} 19:30:00", "{$tomorrowStr} 21:14:00", '2D Lồng tiếng', 95000, ['C2'], 'Mở bán', false],
            ['SC-961', 'PH01', 'P12', 'BG07', $tomorrowStr, "{$tomorrowStr} 19:30:00", "{$tomorrowStr} 21:52:00", '2D Phụ đề', 95000, ['B1'], 'Mở bán', false],
            // Suất mở bán xa hơn dải 7 ngày (+10 ngày) cho kịch bản NG06 "Xem lịch khác"
            ['SC-110', 'PH01', 'P03', 'BG03', $tenDaysStr, "{$tenDaysStr} 19:30:00", "{$tenDaysStr} 21:42:00", 'IMAX', 135000, ['C4'], 'Mở bán', false],
        ];
        foreach ($showtimes as [$maSuat, $maPhim, $maPhong, $maBg, $ngay, $batDau, $ketThuc, $fmt, $gia, $soldCodes, $trangThaiSuat, $forceSoldOut]) {
            SuatChieu::updateOrCreate(['ma_suat' => $maSuat], [
                'ma_phim' => $maPhim,
                'ma_phong' => $maPhong,
                'ma_bang_gia' => $maBg,
                'ngay_chieu' => $ngay,
                'bat_dau' => $batDau,
                'ket_thuc' => $ketThuc,
                'dinh_dang_chieu' => $fmt,
                'gia_co_ban' => $gia,
                'trang_thai' => $trangThaiSuat,
            ]);

            if (Ve::where('ma_suat', $maSuat)->count() === 0) {
                $seats = Ghe::where('ma_phong', $maPhong)->get();
                $rows = [];
                foreach ($seats as $seat) {
                    $code = $seat->hang_ghe.$seat->so_thu_tu;
                    $isSold = $forceSoldOut || in_array($code, $soldCodes, true);
                    $maVe = $maSuat.'-'.$code;
                    $rows[] = [
                        'ma_ve' => $maVe,
                        'ma_suat' => $maSuat,
                        'ma_ghe' => $seat->ma_ghe,
                        'ma_bang_gia' => $maBg,
                        'ma_don' => null,
                        'ma_nv_soat' => null,
                        'trang_thai' => $isSold ? 'Đã bán' : 'Trống',
                        'gia_ban' => $gia,
                        'ma_qr' => $isSold ? 'QR-'.$maVe : null,
                        'thoi_gian_giu_cho' => null,
                        'thoi_gian_checkin' => null,
                    ];
                }
                foreach (array_chunk($rows, 60) as $chunk) {
                    Ve::insert($chunk);
                }
            }
        }

        // 10. Đơn hàng mẫu (khớp UI Vé của tôi + Hoàn vé + Soát vé)
        if (DonHang::count() === 0) {
            DonHang::create([
                'ma_don' => 'DH20261130-01',
                'ma_kh' => 'KH01',
                'ma_nv' => null,
                'ma_voucher' => 'CGV-GOLD-50K',
                'kenh_ban' => 'Trực tuyến',
                'thoi_gian_tao' => '2026-11-30 18:10:00',
                'tong_tien_ve' => 270000,
                'tong_tien_combo' => 89000,
                'tien_giam_gia' => 50000,
                'tong_thanh_toan' => 309000,
                'phuong_thuc' => 'MoMo / ZaloPay',
                'ma_suat' => 'SC-101',
                'ma_ve_hien_thi' => 'VE-88412',
                'ma_fb_hien_thi' => '#FB019',
                'ghe_tom_tat' => 'D4, D5',
                'hang_ghe_label' => 'GHẾ VIP',
                'combo_tom_tat' => '1 × My Combo',
                'so_luong_combo' => 1,
                'ten_nguoi_giu' => 'Nguyễn Minh Anh',
                'nam_sinh_nguoi_giu' => 2004,
                'trang_thai' => 'Đã thanh toán',
            ]);

            foreach (['D4', 'D5'] as $idx => $seatCode) {
                Ve::where('ma_suat', 'SC-101')
                    ->where('ma_ghe', 'P03-'.$seatCode)
                    ->update([
                        'ma_don' => 'DH20261130-01',
                        'trang_thai' => 'Đã bán',
                        'gia_ban' => 135000,
                        'ma_qr' => $idx === 0 ? 'VE-88412' : 'VE-88412-'.$seatCode,
                    ]);
            }

            ChiTietCombo::create([
                'ma_don' => 'DH20261130-01',
                'ma_combo' => 'CB01',
                'so_luong' => 1,
                'don_gia' => 89000,
                'thanh_tien' => 89000,
            ]);

            GiaoDichThanhToan::create([
                'ma_giao_dich' => 'GD-20261130-9012',
                'ma_don' => 'DH20261130-01',
                'loai_giao_dich' => 'Thanh toán',
                'phuong_thuc' => 'MoMo / ZaloPay',
                'so_tien' => 309000,
                'thoi_gian' => '2026-11-30 18:12:00',
                'ma_tham_chieu' => 'MOMO-REF-88412',
                'trang_thai' => 'Thành công',
            ]);
            GiaoDich::firstOrCreate(['ma_giao_dich' => 'GD-20261130-9012'], [
                'ma_don' => 'DH20261130-01',
                'pham_vi' => GiaoDich::SCOPE_ORDER,
                'loai_giao_dich' => GiaoDich::TYPE_PAYMENT,
                'phuong_thuc' => 'MoMo / ZaloPay',
                'so_tien' => 309000,
                'ma_tham_chieu' => 'MOMO-REF-88412',
                'trang_thai' => 'Thành công',
                'thoi_gian' => '2026-11-30 18:12:00',
            ]);

            DonHang::create([
                'ma_don' => 'DH20261015-08',
                'ma_kh' => 'KH01',
                'kenh_ban' => 'Trực tuyến',
                'thoi_gian_tao' => '2026-10-15 19:15:00',
                'tong_tien_ve' => 240000,
                'tong_tien_combo' => 0,
                'tien_giam_gia' => 0,
                'tong_thanh_toan' => 240000,
                'phuong_thuc' => 'VNPAY-QR',
                'ma_suat' => 'SC-301',
                'ma_ve_hien_thi' => 'VE-79104',
                'ghe_tom_tat' => 'C6, C7',
                'hang_ghe_label' => 'GHẾ VIP',
                'combo_tom_tat' => 'Không kèm combo',
                'so_luong_combo' => 0,
                'ten_nguoi_giu' => 'Nguyễn Minh Anh',
                'nam_sinh_nguoi_giu' => 2004,
                'gio_checkin_cuoi' => '19:48',
                'trang_thai' => 'Đã thanh toán',
            ]);

            GiaoDichThanhToan::create([
                'ma_giao_dich' => 'GD-20261015-7910',
                'ma_don' => 'DH20261015-08',
                'loai_giao_dich' => 'Thanh toán',
                'phuong_thuc' => 'VNPAY-QR',
                'so_tien' => 240000,
                'thoi_gian' => '2026-10-15 19:15:00',
                'ma_tham_chieu' => 'VNPAY-REF-79104',
                'trang_thai' => 'Thành công',
            ]);
            GiaoDich::firstOrCreate(['ma_giao_dich' => 'GD-20261015-7910'], [
                'ma_don' => 'DH20261015-08',
                'pham_vi' => GiaoDich::SCOPE_ORDER,
                'loai_giao_dich' => GiaoDich::TYPE_PAYMENT,
                'phuong_thuc' => 'VNPAY-QR',
                'so_tien' => 240000,
                'ma_tham_chieu' => 'VNPAY-REF-79104',
                'trang_thai' => 'Thành công',
                'thoi_gian' => '2026-10-15 19:15:00',
            ]);

            DonHang::create([
                'ma_don' => 'DH20260922-03',
                'ma_kh' => 'KH01',
                'kenh_ban' => 'Trực tuyến',
                'thoi_gian_tao' => '2026-09-22 17:40:00',
                'tong_tien_ve' => 180000,
                'tong_tien_combo' => 0,
                'tien_giam_gia' => 0,
                'tong_thanh_toan' => 180000,
                'phuong_thuc' => 'ATM / Visa',
                'ma_suat' => 'SC-201',
                'ma_ve_hien_thi' => 'VE-65201',
                'ghe_tom_tat' => 'B4, B5',
                'hang_ghe_label' => 'GHẾ THƯỜNG',
                'combo_tom_tat' => 'Không kèm combo',
                'so_luong_combo' => 0,
                'ten_nguoi_giu' => 'Nguyễn Minh Anh',
                'nam_sinh_nguoi_giu' => 2004,
                'gio_checkin_cuoi' => '18:02',
                'trang_thai' => 'Đã thanh toán',
            ]);

            GiaoDichThanhToan::create([
                'ma_giao_dich' => 'GD-20260922-6520',
                'ma_don' => 'DH20260922-03',
                'loai_giao_dich' => 'Thanh toán',
                'phuong_thuc' => 'ATM / Visa',
                'so_tien' => 180000,
                'thoi_gian' => '2026-09-22 17:40:00',
                'ma_tham_chieu' => 'VISA-REF-65201',
                'trang_thai' => 'Thành công',
            ]);
            GiaoDich::firstOrCreate(['ma_giao_dich' => 'GD-20260922-6520'], [
                'ma_don' => 'DH20260922-03',
                'pham_vi' => GiaoDich::SCOPE_ORDER,
                'loai_giao_dich' => GiaoDich::TYPE_PAYMENT,
                'phuong_thuc' => 'ATM / Visa',
                'so_tien' => 180000,
                'ma_tham_chieu' => 'VISA-REF-65201',
                'trang_thai' => 'Thành công',
                'thoi_gian' => '2026-09-22 17:40:00',
            ]);
        }

        // 11. Nhật ký soát vé & Biên bản bàn giao ca
        if (NhatKySoatVe::count() === 0) {
            NhatKySoatVe::insert([
                ['ma_ve' => 'VE-88412', 'phim_va_suat' => 'Lật Mặt 8 / 19:45', 'ghe' => 'D4, D5', 'gio_soat' => '19:32', 'ket_qua' => 'Đã vào phòng', 'cho_phep' => true],
                ['ma_ve' => 'VE-88410', 'phim_va_suat' => 'Lật Mặt 8 / 19:45', 'ghe' => 'C3', 'gio_soat' => '19:29', 'ket_qua' => 'Từ chối · Chưa đủ 16 tuổi', 'cho_phep' => false],
                ['ma_ve' => 'VE-88399', 'phim_va_suat' => 'Kung Fu Panda 4 / 18:45', 'ghe' => 'B5, B6', 'gio_soat' => '18:35', 'ket_qua' => 'Đã vào phòng', 'cho_phep' => true],
            ]);
        }

        $recons = [
            ['BB-3011-C2', 'NV01', null, '2026-11-30', 'Ca tối · 30/11/2026', 42500000, 42500000, 0, 'Không phát sinh chênh lệch', 'Chờ quản lý duyệt'],
            ['BB-3011-C1', 'NV02', null, '2026-11-30', 'Ca sáng · 30/11/2026', 28150000, 28100000, -50000, 'Kiểm tra tiền lẻ thối quầy 01', 'Cần kiểm tra'],
        ];
        foreach ($recons as [$maBb, $maNv, $duyet, $ngay, $ca, $ht, $tt, $lech, $note, $st]) {
            BienBanBanGiaoCa::updateOrCreate(['ma_bb' => $maBb], [
                'ma_nv' => $maNv,
                'ma_nv_duyet' => $duyet,
                'ngay_doi_soat' => $ngay,
                'ca_lam_viec' => $ca,
                'doanh_thu_he_thong' => $ht,
                'tien_mat_thuc_te' => $tt,
                'chenh_lech' => $lech,
                'ghi_chu' => $note,
                'trang_thai' => $st,
            ]);
        }

        // 12. Nguyên liệu kho & Định lượng combo (VH05 · Lab CNPM)
        $materials = [
            ['NL01', 'Bắp hạt bơ caramen', 'gram', 5000, 0, 0],
            ['NL02', 'Bơ & bột phô mai', 'gram', 2000, 0, 0],
            ['NL03', 'Syrup Pepsi / Coca', 'ml', 10000, 0, 0],
            ['NL04', 'Ly & Hộp giấy combo', 'cái', 200, 0, 0],
        ];
        foreach ($materials as [$maNl, $tenNl, $donVi, $tonDau, $nhap, $xuat]) {
            NguyenLieu::firstOrCreate(['ma_nl' => $maNl], [
                'ten_nl' => $tenNl,
                'don_vi' => $donVi,
                'ton_dau_ca' => $tonDau,
                'nhap_trong_ca' => $nhap,
                'xuat_trong_ca' => $xuat,
            ]);
        }

        $recipes = [
            ['CB01', 'NL01', 150],
            ['CB01', 'NL03', 350],
            ['CB01', 'NL04', 2],
            ['CB02', 'NL01', 180],
            ['CB02', 'NL03', 700],
            ['CB02', 'NL04', 3],
            ['CB03', 'NL01', 300],
            ['CB03', 'NL03', 1400],
            ['CB03', 'NL04', 6],
            ['CB04', 'NL01', 150],
            ['CB04', 'NL02', 40],
            ['CB04', 'NL04', 1],
        ];
        foreach ($recipes as [$maCombo, $maNl, $qtyNeed]) {
            \Illuminate\Support\Facades\DB::table('dinh_luong_combo')->updateOrInsert([
                'ma_combo' => $maCombo,
                'ma_nl' => $maNl,
            ], [
                'so_luong_can' => $qtyNeed,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
