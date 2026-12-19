<?php

namespace Tests\Feature;

use App\Mail\RegisterOtpMail;
use App\Models\DonHang;
use App\Models\KiemKeKhoCa;
use App\Models\NguyenLieu;
use App\Models\Phim;
use App\Models\PhongChieu;
use App\Models\RapChieu;
use App\Models\SuatChieu;
use App\Models\TheHoiVien;
use App\Models\Ve;
use App\Models\Voucher;
use App\Services\SandboxGatewayService;
use Carbon\Carbon;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Sprint8OperationsAndMemberTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $frozenMonday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->frozenMonday = Carbon::now('Asia/Ho_Chi_Minh')->next(Carbon::MONDAY)->setTime(15, 0, 0);
        Carbon::setTestNow($this->frozenMonday);
        $this->seed(CgvDatabaseSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_vh01_manages_movies_cinemas_rooms_schedules_with_cleanup_overlap_and_customer_visibility(): void
    {
        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));

        // 1. Tạo rạp mới & phòng chiếu mới
        $this->post('/admin/rooms', [
            'action' => 'add_cinema',
            'ten_rap' => 'CGV GigaMall Thủ Đức',
            'thanh_pho' => 'TP. Hồ Chí Minh',
            'dia_chi' => '240 Phạm Văn Đồng, Thủ Đức',
            'so_dien_thoai' => '19006017',
            'phu_thu_rap' => 0,
        ])->assertSessionHas('toast_success');

        $newCinema = RapChieu::where('ten_rap', 'CGV GigaMall Thủ Đức')->firstOrFail();

        $this->post('/admin/rooms', [
            'action' => 'add_room',
            'ma_rap' => $newCinema->ma_rap,
            'ten_phong' => 'Phòng Thủ Đức 01',
            'dinh_dang_phong' => '2D',
            'so_hang' => 6,
            'so_cot' => 8,
        ])->assertSessionHas('toast_success');

        $newRoom = PhongChieu::where('ma_rap', $newCinema->ma_rap)->firstOrFail();

        // 2. Tạo/sửa phim mới
        $this->post('/admin/movies', [
            'action' => 'add_movie',
            'ten_phim' => 'Mùa Hè Rực Rỡ',
            'the_loai' => 'Tâm lý, Gia đình',
            'thoi_luong' => 115,
            'nhan_do_tuoi' => 'T13',
            'dinh_dang_ho_tro' => '2D Phụ đề',
            'ngay_khoi_chieu' => $this->frozenMonday->format('Y-m-d'),
            'trang_thai' => 'Đang chiếu (Mở bán)',
        ])->assertSessionHas('toast_success');

        $newMovie = Phim::where('ten_phim', 'Mùa Hè Rực Rỡ')->firstOrFail();

        // 3. Công bố suất chiếu 15:00 ngày mai (15:00 -> 15:00+115+10 = 17:05, dọn phòng +15p -> 17:20)
        $tomorrowDmy = $this->frozenMonday->copy()->addDay()->format('d/m/Y');
        $this->post('/admin/movies', [
            'action' => 'publish_schedule',
            'sched_movie' => $newMovie->ma_phim,
            'sched_room' => $newRoom->ma_phong,
            'sched_date' => $tomorrowDmy,
            'sched_time' => '15:00',
            'sched_format' => '2D Phụ đề',
            'sched_status' => 'Mở bán',
        ])->assertSessionHas('toast_success');

        // 4. Thử xếp chồng lúc 17:10 (nằm trong 15 phút dọn phòng) -> bị chặn!
        $this->post('/admin/movies', [
            'action' => 'publish_schedule',
            'sched_movie' => $newMovie->ma_phim,
            'sched_room' => $newRoom->ma_phong,
            'sched_date' => $tomorrowDmy,
            'sched_time' => '17:10',
            'sched_format' => '2D Phụ đề',
        ])->assertSessionHas('active_modal', 'schedule-conflict');

        // 5. Xếp hợp lệ lúc 17:25 -> thành công!
        $this->post('/admin/movies', [
            'action' => 'publish_schedule',
            'sched_movie' => $newMovie->ma_phim,
            'sched_room' => $newRoom->ma_phong,
            'sched_date' => $tomorrowDmy,
            'sched_time' => '17:25',
            'sched_format' => '2D Phụ đề',
            'sched_status' => 'Mở bán',
        ])->assertSessionHas('toast_success');

        $newShow = SuatChieu::where('ma_phim', $newMovie->ma_phim)->orderBy('bat_dau')->firstOrFail();

        // 6. Chuyển qua khách hàng: suất mở bán xuất hiện ngay ở bộ lọc của khách (/schedule & /movie/{id})
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $tomorrowYmd = $this->frozenMonday->copy()->addDay()->format('Y-m-d');
        $custSchedule = $this->get('/schedule?cinema='.urlencode($newCinema->ten_rap).'&date='.$tomorrowYmd)->assertOk();
        $custSchedule->assertSee('Mùa Hè Rực Rỡ');
        $custSchedule->assertSee('15:00');

        $custMovie = $this->get('/movie/'.$newMovie->ma_phim.'?cinema='.urlencode($newCinema->ten_rap).'&date='.$tomorrowYmd)->assertOk();
        $custMovie->assertSee('15:00');
        $custMovie->assertSee($newCinema->ten_rap);
        $this->assertDatabaseHas('suat_chieu', ['ma_suat' => $newShow->ma_suat, 'trang_thai' => 'Mở bán']);
    }

    public function test_vh02_pricing_dates_affect_only_new_orders_and_maintenance_seats_blocked_on_web_and_pos(): void
    {
        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));

        // Thêm quy tắc giá có hiệu lực trong tuần này cho VIP / IMAX -> 185.000 đ (giữ nguyên đơn cũ DH20261130-01)
        $tomorrow = $this->frozenMonday->copy()->addDay();
        $dayType = $tomorrow->isWeekend() ? 'Cuối tuần' : 'Ngày thường';
        $this->post('/admin/pricing', [
            'action' => 'add_rule',
            'loai_ghe' => 'VIP',
            'dinh_dang' => 'IMAX',
            'loai_ngay' => $dayType,
            'khung_gio' => 'Sau 17:00',
            'gia_co_ban' => 185000,
            'hieu_luc_tu' => $this->frozenMonday->format('Y-m-d'),
            'hieu_luc_den' => $this->frozenMonday->copy()->addDays(5)->format('Y-m-d'),
            'trang_thai_gia' => 'Đang áp dụng',
        ])->assertSessionHas('toast_success');

        // Thêm quy tắc tương lai xa (+30 ngày) -> chưa có hiệu lực hôm nay/ngày mai
        $this->post('/admin/pricing', [
            'action' => 'add_rule',
            'loai_ghe' => 'VIP',
            'dinh_dang' => 'IMAX',
            'loai_ngay' => $dayType,
            'khung_gio' => 'Sau 17:00',
            'gia_co_ban' => 290000,
            'hieu_luc_tu' => $this->frozenMonday->copy()->addDays(30)->format('Y-m-d'),
            'hieu_luc_den' => $this->frozenMonday->copy()->addDays(40)->format('Y-m-d'),
            'trang_thai_gia' => 'Đang áp dụng',
        ])->assertSessionHas('toast_success');

        // Khóa ghế D6 phòng P03 sang Bảo trì
        $this->post('/admin/rooms', [
            'action' => 'paint_seat',
            'ma_phong' => 'P03',
            'seat_code' => 'D6',
            'brush' => 'maintenance',
        ])->assertRedirect();

        // 1. Đơn cũ DH20261130-01 KHÔNG bị đổi giá (vẫn 309.000 đ)
        $oldOrder = DonHang::findOrFail('DH20261130-01');
        $this->assertSame(309000, (int) $oldOrder->tong_thanh_toan);

        // 2. Kênh POS không bán được D6 bảo trì & báo giá mới 185.000 đ cho D7
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        $this->getJson('/ops/pos/quote?ma_suat=SC-101&seats=D7')
            ->assertOk()
            ->assertJsonPath('summary.ticketSubtotal', 185000);

        $this->post('/ops/pos', [
            'ma_suat' => 'SC-101',
            'seats' => 'D6',
            'payment_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_error');

        // 3. Kênh Web cũng chặn D6 bảo trì & tính đơn mới theo giá 185.000 đ
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $this->postJson('/booking/SC-101/hold', ['seats' => ['D6'], 'combo_quantities' => []])
            ->assertStatus(409);

        $holdValid = $this->postJson('/booking/SC-101/hold', ['seats' => ['D7'], 'combo_quantities' => []])
            ->assertOk();
        $this->assertSame(185000, (int) $holdValid->json('summary.ticketSubtotal'));
    }

    public function test_vh03_pos_shares_web_seat_pricing_prints_receipt_and_reconciles_shift_by_method(): void
    {
        Mail::fake();
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        // Bán tại quầy SC-101 ghế VIP D6 (135k) + ghế Thường A6 (120k) + 1 My Combo (89k) = 344.000 đ tiền mặt
        $this->post('/ops/pos', [
            'ma_suat' => 'SC-101',
            'seats' => 'D6,A6',
            'combo_quantities' => ['CB01' => 1],
            'member_phone' => '0909123456',
            'payment_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_success');

        $posPage = $this->get('/ops/pos?showtime=SC-101')->assertOk();
        $posPage->assertSee('id="pos-receipt-card"', false);
        $posPage->assertSee('344.000 đ');
        $posPage->assertSee('D6, A6');

        // Bán thêm 1 vé C7 bằng Thẻ POS (135.000 đ) rồi hoàn lại bằng Tiền mặt tại quầy
        $this->post('/ops/pos', [
            'ma_suat' => 'SC-101',
            'seats' => 'C7',
            'combo_quantities' => [],
            'payment_method' => 'Thẻ POS',
        ])->assertSessionHas('toast_success');

        $cardOrder = DonHang::where('ghe_tom_tat', 'C7')->latest('thoi_gian_tao')->firstOrFail();
        $this->post('/ops/refund', [
            'ticket_code' => $cardOrder->ma_don,
            'reason' => 'Khách đổi lịch quầy',
            'refund_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_success');

        // Bàn giao ca: đối chiếu tiền vé, combo và hoàn theo phương thức khớp chính xác
        $shiftPage = $this->get('/ops/shift')->assertOk();
        $shiftPage->assertSee('id="shift-method-breakdown"', false);
        $shiftPage->assertSee('Tiền vé');
        $shiftPage->assertSee('Combo bắp nước F&amp;B', false);
        $shiftPage->assertSee('Hoàn vé tại quầy (-)');
        // Cash expected = 2.000.000 (đầu ca) + 344.000 (bán tiền mặt) - 135.000 (hoàn tiền mặt) = 2.209.000 đ
        $shiftPage->assertSee('2.209.000 đ');
    }

    public function test_vh04_reports_filter_correctly_lookup_pending_orders_and_match_exported_csv(): void
    {
        Mail::fake();
        /** @var SandboxGatewayService $gw */
        $gw = app(SandboxGatewayService::class);

        // Tạo 1 đơn POS mới tại RAP01 (Quầy) + 1 đơn chờ xác nhận cổng để tra cứu
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));
        $this->post('/ops/pos', [
            'ma_suat' => 'SC-101',
            'seats' => 'D6',
            'combo_quantities' => [],
            'payment_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_success');
        $posOrder = DonHang::where('ghe_tom_tat', 'D6')->where('kenh_ban', 'Quầy')->firstOrFail();

        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));
        $gwHold = $this->postJson('/booking/SC-101/hold', ['seats' => ['F2'], 'combo_quantities' => []])->assertOk();
        $gwOrderId = $gwHold->json('orderCode');
        $this->post('/booking/SC-101/gateway', ['payment_method' => 'MoMo / ZaloPay'])->assertRedirect();
        $gwOrder = DonHang::findOrFail($gwOrderId);
        $sig = $gw->buildSignature($gwOrderId, (int) $gwOrder->tong_thanh_toan, 'PENDING_GATEWAY', (string) $gwOrder->ma_tra_cuu_cong);
        $this->post('/payment/gateway/'.$gwOrderId.'/confirm', [
            'status' => 'PENDING_GATEWAY',
            'amount' => (int) $gwOrder->tong_thanh_toan,
            'reference' => $gwOrder->ma_tra_cuu_cong,
            'signature' => $sig,
        ])->assertRedirect(route('gateway.result', $gwOrderId));

        // Đăng nhập QL01 kiểm tra /admin/reports & xuất CSV
        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));

        $report = $this->get('/admin/reports?cinema='.urlencode('CGV Hùng Vương Plaza').'&channel=ALL&pending_q='.urlencode((string) $gwOrder->ma_tra_cuu_cong))
            ->assertOk();
        $report->assertSee('id="report-transactions-table"', false);
        $report->assertSee('id="pending-order-lookup"', false);
        $report->assertSee($posOrder->ma_don);
        $report->assertSee('DH20261130-01');
        $report->assertSee($gwOrderId);
        $report->assertSee((string) $gwOrder->ma_tra_cuu_cong);

        // Lọc riêng kênh Quầy -> chỉ thấy đơn POS, không lẫn đơn Online
        $posOnly = $this->get('/admin/reports?channel='.urlencode('Quầy'))->assertOk();
        $posOnly->assertSee($posOrder->ma_don);
        $posOnly->assertDontSee('DH20261130-01');

        // CSV xuất ra khớp đúng với tổng & giao dịch đã lọc
        $csv = $this->get('/admin/reports/export-csv?cinema='.urlencode('CGV Hùng Vương Plaza').'&channel='.urlencode('Quầy'))
            ->assertOk();
        $body = $csv->getContent();
        $this->assertStringContainsString($posOrder->ma_don, $body);
        $this->assertStringContainsString('TONG_HOP', $body);
        $this->assertStringNotContainsString('DH20261130-01', $body);
    }

    public function test_hv01_profile_email_change_requires_otp_and_payment_retry_refund_keep_voucher_and_points_consistent(): void
    {
        Mail::fake();
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $capturedOtp = null;
        $this->post('/tickets/profile', [
            'ho_ten' => 'Nguyễn Minh Anh Updated',
            'so_dien_thoai' => '0909123456',
            'email' => 'minhanh.verified@gmail.com',
        ])->assertRedirect();

        Mail::assertSent(RegisterOtpMail::class, function (RegisterOtpMail $mail) use (&$capturedOtp) {
            if ($mail->hasTo('minhanh.verified@gmail.com')) {
                $capturedOtp = $mail->otpCode;

                return true;
            }

            return false;
        });
        $this->assertNotNull($capturedOtp);

        // Email cũ CHƯA bị đổi khi chưa nhập OTP
        $this->assertDatabaseHas('khach_hang', [
            'ma_kh' => 'KH01',
            'ho_ten' => 'Nguyễn Minh Anh Updated',
            'email' => 'minhanh@gmail.com',
            'pending_email' => 'minhanh.verified@gmail.com',
        ]);

        // Nhập sai OTP -> từ chối
        $this->post('/tickets/profile/verify-email', ['otp' => '000000'])
            ->assertSessionHas('toast_error');
        $this->assertDatabaseHas('khach_hang', ['ma_kh' => 'KH01', 'email' => 'minhanh@gmail.com']);

        // Nhập đúng OTP -> email cập nhật thành công và đăng nhập được bằng email mới
        $this->post('/tickets/profile/verify-email', ['otp' => $capturedOtp])
            ->assertSessionHas('toast_success');
        $this->assertDatabaseHas('khach_hang', [
            'ma_kh' => 'KH01',
            'email' => 'minhanh.verified@gmail.com',
            'pending_email' => null,
        ]);

        // Điểm & voucher trên thanh toán thất bại -> thử lại -> callback trùng -> hoàn vé
        $pointsBefore = (int) TheHoiVien::where('ma_kh', 'KH01')->value('diem_tich_luy');
        $voucherBefore = (int) Voucher::where('ma_voucher', 'CGV-GOLD-50K')->value('so_luot_con_lai');

        /** @var SandboxGatewayService $gw */
        $gw = app(SandboxGatewayService::class);
        $hold = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['D6', 'D7'],
            'combo_quantities' => [],
            'voucher_code' => 'CGV-GOLD-50K',
        ])->assertOk();
        $orderId = $hold->json('orderCode');
        $this->post('/booking/SC-101/gateway', ['payment_method' => 'MoMo / ZaloPay', 'voucher_code' => 'CGV-GOLD-50K'])
            ->assertRedirect();
        $orderModel = DonHang::findOrFail($orderId);

        // Thử thanh toán FAILED -> KHÔNG đổi điểm, KHÔNG trừ lượt voucher
        $sigFail = $gw->buildSignature($orderId, (int) $orderModel->tong_thanh_toan, 'FAILED', (string) $orderModel->ma_tra_cuu_cong);
        $this->post('/payment/gateway/'.$orderId.'/confirm', [
            'status' => 'FAILED',
            'amount' => (int) $orderModel->tong_thanh_toan,
            'reference' => $orderModel->ma_tra_cuu_cong,
            'signature' => $sigFail,
        ])->assertRedirect();

        $this->assertSame($pointsBefore, (int) TheHoiVien::where('ma_kh', 'KH01')->value('diem_tich_luy'));
        $this->assertSame($voucherBefore, (int) Voucher::where('ma_voucher', 'CGV-GOLD-50K')->value('so_luot_con_lai'));

        // Thanh toán lại PAID và callback lặp lần 2 -> trừ ĐÚNG 1 lượt voucher và cộng điểm ĐÚNG 1 lần (+22 cho 220.000 đ)
        $sigPaid = $gw->buildSignature($orderId, (int) $orderModel->tong_thanh_toan, 'PAID', (string) $orderModel->ma_tra_cuu_cong);
        $this->post('/payment/gateway/'.$orderId.'/confirm', [
            'status' => 'PAID',
            'amount' => (int) $orderModel->tong_thanh_toan,
            'reference' => $orderModel->ma_tra_cuu_cong,
            'signature' => $sigPaid,
        ])->assertRedirect(route('gateway.result', $orderId));
        $this->postJson('/payment/gateway/webhook', [
            'order_id' => $orderId,
            'status' => 'PAID',
            'amount' => (int) $orderModel->tong_thanh_toan,
            'reference' => $orderModel->ma_tra_cuu_cong,
            'signature' => $sigPaid,
        ])->assertOk()->assertJson(['alreadyPaid' => true]);

        $this->assertSame($voucherBefore - 1, (int) Voucher::where('ma_voucher', 'CGV-GOLD-50K')->value('so_luot_con_lai'));
        $this->assertSame($pointsBefore + 22, (int) TheHoiVien::where('ma_kh', 'KH01')->value('diem_tich_luy'));

        // Hoàn vé 1 lần -> hoàn điểm (-22) & hoàn lại lượt voucher đúng 1 lần; hoàn lần 2 bị chặn
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])->assertRedirect(route('ops.overview'));
        $this->post('/ops/refund', ['ticket_code' => $orderId, 'reason' => 'Khách hủy đúng hạn', 'refund_method' => 'Tiền mặt tại quầy'])
            ->assertSessionHas('toast_success');
        $this->post('/ops/refund', ['ticket_code' => $orderId, 'reason' => 'Thử hoàn lần 2', 'refund_method' => 'Tiền mặt tại quầy'])
            ->assertSessionHas('toast_error');

        $this->assertSame($voucherBefore, (int) Voucher::where('ma_voucher', 'CGV-GOLD-50K')->value('so_luot_con_lai'));
        $this->assertSame($pointsBefore, (int) TheHoiVien::where('ma_kh', 'KH01')->value('diem_tich_luy'));
    }

    public function test_vh05_combo_recipe_stock_in_sales_deduction_and_shift_inventory_audit_variance(): void
    {
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        // 1. Định lượng NL01 cho CB01 = 200g / combo
        $this->post('/ops/concessions/recipe', [
            'ma_combo' => 'CB01',
            'ma_nl' => 'NL01',
            'so_luong_can' => 200,
        ])->assertSessionHas('toast_success');

        // 2. Nhập thêm +1000g NL01 (Tồn đầu 5000 + Nhập 1000)
        $this->post('/ops/concessions/stock-in', [
            'ma_nl' => 'NL01',
            'so_luong' => 1000,
            'ghi_chu' => 'Nhập bắp ca tối',
        ])->assertSessionHas('toast_success');

        // 3. Bán 3 × CB01 qua F&B (và kiểm tra trừ tự động 600g)
        $this->post('/ops/concessions', [
            'action' => 'create',
            'combo_quantities' => ['CB01' => 3],
            'payment_method' => 'Tiền mặt tại quầy F&B',
        ])->assertSessionHas('toast_success');

        $nl = NguyenLieu::findOrFail('NL01');
        $this->assertSame(5000, (int) $nl->ton_dau_ca);
        $this->assertSame(1000, (int) $nl->nhap_trong_ca);
        $this->assertSame(600, (int) $nl->xuat_trong_ca);
        $this->assertSame(5400, $nl->tonSoCuoiCa());

        // 4. Kiểm kê cuối ca: thực tế 5350g vs tồn sổ 5400g -> báo chênh lệch -50 (Lệch kho)
        $this->post('/ops/concessions/audit', [
            'ma_nl' => 'NL01',
            'ton_thuc_te' => 5350,
            'ca_lam_viec' => 'Ca tối',
            'ghi_chu' => 'Hao hụt khi nổ bắp',
        ])->assertSessionHas('toast_warning');

        $audit = KiemKeKhoCa::where('ma_nl', 'NL01')->latest('created_at')->firstOrFail();
        $this->assertSame(5400, (int) $audit->ton_so_cuoi_ca);
        $this->assertSame(5350, (int) $audit->ton_thuc_te);
        $this->assertSame(-50, (int) $audit->chenh_lech);
        $this->assertSame('Lệch kho', $audit->trang_thai);

        $page = $this->get('/ops/concessions')->assertOk();
        $page->assertSee('id="vh05-inventory-section"', false);
        $page->assertSee('5400');
        $page->assertSee('Lệch kho (-50)');
    }

    public function test_hv02_vip_only_vouchers_block_regular_and_gold_accounts_from_saving_and_applying(): void
    {
        // 1. Tài khoản Thường (KH03 - Member): không lưu được & không dùng được CGV-VIP-80K hay CGV-GOLD-50K
        $this->post('/auth/logout');
        $this->post('/auth/login', ['identifier' => 'thuthao@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $this->post('/promotions/CGV-VIP-80K/toggle')
            ->assertRedirect()
            ->assertSessionHas('toast_error');
        $this->assertDatabaseMissing('khach_hang_voucher', ['ma_kh' => 'KH03', 'ma_voucher' => 'CGV-VIP-80K']);

        $this->post('/promotions/CGV-GOLD-50K/toggle')
            ->assertRedirect()
            ->assertSessionHas('toast_error');
        $this->assertDatabaseMissing('khach_hang_voucher', ['ma_kh' => 'KH03', 'ma_voucher' => 'CGV-GOLD-50K']);

        // Mã cho mọi thành viên (IMAX-COMBO-30) thì Member lưu được cho riêng KH03
        $this->post('/promotions/IMAX-COMBO-30/toggle')
            ->assertRedirect()
            ->assertSessionHas('toast_success');
        $this->assertDatabaseHas('khach_hang_voucher', ['ma_kh' => 'KH03', 'ma_voucher' => 'IMAX-COMBO-30']);

        $memberDraft = $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-101',
            'seats' => ['A1', 'A2'],
            'voucher_code' => 'CGV-VIP-80K',
        ])->assertOk();
        $memberDraft->assertJsonPath('summary.discount', 0);
        $this->assertStringContainsString('VIP', (string) $memberDraft->json('summary.voucherError'));

        // 2. Tài khoản Gold Member (KH01): dùng được CGV-GOLD-50K nhưng không lưu & không dùng được CGV-VIP-80K
        $this->post('/auth/logout');
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $this->post('/promotions/CGV-VIP-80K/toggle')
            ->assertRedirect()
            ->assertSessionHas('toast_error');
        $this->assertDatabaseMissing('khach_hang_voucher', ['ma_kh' => 'KH01', 'ma_voucher' => 'CGV-VIP-80K']);

        $goldDraft = $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-101',
            'seats' => ['A1', 'A2'],
            'voucher_code' => 'CGV-VIP-80K',
        ])->assertOk();
        $goldDraft->assertJsonPath('summary.discount', 0);
        $this->assertStringContainsString('VIP', (string) $goldDraft->json('summary.voucherError'));

        // Không nhìn thấy trạng thái Đã lưu của IMAX-COMBO-30 từ KH03 (lưu riêng theo từng tài khoản)
        $goldPromoHtml = $this->get('/promotions?voucher=IMAX-COMBO-30')->assertOk()->getContent();
        $this->assertStringNotContainsString('Sao chép mã', $goldPromoHtml);

        // 3. Tài khoản VIP (KH02): lưu được và áp dụng được CGV-VIP-80K (-80.000 đ)
        $this->post('/auth/logout');
        $this->post('/auth/login', ['identifier' => 'quocbao@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $this->post('/promotions/CGV-VIP-80K/toggle')
            ->assertRedirect()
            ->assertSessionHas('toast_success');
        $this->assertDatabaseHas('khach_hang_voucher', ['ma_kh' => 'KH02', 'ma_voucher' => 'CGV-VIP-80K']);

        $vipPromoHtml = $this->get('/promotions?voucher=CGV-VIP-80K')->assertOk()->getContent();
        $this->assertStringContainsString('Sao chép mã', $vipPromoHtml);

        // Chỗ điền mã ưu đãi trên trang chọn ghế hiện gợi ý mã VIP đã lưu cho KH02 (không điền sẵn vào input)
        $vipSeatsHtml = $this->get('/booking/SC-101/seats')->assertOk()->getContent();
        $this->assertStringContainsString('data-saved-voucher-pick="CGV-VIP-80K"', $vipSeatsHtml);
        $this->assertMatchesRegularExpression('/id="summary-voucher-input"[^>]*value=""/u', $vipSeatsHtml);

        $vipDraft = $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-101',
            'seats' => ['A1', 'A2'], // 240.000 đ >= 200.000 đ
            'voucher_code' => 'CGV-VIP-80K',
        ])->assertOk();
        $vipDraft->assertJsonPath('summary.discount', 80000);
        $vipDraft->assertJsonPath('summary.totalPayable', 160000);

        // Kiểm tra POS: cùng mã CGV-VIP-80K bị chặn với SĐT Member (0987654321), hợp lệ với SĐT VIP (0912888999)
        $this->post('/auth/logout');
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        $posMember = $this->getJson('/ops/pos/quote?ma_suat=SC-101&seats=A1,A2&voucher_code=CGV-VIP-80K&member_phone=0987654321')
            ->assertOk();
        $posMember->assertJsonPath('summary.discount', 0);
        $this->assertStringContainsString('VIP', (string) $posMember->json('summary.voucherError'));

        $posVip = $this->getJson('/ops/pos/quote?ma_suat=SC-101&seats=A1,A2&voucher_code=CGV-VIP-80K&member_phone=0912888999')
            ->assertOk();
        $posVip->assertJsonPath('summary.discount', 80000);
        $posVip->assertJsonPath('summary.totalPayable', 160000);
    }

    public function test_admin_member_tier_updates_unconditionally_by_points_on_recalculate_and_save(): void
    {
        $kh = \App\Models\KhachHang::create([
            'ma_kh' => 'KH99',
            'ho_ten' => 'Văn Tài Test',
            'so_dien_thoai' => null,
            'email' => 'vantai.test@cgv.vn',
            'ngay_sinh' => '2006-03-25',
            'mat_khau_bam' => bcrypt('cgv2026demo'),
            'trang_thai' => 'Đã kích hoạt',
            'email_verified_at' => now(),
        ]);
        \App\Models\TheHoiVien::create([
            'ma_the' => 'CGV-HV-990001',
            'ma_kh' => $kh->ma_kh,
            'hang_the' => 'U22',
            'diem_tich_luy' => 0,
            'tong_chi_tieu_nam' => 0,
            'nguong_vip' => 10000000,
            'trang_thai' => 'Hoạt động',
        ]);

        // Thêm 1 tài khoản nữa cũng không có SĐT để kiểm tra không đụng UNIQUE rỗng khi Admin bấm Lưu hồ sơ
        $kh2 = \App\Models\KhachHang::create([
            'ma_kh' => 'KH98',
            'ho_ten' => 'Hội viên 98',
            'so_dien_thoai' => null,
            'email' => 'hv98@cgv.vn',
            'ngay_sinh' => '2005-01-01',
            'mat_khau_bam' => bcrypt('cgv2026demo'),
            'trang_thai' => 'Đã kích hoạt',
            'email_verified_at' => now(),
        ]);
        \App\Models\TheHoiVien::create([
            'ma_the' => 'CGV-HV-980001',
            'ma_kh' => $kh2->ma_kh,
            'hang_the' => 'Member',
            'diem_tich_luy' => 0,
            'tong_chi_tieu_nam' => 0,
            'nguong_vip' => 10000000,
            'trang_thai' => 'Hoạt động',
        ]);

        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));

        // 1. Nhập 500 điểm rồi bấm Xét hạng thẻ -> lên thẳng Gold Member dù chi tiêu = 0 đ và đang là U22
        $this->post('/admin/people', [
            'action' => 'recalculate_tier',
            'ma_kh' => 'KH99',
            'diem_tich_luy' => '500',
        ])->assertRedirect(route('admin.people', ['member' => 'KH99']))
            ->assertSessionHas('toast_success');
        $this->assertDatabaseHas('the_hoi_vien', [
            'ma_kh' => 'KH99',
            'diem_tich_luy' => 500,
            'hang_the' => 'Gold Member',
        ]);

        // 2. Nhập 10000000 điểm rồi bấm Xét hạng thẻ -> lên thẳng VIP không cần điều kiện chi tiêu
        $this->post('/admin/people', [
            'action' => 'recalculate_tier',
            'ma_kh' => 'KH99',
            'diem_tich_luy' => '10000000',
        ])->assertRedirect(route('admin.people', ['member' => 'KH99']))
            ->assertSessionHas('toast_success');
        $this->assertDatabaseHas('the_hoi_vien', [
            'ma_kh' => 'KH99',
            'diem_tich_luy' => 10000000,
            'hang_the' => 'VIP',
        ]);

        // 3. Đổi điểm xuống 100 và giữ dropdown VIP rồi bấm Lưu hồ sơ -> tự cập nhật về Member, SĐT trống lưu null an toàn
        $this->post('/admin/people', [
            'action' => 'save_member',
            'ma_kh' => 'KH99',
            'ho_ten' => 'Văn Tài Test',
            'so_dien_thoai' => '',
            'email' => 'vantai.test@cgv.vn',
            'ngay_sinh' => '25/03/2006',
            'hang_the' => 'VIP',
            'diem_tich_luy' => '100',
        ])->assertRedirect(route('admin.people', ['member' => 'KH99']))
            ->assertSessionHas('toast_success');
        $this->assertDatabaseHas('the_hoi_vien', [
            'ma_kh' => 'KH99',
            'diem_tich_luy' => 100,
            'hang_the' => 'Member',
        ]);
        $this->assertDatabaseHas('khach_hang', [
            'ma_kh' => 'KH99',
            'so_dien_thoai' => null,
        ]);

        // 4. Hội viên khác cũng không có SĐT bấm Lưu hồ sơ + điểm 1000 -> tự lên VIP bình thường
        $this->post('/admin/people', [
            'action' => 'save_member',
            'ma_kh' => 'KH98',
            'ho_ten' => 'Hội viên 98',
            'so_dien_thoai' => '',
            'email' => 'hv98@cgv.vn',
            'ngay_sinh' => '01/01/2005',
            'hang_the' => 'Member',
            'diem_tich_luy' => '1000',
        ])->assertRedirect(route('admin.people', ['member' => 'KH98']))
            ->assertSessionHas('toast_success');
        $this->assertDatabaseHas('the_hoi_vien', [
            'ma_kh' => 'KH98',
            'diem_tich_luy' => 1000,
            'hang_the' => 'VIP',
        ]);
    }

    public function test_expired_vouchers_are_hidden_from_promotions_and_cannot_be_saved(): void
    {
        // Giả lập voucher IMAX-COMBO-30 có trạng thái 'Còn hiệu lực' trong DB nhưng han_su_dung đã qua ngày hôm qua
        \App\Models\Voucher::where('ma_voucher', 'IMAX-COMBO-30')->update([
            'trang_thai' => 'Còn hiệu lực',
            'han_su_dung' => $this->frozenMonday->copy()->subDay()->toDateString(),
        ]);

        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $promoHtml = $this->get('/promotions')->assertOk()->getContent();
        $this->assertStringNotContainsString('IMAX-COMBO-30', $promoHtml);
        $this->assertStringNotContainsString('OLD-EXP-20', $promoHtml);
        $this->assertStringContainsString('CGV-GOLD-50K', $promoHtml);

        // Thử lưu trực tiếp mã đã quá hạn -> bị từ chối
        $this->post('/promotions/IMAX-COMBO-30/toggle')
            ->assertRedirect()
            ->assertSessionHas('toast_error');
        $this->assertDatabaseMissing('khach_hang_voucher', [
            'ma_kh' => 'KH01',
            'ma_voucher' => 'IMAX-COMBO-30',
        ]);

        // Trang Admin vẫn thấy để quản lý gia hạn nếu cần
        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));
        $adminPricing = $this->get('/admin/pricing')->assertOk()->getContent();
        $this->assertStringContainsString('IMAX-COMBO-30', $adminPricing);
    }
}
