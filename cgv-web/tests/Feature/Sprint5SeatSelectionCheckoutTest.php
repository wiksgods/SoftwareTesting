<?php

namespace Tests\Feature;

use App\Exceptions\SeatConflictException;
use App\Models\DonHang;
use App\Models\Ve;
use App\Services\BookingService;
use Carbon\Carbon;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Sprint5SeatSelectionCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $frozenMonday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->frozenMonday = Carbon::now('Asia/Ho_Chi_Minh')->next(Carbon::MONDAY)->setTime(14, 0, 0);
        Carbon::setTestNow($this->frozenMonday);
        $this->seed(CgvDatabaseSeeder::class);

        $this->post('/auth/login', [
            'identifier' => 'minhanh@gmail.com',
            'password' => 'cgv2026demo',
        ])->assertRedirect(route('home'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_gh01_seat_map_renders_screen_rows_legends_non_color_symbols_and_tier_surcharges(): void
    {
        // Đặt B6 sang Đang giữ tạm bởi KH02 để đủ cả 5 trạng thái trên sơ đồ
        $holdOrder = DonHang::create([
            'ma_don' => 'DH-HOLD-OTHER',
            'ma_kh' => 'KH02',
            'kenh_ban' => 'Trực tuyến',
            'thoi_gian_tao' => $this->frozenMonday,
            'han_giu_cho' => $this->frozenMonday->copy()->addMinutes(8),
            'ma_suat' => 'SC-101',
            'trang_thai' => 'Chờ thanh toán',
        ]);
        Ve::where('ma_suat', 'SC-101')->where('ma_ghe', 'P03-B6')->update([
            'ma_don' => $holdOrder->ma_don,
            'trang_thai' => 'Đang giữ',
            'thoi_gian_giu_cho' => $holdOrder->han_giu_cho,
        ]);

        $resp = $this->get('/booking/SC-101/seats');
        $resp->assertOk();

        // Màn hình, hàng/số ghế, chú thích 5 trạng thái và phụ thu hạng ghế
        $resp->assertSee('MÀN HÌNH');
        $resp->assertSee('Trống');
        $resp->assertSee('Đang chọn');
        $resp->assertSee('Đang giữ');
        $resp->assertSee('Đã bán');
        $resp->assertSee('Bảo trì');
        $resp->assertSee('120.000 đ');
        $resp->assertSee('135.000 đ');
        $resp->assertSee('phụ thu +15.000 đ');
        $resp->assertSee('155.000 đ');

        // Ký hiệu phi màu sắc rõ ràng cho ghế không thể mua (Bảo trì ⊘, Đã bán ×, Đang giữ ◷)
        $html = $resp->getContent();
        $this->assertMatchesRegularExpression('/data-code="E3"[^>]*data-seat-state="maintenance"[^>]*>\s*⊘/u', $html);
        $this->assertMatchesRegularExpression('/data-code="B3"[^>]*data-seat-state="sold"[^>]*>\s*×/u', $html);
        $this->assertMatchesRegularExpression('/data-code="B6"[^>]*data-seat-state="held"[^>]*>\s*◷/u', $html);
    }

    public function test_gh02_hold_persists_server_order_blocks_concurrent_hold_and_reports_conflict_seats(): void
    {
        // Người 1 (minhanh / KH01) bấm Tiếp tục giữ A1, A2
        $res1 = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['A1', 'A2'],
            'combo_quantities' => ['CB01' => 1],
            'voucher_code' => '',
        ]);

        $res1->assertOk()->assertJson(['ok' => true]);
        $holdOrderCode = $res1->json('orderCode');
        $this->assertNotEmpty($holdOrderCode);

        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $holdOrderCode,
            'ma_kh' => 'KH01',
            'ma_suat' => 'SC-101',
            'trang_thai' => 'Chờ thanh toán',
        ]);
        $this->assertDatabaseHas('ve', [
            'ma_suat' => 'SC-101',
            'ma_ghe' => 'P03-A2',
            'ma_don' => $holdOrderCode,
            'trang_thai' => 'Đang giữ',
        ]);

        // Người 2 (quocbao / KH02) trong phiên khác bấm giữ nhóm ghế ['A2', 'A3'] có 1 ghế bận A2
        $this->post('/auth/login', [
            'identifier' => 'quocbao@gmail.com',
            'password' => 'cgv2026demo',
        ])->assertRedirect(route('home'));

        $res2 = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['A2', 'A3'],
            'combo_quantities' => [],
        ]);

        $res2->assertStatus(409)
            ->assertJson([
                'ok' => false,
                'conflict' => true,
                'conflictSeats' => ['A2'],
            ]);
        $this->assertStringContainsString('A2', (string) $res2->json('message'));

        // Ghế A3 không bị giữ lửng do giao dịch đã rollback, A2 vẫn thuộc người 1
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-A3', 'trang_thai' => 'Trống', 'ma_don' => null]);
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-A2', 'trang_thai' => 'Đang giữ', 'ma_don' => $holdOrderCode]);

        // Kiểm tra thêm cuộc đua trực tiếp qua BookingService cho cùng 1 ghế F1 từ 2 token
        /** @var BookingService $svc */
        $svc = app(BookingService::class);
        $svc->holdOrUpdateOrder([
            'ma_suat' => 'SC-101',
            'ma_kh' => 'KH01',
            'hold_token' => 'race-token-1',
            'seats' => ['F1'],
        ]);

        $this->expectException(SeatConflictException::class);
        $svc->holdOrUpdateOrder([
            'ma_suat' => 'SC-101',
            'ma_kh' => 'KH02',
            'hold_token' => 'race-token-2',
            'seats' => ['F1'],
        ]);
    }

    public function test_gh03_timer_does_not_extend_on_reload_or_back_and_expired_hold_releases_seats(): void
    {
        $holdRes = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['A4', 'A5'],
            'combo_quantities' => [],
        ])->assertOk();

        $orderCode = $holdRes->json('orderCode');
        $initialExpiresAt = Carbon::parse($holdRes->json('expiresAt'));
        $this->assertSame(600, (int) $holdRes->json('remainingSeconds'));

        // Qua 4 phút (14:04): tải lại payment & quay lui trang seats đều không gia hạn hạn giữ
        Carbon::setTestNow($this->frozenMonday->copy()->addMinutes(4));

        $payHtml = $this->get('/booking/SC-101/payment')->assertOk()->getContent();
        $this->assertStringContainsString('data-seconds="360"', $payHtml);

        $backSeatsHtml = $this->get('/booking/SC-101/seats')->assertOk()->getContent();
        $this->assertStringContainsString('data-seconds="360"', $backSeatsHtml);

        $dbOrder = DonHang::findOrFail($orderCode);
        $this->assertSame($initialExpiresAt->format('Y-m-d H:i:s'), $dbOrder->han_giu_cho->format('Y-m-d H:i:s'));

        // Qua hạn 10 phút (14:11): mở payment bị đẩy về chọn ghế kèm thông báo hết hạn & mở ghế lại
        Carbon::setTestNow($this->frozenMonday->copy()->addMinutes(11));

        $expiredResp = $this->get('/booking/SC-101/payment');
        $expiredResp->assertRedirect(route('booking.seats', 'SC-101'));
        $expiredResp->assertSessionHas('toast_error');

        $this->assertDatabaseHas('don_hang', ['ma_don' => $orderCode, 'trang_thai' => 'Hết hạn']);
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-A4', 'trang_thai' => 'Trống', 'ma_don' => null]);
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-A5', 'trang_thai' => 'Trống', 'ma_don' => null]);

        // Chủ động hủy giữ ghế qua route /release cũng mở lại ghế ngay lập tức
        $this->postJson('/booking/SC-101/hold', ['seats' => ['A6'], 'combo_quantities' => []])->assertOk();
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-A6', 'trang_thai' => 'Đang giữ']);
        $this->post('/booking/SC-101/release')->assertRedirect(route('booking.seats', 'SC-101'));
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-A6', 'trang_thai' => 'Trống', 'ma_don' => null]);
    }

    public function test_gh04_skip_and_edit_combos_and_voucher_validation_reasons_update_total_immediately(): void
    {
        // 1. Đổi số lượng combo CB01=2, CB02=1 (2*89k + 119k = 297k), 2 ghế Thường IMAX (240k) + mã CGV-GOLD-50K (-50k) => 487k
        $withCombo = $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-101',
            'seats' => ['A1', 'A2'],
            'combo_quantities' => ['CB01' => 2, 'CB02' => 1],
            'voucher_code' => 'CGV-GOLD-50K',
        ])->assertOk();
        $withCombo->assertJsonPath('summary.ticketSubtotal', 240000);
        $withCombo->assertJsonPath('summary.comboSubtotal', 297000);
        $withCombo->assertJsonPath('summary.discount', 50000);
        $withCombo->assertJsonPath('summary.totalPayable', 487000);

        // 2. Bỏ qua combo (tất cả = 0)
        $noCombo = $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-101',
            'seats' => ['A1', 'A2'],
            'combo_quantities' => ['CB01' => 0, 'CB02' => 0],
            'voucher_code' => 'CGV-GOLD-50K',
        ])->assertOk();
        $noCombo->assertJsonPath('summary.comboSubtotal', 0);
        $noCombo->assertJsonPath('summary.comboSummary', 'Không kèm combo');
        $noCombo->assertJsonPath('summary.totalPayable', 190000);

        // 3. Mã hết hạn OLD-EXP-20 -> có lý do rõ ràng
        $expiredVoucher = $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-101',
            'seats' => ['A1', 'A2'],
            'combo_quantities' => ['CB01' => 0],
            'voucher_code' => 'OLD-EXP-20',
        ])->assertOk();
        $expiredVoucher->assertJsonPath('summary.discount', 0);
        $this->assertStringContainsString('hết hạn', (string) $expiredVoucher->json('summary.voucherError'));

        // 4. Đơn 1 vé 120.000 đ chưa đạt tối thiểu 200.000 đ cho CGV-GOLD-50K -> báo thiếu 80.000 đ
        $underMin = $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-101',
            'seats' => ['A1'],
            'combo_quantities' => ['CB01' => 0],
            'voucher_code' => 'CGV-GOLD-50K',
        ])->assertOk();
        $underMin->assertJsonPath('summary.discount', 0);
        $this->assertStringContainsString('200.000 đ', (string) $underMin->json('summary.voucherError'));
        $this->assertStringContainsString('80.000 đ', (string) $underMin->json('summary.voucherError'));

        // 5. Gỡ voucher -> discount về 0 ngay
        $removed = $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-101',
            'seats' => ['A1', 'A2'],
            'combo_quantities' => ['CB01' => 0],
            'voucher_code' => '',
        ])->assertOk();
        $removed->assertJsonPath('summary.discount', 0);
        $removed->assertJsonPath('summary.totalPayable', 240000);
    }

    public function test_gh05_pricing_covers_day_time_cinema_format_tier_and_matches_across_screens(): void
    {
        // Ngày thường (Thứ Ba):
        // - Trước 17:00 2D Thường tại RAP01 (SC-102 16:30): 75.000 đ
        $before17 = $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-102',
            'seats' => ['A1'],
            'combo_quantities' => [],
            'voucher_code' => '',
        ])->assertOk();
        $before17->assertJsonPath('summary.ticketSubtotal', 75000);

        // - Sau 17:00 2D Thường tại RAP01 (SC-104 21:15): 95.000 đ
        $after17 = $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-104',
            'seats' => ['A1'],
            'combo_quantities' => [],
            'voucher_code' => '',
        ])->assertOk();
        $after17->assertJsonPath('summary.ticketSubtotal', 95000);

        // - Cùng suất 2D 19:30 Sau 17:00 ở RAP03 (+10.000 đ => 105.000 đ) vs RAP05 (-10.000 đ => 85.000 đ)
        $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-702',
            'seats' => ['A1'],
            'combo_quantities' => [],
            'voucher_code' => '',
        ])->assertOk()->assertJsonPath('summary.ticketSubtotal', 105000);

        $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-951',
            'seats' => ['A1'],
            'combo_quantities' => [],
            'voucher_code' => '',
        ])->assertOk()->assertJsonPath('summary.ticketSubtotal', 85000);

        // Nhất quán tổng chốt qua Chọn ghế -> Xác nhận -> Biên nhận:
        // SC-101 IMAX: D6 VIP (135k) + E4 Sweetbox (155k) = 290k vé + CB01 (89k) - CGV-GOLD-50K (50k) = 329.000 đ
        $hold = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['D6', 'E4'],
            'combo_quantities' => ['CB01' => 1],
            'voucher_code' => 'CGV-GOLD-50K',
        ])->assertOk();
        $hold->assertJsonPath('summary.ticketSubtotal', 290000);
        $hold->assertJsonPath('summary.comboSubtotal', 89000);
        $hold->assertJsonPath('summary.discount', 50000);
        $hold->assertJsonPath('summary.totalPayable', 329000);
        $orderCode = $hold->json('orderCode');

        $payResp = $this->get('/booking/SC-101/payment')->assertOk();
        $payResp->assertSee('290.000 đ');
        $payResp->assertSee('89.000 đ');
        $payResp->assertSee('-50.000 đ');
        $payResp->assertSee('329.000 đ');

        $this->post('/booking/SC-101/complete', [
            'payment_method' => 'MoMo / ZaloPay',
            'demo_simulate' => '1',
        ])->assertRedirectContains('/tickets');

        $receipt = $this->get('/tickets?ticket='.$orderCode)->assertOk();
        $receipt->assertSee($orderCode);
        $receipt->assertSee('290.000 đ');
        $receipt->assertSee('89.000 đ');
        $receipt->assertSee('-50.000 đ');
        $receipt->assertSee('329.000 đ');
    }

    public function test_gh06_checkout_review_shows_full_details_supports_edit_and_keeps_single_order_id(): void
    {
        // Lần 1 bấm Tiếp tục với D6, D7
        $h1 = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['D6', 'D7'],
            'combo_quantities' => ['CB01' => 1],
            'voucher_code' => '',
        ])->assertOk();
        $orderId1 = $h1->json('orderCode');

        // Quay lại sửa khi còn hạn: bỏ D7, đổi sang D6 + D8, thêm CB02=1, bấm Tiếp tục lần 2 và lần 3
        $h2 = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['D6', 'D8'],
            'combo_quantities' => ['CB01' => 1, 'CB02' => 1],
            'voucher_code' => 'CGV-GOLD-50K',
        ])->assertOk();
        $orderId2 = $h2->json('orderCode');

        $h3 = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['D6', 'D8'],
            'combo_quantities' => ['CB01' => 1, 'CB02' => 1],
            'voucher_code' => 'CGV-GOLD-50K',
        ])->assertOk();
        $orderId3 = $h3->json('orderCode');

        // Nhấn Tiếp tục nhiều lần vẫn giữ ĐÚNG MỘT ĐƠN, và D7 đã được nhả lại Trống
        $this->assertSame($orderId1, $orderId2);
        $this->assertSame($orderId2, $orderId3);
        $this->assertSame(1, DonHang::where('ma_kh', 'KH01')->where('ma_suat', 'SC-101')->where('trang_thai', 'Chờ thanh toán')->count());
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-D7', 'trang_thai' => 'Trống', 'ma_don' => null]);

        // Trang xác nhận hiển thị đủ phim, nhãn tuổi, rạp, phòng, ngày, giờ, ghế, email nhận vé, tổng tiền và nút quay lại sửa
        $tomorrowDmy = $this->frozenMonday->copy()->addDay()->format('d/m/Y');
        $review = $this->get('/booking/SC-101/payment')->assertOk();
        $review->assertSee('id="checkout-review-card"', false);
        $review->assertSee($orderId1);
        $review->assertSee('Lật Mặt 8');
        $review->assertSee('T16');
        $review->assertSee('CGV Hùng Vương Plaza');
        $review->assertSee('Phòng 03');
        $review->assertSee($tomorrowDmy);
        $review->assertSee('19:45');
        $review->assertSee('D6, D8');
        $review->assertSee('minhanh@gmail.com');
        $review->assertSee('428.000 đ'); // 270k vé + 208k combo - 50k voucher
        $review->assertSee('Quay lại sửa ghế');
    }

    public function test_fresh_entry_starts_without_preselected_seats_combos_or_voucher(): void
    {
        $seatsResp = $this->get('/booking/SC-101/seats')->assertOk();
        $seatsResp->assertDontSee('data-seat-state="selected"', false);
        $seatsResp->assertSee('Chưa chọn ghế');
        $seatsResp->assertSee('let comboQuantities = []', false);
        $html = $seatsResp->getContent();
        $this->assertMatchesRegularExpression('/id="summary-voucher-input"[^>]*value=""/u', $html);
        $this->assertMatchesRegularExpression('/id="summary-voucher-badge"[^>]*class="hidden\b/u', $html);
        $seatsResp->assertSee('data-saved-voucher-pick="CGV-GOLD-50K"', false);
        $this->assertMatchesRegularExpression('/id="summary-total-payable"[^>]*>\s*0 đ/u', $html);

        $this->post('/auth/logout');
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        $posResp = $this->get('/ops/pos?showtime=SC-101')->assertOk();
        $posResp->assertDontSee('1 × My Combo');
        $this->assertMatchesRegularExpression('/id="pos-grand-total"[^>]*>\s*0 đ/u', $posResp->getContent());

        $fbResp = $this->get('/ops/concessions')->assertOk();
        $fbResp->assertSee('let fbCart = {};', false);
        $this->assertMatchesRegularExpression('/id="fb-grand-total"[^>]*>\s*0 đ/u', $fbResp->getContent());
    }

    public function test_unsaved_customer_sees_promotions_link_hint_under_voucher_input(): void
    {
        // KH03 chưa lưu bất kỳ voucher nào -> không hiện danh sách gợi ý mà hiện dòng hướng dẫn bấm vào Ưu đãi
        $this->post('/auth/logout');
        $this->post('/auth/login', ['identifier' => '0987654321', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $resp = $this->get('/booking/SC-101/seats')->assertOk();
        $resp->assertDontSee('id="summary-saved-voucher-list"', false);
        $resp->assertSee('id="summary-saved-voucher-empty"', false);
        $resp->assertSee('href="'.route('promotions.index').'"', false);
        $resp->assertSee('để lấy thêm voucher');
    }
}
