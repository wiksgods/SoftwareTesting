<?php

namespace Tests\Feature;

use App\Models\DonHang;
use App\Models\GiaoDich;
use App\Models\GiaoDichThanhToan;
use App\Models\TheHoiVien;
use App\Models\Ve;
use App\Models\Voucher;
use App\Services\BookingService;
use App\Services\PayosService;
use App\Services\SandboxGatewayService;
use Carbon\Carbon;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RefundAndLatePaymentTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $frozenMonday;

    private string $checksumKey;

    private string $payoutChecksumKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->frozenMonday = Carbon::now('Asia/Ho_Chi_Minh')->next(Carbon::MONDAY)->setTime(14, 0, 0);
        Carbon::setTestNow($this->frozenMonday);
        $this->seed(CgvDatabaseSeeder::class);

        $this->checksumKey = str_repeat('a', 64);
        $this->payoutChecksumKey = str_repeat('b', 64);

        config([
            'services.payos.client_id' => 'payin-client-id',
            'services.payos.api_key' => 'payin-api-key',
            'services.payos.checksum_key' => $this->checksumKey,
            'services.payos.payout_client_id' => '',
            'services.payos.payout_api_key' => '',
            'services.payos.payout_checksum_key' => '',
            'services.payos.auto_refund_late_payment' => false,
            'services.payos.base_url' => 'https://api-merchant.payos.vn',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function signPayosWebhook(array $data): string
    {
        $sorted = $data;
        ksort($sorted);
        $parts = [];
        foreach ($sorted as $k => $v) {
            $parts[] = $k.'='.($v === null ? '' : (string) $v);
        }

        return hash_hmac('sha256', implode('&', $parts), $this->checksumKey);
    }

    public function test_per_ticket_partial_refund_and_then_remaining_ticket_refund_with_giaodich_ledger_and_checkin(): void
    {
        Mail::fake();

        // Khách KH01 đặt 2 ghế VIP D6, D7 (135k x 2 = 270k) với voucher CGV-GOLD-50K (-50k => 220k)
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $pointsBefore = (int) TheHoiVien::where('ma_kh', 'KH01')->value('diem_tich_luy');
        $voucherBefore = (int) Voucher::where('ma_voucher', 'CGV-GOLD-50K')->value('so_luot_con_lai');

        $hold = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['D6', 'D7'],
            'combo_quantities' => [],
            'voucher_code' => 'CGV-GOLD-50K',
        ])->assertOk();
        $orderId = $hold->json('orderCode');

        $this->post('/booking/SC-101/complete', [
            'payment_method' => 'MoMo / ZaloPay',
            'voucher_code' => 'CGV-GOLD-50K',
            'demo_simulate' => '1',
        ])->assertRedirectContains('/tickets');

        $veD6 = Ve::where('ma_don', $orderId)->where('ma_ghe', 'P03-D6')->firstOrFail();
        $veD7 = Ve::where('ma_don', $orderId)->where('ma_ghe', 'P03-D7')->firstOrFail();
        $qrD6 = (string) $veD6->ma_qr;
        $qrD7 = (string) $veD7->ma_qr;

        // Bảng giaodich đã ghi giao dịch thanh toán gốc
        $this->assertDatabaseHas('giaodich', [
            'ma_don' => $orderId,
            'loai_giao_dich' => GiaoDich::TYPE_PAYMENT,
            'so_tien' => 220000,
            'trang_thai' => 'Thành công',
        ]);

        // NV01 hoàn RIÊNG vé ghế D6 (110.000 đ sau phân bổ giảm giá 50k đều cho 2 vé)
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        $this->post('/ops/refund', [
            'ticket_code' => $orderId,
            'refund_scope' => 'partial',
            've_ids' => [$veD6->ma_ve],
            'reason' => 'Khách đi một mình, hoàn bớt 1 vé',
            'refund_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_success');

        // Đơn chuyển sang Hoàn tiền một phần, chỉ D6 về Trống, D7 vẫn Đã bán; voucher CHƯA hoàn lượt
        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $orderId,
            'trang_thai' => DonHang::STATUS_PARTIAL_REFUND,
            'so_tien_da_hoan' => 110000,
            'ghe_da_hoan' => 'D6',
            'so_ve_da_hoan' => 1,
        ]);
        $this->assertDatabaseHas('ve', [
            'ma_ve' => $veD6->ma_ve,
            'trang_thai' => 'Trống',
            'ma_don' => null,
            'ma_qr' => null,
        ]);
        $this->assertDatabaseHas('ve', [
            'ma_ve' => $veD7->ma_ve,
            'trang_thai' => 'Đã bán',
            'ma_don' => $orderId,
            'ma_qr' => $qrD7,
        ]);
        $this->assertDatabaseHas('giaodich', [
            'ma_don' => $orderId,
            'ma_ve' => $veD6->ma_ve,
            'so_ghe' => 'D6',
            'ma_qr_ve' => $qrD6,
            'pham_vi' => GiaoDich::SCOPE_TICKET,
            'loai_giao_dich' => GiaoDich::TYPE_PARTIAL_REFUND,
            'so_tien' => 110000,
            'trang_thai' => 'Thành công',
        ]);
        // Voucher chưa được hoàn lượt khi mới hoàn 1/2 vé (chống trục lợi)
        $this->assertSame($voucherBefore - 1, (int) Voucher::where('ma_voucher', 'CGV-GOLD-50K')->value('so_luot_con_lai'));

        // Thử hoàn lại chính vé D6 lần 2 -> bị chặn cleanly!
        $this->post('/ops/refund', [
            'ticket_code' => $orderId,
            'refund_scope' => 'partial',
            've_ids' => [$veD6->ma_ve],
            'reason' => 'Thử hoàn lặp D6',
            'refund_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_error');

        // Soát vé NV02: QR của D6 (đã hoàn) bị từ chối; QR của D7 (chưa hoàn) kiểm tra hợp lệ!
        $this->post('/auth/login', ['identifier' => 'NV02', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));
        $this->post('/ops/checkin', ['action' => 'inspect', 'scan_code' => $qrD6, 'showtime_id' => 'SC-101'])
            ->assertSessionHas('toast_error');
        $this->post('/ops/checkin', ['action' => 'inspect', 'scan_code' => $qrD7, 'showtime_id' => 'SC-101'])
            ->assertSessionHas('toast_info');

        // NV01 hoàn tiếp vé D7 còn lại -> đơn hoàn tất chuyển hẳn sang trạng thái 'Hoàn tiền', hoàn lượt voucher & cân bằng điểm
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));
        $this->post('/ops/refund', [
            'ticket_code' => $orderId,
            'refund_scope' => 'partial',
            've_ids' => [$veD7->ma_ve],
            'reason' => 'Khách hủy luôn vé còn lại',
            'refund_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_success');

        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $orderId,
            'trang_thai' => DonHang::STATUS_REFUNDED,
            'so_tien_da_hoan' => 220000,
            'ghe_da_hoan' => 'D6, D7',
            'so_ve_da_hoan' => 2,
        ]);
        $this->assertDatabaseHas('ve', ['ma_ve' => $veD7->ma_ve, 'trang_thai' => 'Trống', 'ma_don' => null]);
        $this->assertSame($voucherBefore, (int) Voucher::where('ma_voucher', 'CGV-GOLD-50K')->value('so_luot_con_lai'));
        $this->assertSame($pointsBefore, (int) TheHoiVien::where('ma_kh', 'KH01')->value('diem_tich_luy'));
        $this->assertSame(2, GiaoDich::where('ma_don', $orderId)->whereNotNull('ma_ve')->count());
    }

    public function test_partial_refund_allows_unscanned_seat_when_sibling_seat_already_checked_in(): void
    {
        Mail::fake();

        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['D6', 'D7'], 'combo_quantities' => []])->assertOk();
        $orderId = $hold->json('orderCode');
        $this->post('/booking/SC-101/complete', ['payment_method' => 'MoMo / ZaloPay', 'demo_simulate' => '1'])
            ->assertRedirectContains('/tickets');

        $veD6 = Ve::where('ma_don', $orderId)->where('ma_ghe', 'P03-D6')->firstOrFail();
        $veD7 = Ve::where('ma_don', $orderId)->where('ma_ghe', 'P03-D7')->firstOrFail();

        // Quét D6 vào phòng (Đã sử dụng), giữ D7 chưa soát (Đã bán)
        $this->post('/auth/login', ['identifier' => 'NV02', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));
        $this->post('/ops/checkin', ['action' => 'admit', 'scan_code' => $veD6->ma_qr, 'showtime_id' => 'SC-101'])
            ->assertSessionHas('toast_success');

        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        // Hoàn toàn bộ đơn bị chặn vì D6 đã soát QR
        $this->post('/ops/refund', [
            'ticket_code' => $orderId,
            'refund_scope' => 'full',
            'reason' => 'Thử hoàn cả đơn',
            'refund_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_error');

        // Hoàn riêng vé D6 cũng bị chặn
        $this->post('/ops/refund', [
            'ticket_code' => $orderId,
            'refund_scope' => 'partial',
            've_ids' => [$veD6->ma_ve],
            'reason' => 'Thử hoàn D6 đã soát',
            'refund_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_error');

        // Hoàn riêng vé D7 (chưa soát) -> THÀNH CÔNG!
        $this->post('/ops/refund', [
            'ticket_code' => $orderId,
            'refund_scope' => 'partial',
            've_ids' => [$veD7->ma_ve],
            'reason' => 'Bạn đi cùng bận đột xuất, hoàn riêng D7',
            'refund_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_success');

        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $orderId,
            'trang_thai' => DonHang::STATUS_PARTIAL_REFUND,
            'so_tien_da_hoan' => 135000,
            'ghe_da_hoan' => 'D7',
        ]);
        $this->assertDatabaseHas('ve', ['ma_ve' => $veD6->ma_ve, 'trang_thai' => 'Đã sử dụng', 'ma_don' => $orderId]);
        $this->assertDatabaseHas('ve', ['ma_ve' => $veD7->ma_ve, 'trang_thai' => 'Trống', 'ma_don' => null]);
    }

    public function test_late_payos_webhook_after_hold_expired_flags_needs_refund_idempotently_and_staff_can_refund_even_near_showtime(): void
    {
        Mail::fake();
        $payosOrderCode = 991234567;

        Http::fake([
            'https://api-merchant.payos.vn/v2/payment-requests' => Http::response([
                'code' => '00',
                'desc' => 'success',
                'data' => [
                    'bin' => '970422',
                    'accountNumber' => '0123456789',
                    'accountName' => 'CGV CINEMAS',
                    'amount' => 270000,
                    'description' => 'CGV34567',
                    'orderCode' => $payosOrderCode,
                    'qrCode' => '00020101021238570010A0000007270127000697042201130123456789',
                    'checkoutUrl' => 'https://pay.payos.vn/web/test-late',
                ],
            ], 200),
        ]);

        // 1. Khách KH01 giữ ghế D6, D7 và mở trang thanh toán (tạo QR payOS gắn với đơn giữ chỗ)
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['D6', 'D7'], 'combo_quantities' => []])->assertOk();
        $holdOrderId = $hold->json('orderCode');
        $this->get('/booking/SC-101/payment')->assertOk();

        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $holdOrderId,
            'ma_tra_cuu_cong' => 'PAYOS-'.$payosOrderCode,
            'trang_thai' => DonHang::STATUS_PENDING,
        ]);

        // 2. Quá 10 phút giữ chỗ -> releaseExpiredHolds chuyển đơn sang Hết hạn & mở ghế D6, D7 lại
        Carbon::setTestNow($this->frozenMonday->copy()->addMinutes(12));
        app(BookingService::class)->releaseExpiredHolds('SC-101');
        $this->assertDatabaseHas('don_hang', ['ma_don' => $holdOrderId, 'trang_thai' => DonHang::STATUS_EXPIRED]);
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-D6', 'trang_thai' => 'Trống']);

        // 3. Khách KH02 nhanh tay mua mất ghế D6!
        app(BookingService::class)->completeOrder([
            'ma_suat' => 'SC-101',
            'ma_kh' => 'KH02',
            'seats' => ['D6'],
            'combo_quantities' => [],
            'payment_method' => 'Tiền mặt tại quầy',
            'is_pos' => true,
        ]);
        $kh02SeatOrder = Ve::where('ma_suat', 'SC-101')->where('ma_ghe', 'P03-D6')->value('ma_don');
        $this->assertNotNull($kh02SeatOrder);
        $this->assertNotSame($holdOrderId, $kh02SeatOrder);

        // 4. Lúc này Webhook payOS báo PAID trễ cho đơn cũ của KH01 (kèm counterAccount đối ứng)!
        $webhookData = [
            'accountNumber' => '0123456789',
            'amount' => 270000,
            'code' => '00',
            'counterAccountBankId' => '970436',
            'counterAccountBankName' => 'Vietcombank',
            'counterAccountName' => 'NGUYEN MINH ANH',
            'counterAccountNumber' => '1019998888',
            'currency' => 'VND',
            'desc' => 'success',
            'description' => 'CGV34567',
            'orderCode' => $payosOrderCode,
            'paymentLinkId' => 'link-late-991',
            'reference' => 'FT2612189999',
        ];
        $payload = [
            'code' => '00',
            'desc' => 'success',
            'success' => true,
            'data' => $webhookData,
            'signature' => $this->signPayosWebhook($webhookData),
        ];

        $this->postJson('/payos/webhook', $payload)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'error' => 0,
                'latePayment' => true,
                'orderId' => $holdOrderId,
                'orderStatus' => DonHang::STATUS_NEEDS_REFUND,
            ]);

        // Gửi lặp webhook lần 2 -> idempotent, KHÔNG nhân đôi bản ghi giaodich!
        $this->postJson('/payos/webhook', $payload)->assertOk()->assertJson(['latePayment' => true]);

        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $holdOrderId,
            'trang_thai' => DonHang::STATUS_NEEDS_REFUND,
            'so_tien_can_hoan' => 270000,
            'tai_khoan_hoan_bin' => '970436',
            'tai_khoan_hoan_so' => '1019998888',
            'tai_khoan_hoan_ten' => 'NGUYEN MINH ANH',
        ]);
        $this->assertSame(1, GiaoDich::where('ma_don', $holdOrderId)->where('loai_giao_dich', GiaoDich::TYPE_LATE_PAYMENT)->count());
        // Ghế D6 của KH02 hoàn toàn không bị đụng tới!
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-D6', 'ma_don' => $kh02SeatOrder, 'trang_thai' => 'Đã bán']);

        // 5. Khách xem trang kết quả thanh toán thấy màn hình cảnh báo thanh toán trễ
        $this->get('/payment/result/'.$holdOrderId)
            ->assertOk()
            ->assertSee('id="payment-result-late-refund"', false)
            ->assertSee('Cần hoàn tiền');

        // 6. Ngay cả khi còn dưới 30 phút trước giờ chiếu, NV01 vẫn hoàn được đơn thanh toán trễ!
        $showtimeStart = Carbon::tomorrow('Asia/Ho_Chi_Minh')->setTime(19, 45, 0);
        Carbon::setTestNow($showtimeStart->copy()->subMinutes(20));

        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        $this->get('/ops/refund?q='.$holdOrderId)
            ->assertOk()
            ->assertSee('id="ops-late-refund-queue"', false)
            ->assertSee('1019998888');

        $this->post('/ops/refund', [
            'ticket_code' => $holdOrderId,
            'refund_scope' => 'late_payment',
            'reason' => 'Thanh toán trễ sau khi hết giờ giữ ghế (hủy chỗ)',
            'refund_method' => 'Chuyển khoản ngân hàng (thủ công)',
            'bank_bin' => '970436',
            'bank_account' => '1019998888',
            'bank_account_name' => 'NGUYEN MINH ANH',
        ])->assertSessionHas('toast_success');

        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $holdOrderId,
            'trang_thai' => DonHang::STATUS_REFUNDED,
            'so_tien_da_hoan' => 270000,
            'so_tien_can_hoan' => 0,
        ]);
        // Ghế D6 của KH02 VẪN còn nguyên vẹn sau khi hoàn tiền đơn trễ của KH01!
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-D6', 'ma_don' => $kh02SeatOrder, 'trang_thai' => 'Đã bán']);
    }

    public function test_payos_payout_auto_refunds_late_payment_and_manual_payout_handles_api_failure_gracefully(): void
    {
        Mail::fake();
        config([
            'services.payos.payout_client_id' => 'payout-client-id',
            'services.payos.payout_api_key' => 'payout-api-key',
            'services.payos.payout_checksum_key' => $this->payoutChecksumKey,
            'services.payos.auto_refund_late_payment' => true,
        ]);

        $payosOrderCode = 995551234;

        Http::fake([
            'https://api-merchant.payos.vn/v2/payment-requests' => Http::response([
                'code' => '00',
                'desc' => 'success',
                'data' => [
                    'bin' => '970422',
                    'accountNumber' => '0123456789',
                    'accountName' => 'CGV CINEMAS',
                    'amount' => 135000,
                    'description' => 'CGV51234',
                    'orderCode' => $payosOrderCode,
                    'qrCode' => '00020101021238570010A000000727',
                    'checkoutUrl' => 'https://pay.payos.vn/web/auto-refund',
                ],
            ], 200),
            'https://api-merchant.payos.vn/v1/payouts' => Http::sequence()
                ->push([
                    'code' => '00',
                    'desc' => 'success',
                    'data' => [
                        'id' => 'payout-auto-99555',
                        'referenceId' => 'RF-LATE-51234',
                        'approvalState' => 'COMPLETED',
                    ],
                ], 200)
                ->push([
                    'code' => '20',
                    'desc' => 'Số dư tài khoản chi không đủ',
                ], 400),
        ]);

        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['D6'], 'combo_quantities' => []])->assertOk();
        $holdOrderId = $hold->json('orderCode');
        $this->get('/booking/SC-101/payment')->assertOk();

        // Cho hết hạn giữ chỗ
        Carbon::setTestNow($this->frozenMonday->copy()->addMinutes(15));
        app(BookingService::class)->releaseExpiredHolds('SC-101');

        // Webhook báo PAID trễ -> tự động gọi POST /v1/payouts và chuyển hẳn sang 'Hoàn tiền'!
        $webhookData = [
            'accountNumber' => '0123456789',
            'amount' => 135000,
            'code' => '00',
            'counterAccountBankId' => '970422',
            'counterAccountBankName' => 'MB Bank',
            'counterAccountName' => 'NGUYEN MINH ANH',
            'counterAccountNumber' => '0909123456',
            'currency' => 'VND',
            'desc' => 'success',
            'description' => 'CGV51234',
            'orderCode' => $payosOrderCode,
            'paymentLinkId' => 'link-auto-995',
        ];
        $this->postJson('/payos/webhook', [
            'code' => '00',
            'desc' => 'success',
            'success' => true,
            'data' => $webhookData,
            'signature' => $this->signPayosWebhook($webhookData),
        ])->assertOk()->assertJson([
            'latePayment' => true,
            'orderStatus' => DonHang::STATUS_REFUNDED,
        ]);

        Http::assertSent(function (HttpClientRequest $req): bool {
            return str_contains($req->url(), '/v1/payouts')
                && $req->hasHeader('x-client-id', 'payout-client-id')
                && $req->hasHeader('x-api-key', 'payout-api-key')
                && $req->hasHeader('x-idempotency-key')
                && $req->hasHeader('x-signature')
                && (int) ($req['amount'] ?? 0) === 135000
                && ($req['toBin'] ?? '') === '970422'
                && ($req['toAccountNumber'] ?? '') === '0909123456';
        });

        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $holdOrderId,
            'trang_thai' => DonHang::STATUS_REFUNDED,
            'so_tien_da_hoan' => 135000,
            'so_tien_can_hoan' => 0,
            'trang_thai_cong' => 'AUTO_REFUNDED',
        ]);
        $this->assertDatabaseHas('giaodich', [
            'ma_don' => $holdOrderId,
            'loai_giao_dich' => GiaoDich::TYPE_REFUND,
            'payos_payout_id' => 'payout-auto-99555',
            'trang_thai' => 'Thành công',
        ]);

        // Test trường hợp payOS Payout trả lỗi (số dư không đủ) khi NV01 hoàn đơn mẫu -> KHÔNG nhả ghế, ghi log 'Cần hoàn thủ công'
        Carbon::setTestNow($this->frozenMonday);
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        $this->post('/ops/refund', [
            'ticket_code' => 'DH20261130-01',
            'reason' => 'Khách yêu cầu hoàn về ngân hàng',
            'refund_method' => 'payOS Payout (Tự động)',
            'bank_bin' => '970422',
            'bank_account' => '0909123456',
            'bank_account_name' => 'NGUYEN MINH ANH',
        ])->assertSessionHas('toast_error');

        // Đơn vẫn ở Đã thanh toán và ghế D4 vẫn Đã bán vì lệnh chi bị payOS từ chối!
        $this->assertDatabaseHas('don_hang', ['ma_don' => 'DH20261130-01', 'trang_thai' => DonHang::STATUS_PAID]);
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-D4', 'trang_thai' => 'Đã bán']);
        $this->assertDatabaseHas('giaodich', [
            'ma_don' => 'DH20261130-01',
            'trang_thai' => 'Cần hoàn thủ công',
        ]);
    }

    public function test_sandbox_gateway_late_payment_and_manager_threshold_and_admin_report_filtering(): void
    {
        Mail::fake();
        /** @var SandboxGatewayService $gw */
        $gw = app(SandboxGatewayService::class);

        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        // 1. Sandbox Gateway nhận callback PAID sau khi đơn giữ chỗ đã Hết hạn -> Cần hoàn tiền
        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['F2'], 'combo_quantities' => []])->assertOk();
        $lateOrderId = $hold->json('orderCode');
        $this->post('/booking/SC-101/gateway', ['payment_method' => 'MoMo / ZaloPay'])->assertRedirect();
        $lateOrder = DonHang::findOrFail($lateOrderId);

        Carbon::setTestNow($this->frozenMonday->copy()->addMinutes(12));
        app(BookingService::class)->releaseExpiredHolds('SC-101');

        $sigPaid = $gw->buildSignature($lateOrderId, (int) $lateOrder->tong_thanh_toan, 'PAID', (string) $lateOrder->ma_tra_cuu_cong);
        $this->postJson('/payment/gateway/webhook', [
            'order_id' => $lateOrderId,
            'status' => 'PAID',
            'amount' => (int) $lateOrder->tong_thanh_toan,
            'reference' => $lateOrder->ma_tra_cuu_cong,
            'signature' => $sigPaid,
        ])->assertOk()->assertJson([
            'latePayment' => true,
            'status' => 'LATE_PAYMENT_REFUND_REQUIRED',
            'orderStatus' => DonHang::STATUS_NEEDS_REFUND,
        ]);

        // 2. Đơn giá trị > 500.000 đ (NGUONG_DUYET_HOAN): NV01 bị chặn yêu cầu Quản lý rạp, QL01 hoàn thành công!
        Carbon::setTestNow($this->frozenMonday);
        $bigOrder = app(BookingService::class)->completeOrder([
            'ma_suat' => 'SC-101',
            'ma_kh' => 'KH01',
            'seats' => ['C1', 'C2', 'C3', 'C4'], // 4 x 135k = 540.000 đ > 500.000 đ
            'combo_quantities' => [],
            'payment_method' => 'Tiền mặt tại quầy',
            'is_pos' => true,
        ]);

        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));
        $this->post('/ops/refund', [
            'ticket_code' => $bigOrder->ma_don,
            'reason' => 'Đơn nhóm hủy lịch',
            'refund_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_error');

        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));
        $this->post('/ops/refund', [
            'ticket_code' => $bigOrder->ma_don,
            'reason' => 'Quản lý duyệt hoàn đơn > 500k',
            'refund_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_success');

        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $bigOrder->ma_don,
            'trang_thai' => DonHang::STATUS_REFUNDED,
            'so_tien_da_hoan' => 540000,
        ]);
        $this->assertDatabaseHas('giaodich', [
            'ma_don' => $bigOrder->ma_don,
            'ma_ql_duyet' => 'QL01',
            'trang_thai' => 'Thành công',
        ]);

        // 3. Báo cáo Admin lọc được chính xác 'Hoàn tiền' và 'Cần hoàn tiền', xuất CSV đầy đủ cột mới
        $repRefund = $this->get('/admin/reports?ostatus='.urlencode('Hoàn tiền'))->assertOk();
        $repRefund->assertSee($bigOrder->ma_don);
        $repRefund->assertDontSee('DH20261130-01');

        $repLate = $this->get('/admin/reports?ostatus='.urlencode('Cần hoàn tiền'))->assertOk();
        $repLate->assertSee($lateOrderId);
        $repLate->assertSee('Cần hoàn tiền');

        $csv = $this->get('/admin/reports/export-csv')->assertOk()->getContent();
        $this->assertStringContainsString('CAN_HOAN_TIEN', $csv);
        $this->assertStringContainsString('HOAN_VE', $csv);
        $this->assertStringContainsString($lateOrderId, $csv);
        $this->assertStringContainsString($bigOrder->ma_don, $csv);
    }

    public function test_payos_citad_bank_code_normalizes_to_napas_bin_and_remembers_customer_bank_account(): void
    {
        Mail::fake();
        $payosOrderCode = 998877665;

        Http::fake([
            'https://api-merchant.payos.vn/v2/payment-requests' => Http::response([
                'code' => '00',
                'desc' => 'success',
                'data' => [
                    'bin' => '970422',
                    'accountNumber' => '0332413319',
                    'accountName' => 'CGV CINEMAS',
                    'amount' => 135000,
                    'description' => 'CGV77665',
                    'orderCode' => $payosOrderCode,
                    'qrCode' => '00020101021238570010A000000727',
                    'checkoutUrl' => 'https://pay.payos.vn/web/citad-test',
                ],
            ], 200),
        ]);

        // KH01 đặt vé và thanh toán payOS; webhook trả mã CITAD 8 số 01201001 (VietinBank) kèm counterAccountBankName = null
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['B6'], 'combo_quantities' => []])->assertOk();
        $orderId1 = $hold->json('orderCode');
        $this->get('/booking/SC-101/payment')->assertOk();

        $webhookData = [
            'accountNumber' => '0332413319',
            'amount' => 135000,
            'code' => '00',
            'counterAccountBankId' => '01201001', // CITAD VietinBank giống thực tế payOS
            'counterAccountBankName' => null,
            'counterAccountName' => null,
            'counterAccountNumber' => '106882513039',
            'currency' => 'VND',
            'desc' => 'success',
            'description' => 'CGV77665',
            'orderCode' => $payosOrderCode,
            'paymentLinkId' => 'link-citad-998',
        ];
        $this->postJson('/payos/webhook', [
            'code' => '00',
            'desc' => 'success',
            'success' => true,
            'data' => $webhookData,
            'signature' => $this->signPayosWebhook($webhookData),
        ])->assertOk();

        // Hệ thống tự quy đổi 01201001 -> 970415 (VietinBank) và lưu nhớ cho cả DonHang lẫn KhachHang
        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $orderId1,
            'tai_khoan_hoan_bin' => '970415',
            'tai_khoan_hoan_so' => '106882513039',
        ]);
        $this->assertDatabaseHas('khach_hang', [
            'ma_kh' => 'KH01',
            'tai_khoan_hoan_bin' => '970415',
            'tai_khoan_hoan_so' => '106882513039',
        ]);

        // Mở trang /ops/refund cho đơn 1: dropdown tự chọn sẵn 970415 (VietinBank) & điền STK 106882513039
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));
        $refundHtml = $this->get('/ops/refund?q='.$orderId1)->assertOk()->getContent();
        $this->assertStringContainsString('106882513039', $refundHtml);
        $this->assertMatchesRegularExpression('/<option\s+value="970415"\s+selected/i', $refundHtml);

        // Nhân viên hoàn đơn 1 kèm tên chủ tài khoản -> hệ thống nhớ luôn tên chủ TK cho đơn sau của KH01
        $this->post('/ops/refund', [
            'ticket_code' => $orderId1,
            'reason' => 'Khách đổi lịch / sai suất',
            'refund_method' => 'Chuyển khoản ngân hàng (thủ công)',
            'bank_bin' => '970415',
            'bank_account' => '106882513039',
            'bank_account_name' => 'NGUYEN MINH ANH',
        ])->assertSessionHas('toast_success');

        $this->assertDatabaseHas('khach_hang', [
            'ma_kh' => 'KH01',
            'tai_khoan_hoan_bin' => '970415',
            'tai_khoan_hoan_so' => '106882513039',
            'tai_khoan_hoan_ten' => 'NGUYEN MINH ANH',
        ]);

        // Đơn thứ 2 của KH01 (không trả counterAccount) vẫn tự gợi ý & điền sẵn STK + VietinBank + NGUYEN MINH ANH!
        $order2 = app(BookingService::class)->completeOrder([
            'ma_suat' => 'SC-101',
            'ma_kh' => 'KH01',
            'seats' => ['B7'],
            'combo_quantities' => [],
            'payment_method' => 'VietQR / Ngân hàng (payOS)',
            'is_pos' => true,
        ]);
        $refundHtml2 = $this->get('/ops/refund?q='.$order2->ma_don)->assertOk()->getContent();
        $this->assertStringContainsString('106882513039', $refundHtml2);
        $this->assertStringContainsString('NGUYEN MINH ANH', $refundHtml2);
        $this->assertMatchesRegularExpression('/<option\s+value="970415"\s+selected/i', $refundHtml2);
    }
}
