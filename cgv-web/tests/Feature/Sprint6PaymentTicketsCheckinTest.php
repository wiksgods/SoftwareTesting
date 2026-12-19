<?php

namespace Tests\Feature;

use App\Mail\TicketConfirmationMail;
use App\Models\DonHang;
use App\Models\GiaoDichThanhToan;
use App\Models\Ve;
use App\Services\SandboxGatewayService;
use Carbon\Carbon;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Sprint6PaymentTicketsCheckinTest extends TestCase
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

    public function test_tt01_displays_method_amount_order_redirects_to_sandbox_and_cancel_returns_to_same_order(): void
    {
        $hold = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['D6', 'D7'],
            'combo_quantities' => [],
            'voucher_code' => '',
        ])->assertOk();
        $orderId = $hold->json('orderCode');

        $payPage = $this->get('/booking/SC-101/payment')->assertOk();
        $payPage->assertSee($orderId);
        $payPage->assertSee('270.000 đ');
        $payPage->assertSee('Trả tiền qua cổng thử nghiệm');

        // Chuyển tới cổng sandbox
        $start = $this->post('/booking/SC-101/gateway', [
            'payment_method' => 'MoMo / ZaloPay',
            'voucher_code' => '',
        ]);
        $start->assertRedirect(route('gateway.sandbox', $orderId));

        $gateway = $this->get(route('gateway.sandbox', $orderId))->assertOk();
        $gateway->assertSee($orderId);
        $gateway->assertSee('MoMo / ZaloPay');
        $gateway->assertSee('270.000 đ');
        $gateway->assertSee(route('gateway.cancel', $orderId), false);

        // Hủy ở cổng -> quay về ĐÚNG đơn đó với lựa chọn tiếp theo và ghế vẫn giữ
        $cancel = $this->get(route('gateway.cancel', $orderId));
        $cancel->assertRedirect(route('booking.payment', 'SC-101'));

        $afterCancel = $this->get('/booking/SC-101/payment')->assertOk();
        $afterCancel->assertSee($orderId);
        $afterCancel->assertSee('id="gateway-cancel-banner"', false);
        $afterCancel->assertSee('Trả tiền qua cổng thử nghiệm');
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-D6', 'trang_thai' => 'Đang giữ', 'ma_don' => $orderId]);
    }

    public function test_tt02_server_verifies_amount_and_signature_and_is_idempotent_on_duplicate_callbacks(): void
    {
        Mail::fake();

        $hold = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['D6', 'D7'],
            'combo_quantities' => [],
            'voucher_code' => '',
        ])->assertOk();
        $orderId = $hold->json('orderCode');

        $this->post('/booking/SC-101/gateway', ['payment_method' => 'MoMo / ZaloPay', 'voucher_code' => ''])
            ->assertRedirect(route('gateway.sandbox', $orderId));
        $order = DonHang::findOrFail($orderId);

        /** @var SandboxGatewayService $gw */
        $gw = app(SandboxGatewayService::class);
        $ref = (string) $order->ma_tra_cuu_cong;

        // 1. Giả mạo sai số tiền -> máy chủ từ chối, không xuất vé
        $badAmountSig = $gw->buildSignature($orderId, 1000, 'PAID', $ref);
        $this->postJson('/payment/gateway/webhook', [
            'order_id' => $orderId,
            'status' => 'PAID',
            'amount' => 1000,
            'reference' => $ref,
            'signature' => $badAmountSig,
        ])->assertStatus(422)->assertJson(['ok' => false, 'status' => 'FAILED']);

        $this->assertDatabaseHas('don_hang', ['ma_don' => $orderId, 'trang_thai' => 'Chờ thanh toán']);
        $this->assertSame(0, GiaoDichThanhToan::where('ma_don', $orderId)->where('trang_thai', 'Thành công')->count());

        // 2. Khách đóng trình duyệt -> webhook chuẩn gửi về lần 1, lặp webhook lần 2, user confirm lại lần 3:
        //    chỉ ghi ĐÚNG 1 khoản thu Thành công và 1 bộ vé (D6, D7)
        $validSig = $gw->buildSignature($orderId, 270000, 'PAID', $ref);
        $this->postJson('/payment/gateway/webhook', [
            'order_id' => $orderId,
            'status' => 'PAID',
            'amount' => 270000,
            'reference' => $ref,
            'signature' => $validSig,
        ])->assertOk()->assertJson(['ok' => true, 'status' => 'PAID']);

        $this->postJson('/payment/gateway/webhook', [
            'order_id' => $orderId,
            'status' => 'PAID',
            'amount' => 270000,
            'reference' => $ref,
            'signature' => $validSig,
        ])->assertOk()->assertJson(['ok' => true, 'alreadyPaid' => true]);

        $this->post('/payment/gateway/'.$orderId.'/confirm', [
            'status' => 'PAID',
            'amount' => 270000,
            'reference' => $ref,
            'signature' => $validSig,
        ])->assertRedirect(route('gateway.result', $orderId));

        $this->assertDatabaseHas('don_hang', ['ma_don' => $orderId, 'trang_thai' => 'Đã thanh toán']);
        $this->assertSame(1, GiaoDichThanhToan::where('ma_don', $orderId)->where('loai_giao_dich', 'Thanh toán')->where('trang_thai', 'Thành công')->count());
        $this->assertSame(2, Ve::where('ma_don', $orderId)->where('trang_thai', 'Đã bán')->count());
    }

    public function test_tt03_renders_failed_and_pending_states_maintains_seat_on_pending_and_reconciles(): void
    {
        Mail::fake();
        /** @var SandboxGatewayService $gw */
        $gw = app(SandboxGatewayService::class);

        // Kịch bản A: Thất bại -> hiện trạng thái Thất bại riêng & nút thử lại
        $holdFail = $this->postJson('/booking/SC-101/hold', ['seats' => ['F2'], 'combo_quantities' => []])->assertOk();
        $orderFail = $holdFail->json('orderCode');
        $this->post('/booking/SC-101/gateway', ['payment_method' => 'ATM / Visa / Mastercard'])->assertRedirect();
        $orderFailModel = DonHang::findOrFail($orderFail);
        $sigFail = $gw->buildSignature($orderFail, (int) $orderFailModel->tong_thanh_toan, 'FAILED', (string) $orderFailModel->ma_tra_cuu_cong);

        $this->post('/payment/gateway/'.$orderFail.'/confirm', [
            'status' => 'FAILED',
            'amount' => (int) $orderFailModel->tong_thanh_toan,
            'reference' => $orderFailModel->ma_tra_cuu_cong,
            'signature' => $sigFail,
            'reason' => 'Ngân hàng từ chối giao dịch.',
        ])->assertRedirect(route('gateway.result', $orderFail));

        $failPage = $this->get(route('gateway.result', $orderFail))->assertOk();
        $failPage->assertSee('id="payment-result-failed"', false);
        $failPage->assertSee('Ngân hàng từ chối giao dịch.');
        $failPage->assertSee('Thử lại thanh toán');
        $this->post('/booking/SC-101/release')->assertRedirect();

        // Kịch bản B: Chờ xác nhận cổng (đã trừ tiền) -> hiển thị mã tra cứu, duy trì ghế qua mốc 15p & đối soát PAID
        $holdPend = $this->postJson('/booking/SC-101/hold', ['seats' => ['C7', 'C8'], 'combo_quantities' => []])->assertOk();
        $orderPend = $holdPend->json('orderCode');
        $this->post('/booking/SC-101/gateway', ['payment_method' => 'MoMo / ZaloPay'])->assertRedirect();
        $orderPendModel = DonHang::findOrFail($orderPend);
        $refPend = (string) $orderPendModel->ma_tra_cuu_cong;
        $sigPend = $gw->buildSignature($orderPend, (int) $orderPendModel->tong_thanh_toan, 'PENDING_GATEWAY', $refPend);

        $this->post('/payment/gateway/'.$orderPend.'/confirm', [
            'status' => 'PENDING_GATEWAY',
            'amount' => (int) $orderPendModel->tong_thanh_toan,
            'reference' => $refPend,
            'signature' => $sigPend,
        ])->assertRedirect(route('gateway.result', $orderPend));

        $pendPage = $this->get(route('gateway.result', $orderPend))->assertOk();
        $pendPage->assertSee('id="payment-result-pending"', false);
        $pendPage->assertSee($refPend);
        $pendPage->assertSee('C7, C8');
        $this->assertDatabaseHas('don_hang', ['ma_don' => $orderPend, 'trang_thai' => 'Chờ cổng thanh toán']);

        // Sau 15 phút: đơn Chờ cổng thanh toán vẫn duy trì ghế, KHÔNG tự nhả mất ghế khách đã bị trừ tiền
        Carbon::setTestNow($this->frozenMonday->copy()->addMinutes(15));
        $this->get('/booking/SC-101/seats')->assertOk();
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-C7', 'trang_thai' => 'Đang giữ', 'ma_don' => $orderPend]);

        // Đối soát xác nhận đã thu tiền -> phát vé thành công (#payment-result-success)
        $this->post('/payment/gateway/'.$orderPend.'/reconcile', ['gateway_truth' => 'PAID'])
            ->assertRedirect(route('gateway.result', $orderPend));

        $successPage = $this->get(route('gateway.result', $orderPend))->assertOk();
        $successPage->assertSee('id="payment-result-success"', false);
        $this->assertDatabaseHas('don_hang', ['ma_don' => $orderPend, 'trang_thai' => 'Đã thanh toán']);
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-C7', 'trang_thai' => 'Đã bán', 'ma_don' => $orderPend]);
    }

    public function test_ve01_tickets_render_distinct_qr_per_seat_persist_after_relogin_and_block_other_users(): void
    {
        Mail::fake();

        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['D6', 'D7'], 'combo_quantities' => []])->assertOk();
        $orderId = $hold->json('orderCode');

        $this->post('/booking/SC-101/complete', ['payment_method' => 'MoMo / ZaloPay', 'demo_simulate' => '1'])
            ->assertRedirectContains('/tickets');

        $tickets = Ve::where('ma_don', $orderId)->get()->keyBy('ma_ghe');
        $qrD6 = $tickets['P03-D6']->ma_qr;
        $qrD7 = $tickets['P03-D7']->ma_qr;
        $this->assertNotSame($qrD6, $qrD7);

        // Đăng xuất rồi đăng nhập lại đúng chủ tài khoản vẫn mở được 2 QR riêng từng ghế
        $this->post('/auth/logout')->assertRedirect(route('auth.login'));
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $page = $this->get('/tickets?ticket='.$orderId)->assertOk();
        $page->assertSee('id="active-qr-showcase"', false);
        $page->assertSee('id="qr-seat-switcher"', false);
        $page->assertSee($qrD6, false);
        $page->assertSee($qrD7, false);
        $page->assertSee('Ghế D6');
        $page->assertSee('Ghế D7');
        $page->assertSee('Lật Mặt 8');
        $page->assertSee('CGV Hùng Vương Plaza');
        $page->assertSee('Phòng 03');

        $switchedPage = $this->get('/tickets?ticket='.$orderId.'&qr='.urlencode($qrD7))->assertOk();
        $switchedPage->assertSeeInOrder(['id="active-qr-code-text"', $qrD7], false);

        // Tài khoản khác (quocbao / KH02) không thể xem lịch sử hoặc mở trực tiếp vé của KH01
        $this->post('/auth/logout')->assertRedirect(route('auth.login'));
        $this->post('/auth/login', ['identifier' => 'quocbao@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $otherHistory = $this->get('/tickets')->assertOk();
        $otherHistory->assertDontSee($orderId);
        $this->get('/tickets?ticket='.$orderId)->assertForbidden();
    }

    public function test_ve02_sends_confirmation_email_with_order_details_and_resends_without_duplicating(): void
    {
        Mail::fake();

        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['D6', 'D7'], 'combo_quantities' => []])->assertOk();
        $orderId = $hold->json('orderCode');

        $this->post('/booking/SC-101/complete', ['payment_method' => 'MoMo / ZaloPay', 'demo_simulate' => '1'])
            ->assertRedirectContains('/tickets');

        Mail::assertSent(TicketConfirmationMail::class, function (TicketConfirmationMail $mail) use ($orderId) {
            $html = $mail->render();

            return $mail->hasTo('minhanh@gmail.com')
                && str_contains($html, $orderId)
                && str_contains($html, 'D6, D7')
                && str_contains($html, '270.000 đ')
                && str_contains($html, 'tickets?ticket='.$orderId);
        });
        $this->assertDatabaseHas('don_hang', ['ma_don' => $orderId, 'email_gui_trang_thai' => 'Đã gửi']);

        // Giả lập thư bị lỗi lúc mua (đơn & vé vẫn tạo 1 lần), sau đó bấm Gửi lại email không sinh thêm đơn/vé
        $orderCountBefore = DonHang::count();
        DonHang::where('ma_don', $orderId)->update([
            'email_gui_trang_thai' => 'Gửi lỗi',
            'email_gui_loi' => 'SMTP connection timeout',
        ]);

        $ticketCountBefore = Ve::where('ma_don', $orderId)->count();
        Mail::fake();
        $this->post('/tickets/'.$orderId.'/resend-email')
            ->assertRedirect(route('tickets.index', ['ticket' => $orderId]))
            ->assertSessionHas('toast_success');

        Mail::assertSent(TicketConfirmationMail::class, 1);
        $this->assertDatabaseHas('don_hang', ['ma_don' => $orderId, 'email_gui_trang_thai' => 'Đã gửi', 'email_gui_loi' => null]);
        $this->assertSame($orderCountBefore, DonHang::count());
        $this->assertSame($ticketCountBefore, Ve::where('ma_don', $orderId)->count());
    }

    public function test_ve03_checkin_marks_single_seat_only_allows_sibling_and_rejects_bad_scans(): void
    {
        Mail::fake();

        // Khách đặt 2 ghế D6, D7 trên SC-101
        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['D6', 'D7'], 'combo_quantities' => []])->assertOk();
        $orderId = $hold->json('orderCode');
        $this->post('/booking/SC-101/complete', ['payment_method' => 'MoMo / ZaloPay', 'demo_simulate' => '1'])
            ->assertRedirectContains('/tickets');

        // Khách thêm 1 đơn hủy để thử quét vé đã hủy
        $holdCan = $this->postJson('/booking/SC-101/hold', ['seats' => ['F3'], 'combo_quantities' => []])->assertOk();
        $orderCanId = $holdCan->json('orderCode');
        $this->post('/booking/SC-101/complete', ['payment_method' => 'MoMo / ZaloPay', 'demo_simulate' => '1']);
        $canceledQr = Ve::where('ma_don', $orderCanId)->value('ma_qr');

        $qrD6 = Ve::where('ma_don', $orderId)->where('ma_ghe', 'P03-D6')->value('ma_qr');
        $qrD7 = Ve::where('ma_don', $orderId)->where('ma_ghe', 'P03-D7')->value('ma_qr');

        // Hoàn đơn thứ hai để lấy vé đã hủy hợp lệ
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])->assertRedirect(route('ops.overview'));
        $this->post('/ops/refund', ['ticket_code' => $orderCanId, 'reason' => 'Khách hủy thử', 'refund_method' => 'Tiền mặt tại quầy'])
            ->assertSessionHas('toast_success');

        // Nhân viên soát vé NV02 vào quầy kiểm soát
        $this->post('/auth/login', ['identifier' => 'NV02', 'password' => 'cgv2026demo'])->assertRedirect(route('ops.overview'));

        // 1. Quét D6 -> CHỈ D6 thành Đã sử dụng; D7 cùng đơn vẫn giữ Đã bán
        $this->post('/ops/checkin', ['action' => 'admit', 'scan_code' => $qrD6, 'showtime_id' => 'SC-101'])
            ->assertSessionHas('toast_success');
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-D6', 'trang_thai' => 'Đã sử dụng']);
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-D7', 'trang_thai' => 'Đã bán']);

        // 2. Quét lặp D6 -> bị từ chối và ghi lịch sử từ chối
        $this->post('/ops/checkin', ['action' => 'admit', 'scan_code' => $qrD6, 'showtime_id' => 'SC-101'])
            ->assertSessionHas('toast_error');
        $this->assertDatabaseHas('nhat_ky_soat_ve', ['ma_ve' => $qrD6, 'cho_phep' => false]);

        // 3. Quét ghế D7 cùng đơn -> VẪN ĐƯỢC VÀO
        $this->post('/ops/checkin', ['action' => 'admit', 'scan_code' => $qrD7, 'showtime_id' => 'SC-101'])
            ->assertSessionHas('toast_success');
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-D7', 'trang_thai' => 'Đã sử dụng']);

        // 4. Quét mã lạ, vé hủy và sai suất đều bị từ chối kèm lý do
        $this->post('/ops/checkin', ['action' => 'admit', 'scan_code' => 'QR-LA-999999'])
            ->assertSessionHas('toast_error');
        $this->post('/ops/checkin', ['action' => 'admit', 'scan_code' => $canceledQr])
            ->assertSessionHas('toast_error');
        $this->post('/ops/checkin', ['action' => 'admit', 'scan_code' => 'VE-88412', 'showtime_id' => 'SC-201'])
            ->assertSessionHas('toast_error');

        $checkinView = $this->get('/ops/checkin')->assertOk();
        $checkinView->assertSee('QR-LA-999999');
        $checkinView->assertSee('Từ chối');
    }

    public function test_ve04_customer_support_rules_and_staff_refund_enforces_permission_showtime_scan_reason_and_once(): void
    {
        Mail::fake();

        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['D6', 'D7'], 'combo_quantities' => []])->assertOk();
        $orderId = $hold->json('orderCode');
        $this->post('/booking/SC-101/complete', ['payment_method' => 'MoMo / ZaloPay', 'demo_simulate' => '1'])
            ->assertRedirectContains('/tickets');

        // Khách thấy điều kiện hoàn & gửi yêu cầu hỗ trợ theo mã đơn
        $ticketView = $this->get('/tickets?ticket='.$orderId)->assertOk();
        $ticketView->assertSee('id="ticket-support-policy"', false);
        $ticketView->assertSee('2 giờ');
        $ticketView->assertSee($orderId);

        $this->post('/tickets/'.$orderId.'/support', ['support_reason' => 'Khách bận việc gia đình'])
            ->assertSessionHas('toast_success');
        $this->assertDatabaseHas('don_hang', ['ma_don' => $orderId, 'yeu_cau_ho_tro' => 'Khách bận việc gia đình']);

        // 1. Nhân viên soát vé NV02 KHÔNG có quyền BAN_VE_HOAN_VE -> bị chặn
        $this->post('/auth/login', ['identifier' => 'NV02', 'password' => 'cgv2026demo'])->assertRedirect(route('ops.overview'));
        $this->post('/ops/refund', ['ticket_code' => $orderId, 'reason' => 'Thử trái quyền', 'refund_method' => 'Tiền mặt tại quầy'])
            ->assertForbidden();

        // 2. Nhân viên POS NV01 thấy yêu cầu từ khách & kiểm tra điều kiện
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])->assertRedirect(route('ops.overview'));
        $refundPage = $this->get('/ops/refund?q='.$orderId)->assertOk();
        $refundPage->assertSee('Khách bận việc gia đình');

        // Thiếu lý do -> từ chối
        $this->post('/ops/refund', ['ticket_code' => $orderId, 'reason' => '', 'refund_method' => 'Tiền mặt tại quầy'])
            ->assertSessionHas('toast_error');

        // Dưới 2 giờ trước giờ chiếu -> từ chối
        $showtimeStart = Carbon::tomorrow('Asia/Ho_Chi_Minh')->setTime(19, 45, 0);
        Carbon::setTestNow($showtimeStart->copy()->subMinutes(90));
        $this->post('/ops/refund', ['ticket_code' => $orderId, 'reason' => 'Quá sát giờ', 'refund_method' => 'Tiền mặt tại quầy'])
            ->assertSessionHas('toast_error');

        // Khôi phục thời gian > 2 giờ trước giờ chiếu -> hoàn thành công ĐÚNG 1 LẦN
        Carbon::setTestNow($this->frozenMonday);
        $this->post('/ops/refund', ['ticket_code' => $orderId, 'reason' => 'Khách bận việc gia đình', 'refund_method' => 'Tiền mặt tại quầy'])
            ->assertSessionHas('toast_success');

        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $orderId,
            'trang_thai' => 'Hoàn tiền',
            'so_tien_da_hoan' => 270000,
        ]);
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-D6', 'trang_thai' => 'Trống', 'ma_don' => null, 'ma_qr' => null]);
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-D7', 'trang_thai' => 'Trống', 'ma_don' => null, 'ma_qr' => null]);
        $this->assertSame(1, GiaoDichThanhToan::where('ma_don', $orderId)->where('loai_giao_dich', 'Hoàn tiền')->count());

        // Thử hoàn lại lần 2 phải bị từ chối
        $this->post('/ops/refund', ['ticket_code' => $orderId, 'reason' => 'Hoàn trùng', 'refund_method' => 'Tiền mặt tại quầy'])
            ->assertSessionHas('toast_error');
        $this->assertSame(1, GiaoDichThanhToan::where('ma_don', $orderId)->where('loai_giao_dich', 'Hoàn tiền')->count());
    }

    public function test_ve05_resend_ticket_email_accepts_custom_recipient_and_surfaces_smtp_error_reason(): void
    {
        Mail::fake();

        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['D6', 'D7'], 'combo_quantities' => []])->assertOk();
        $orderId = $hold->json('orderCode');
        $this->post('/booking/SC-101/complete', ['payment_method' => 'MoMo / ZaloPay', 'demo_simulate' => '1'])
            ->assertRedirectContains('/tickets');

        // Gửi lại sang địa chỉ email tùy chọn hợp lệ
        $this->post('/tickets/'.$orderId.'/resend-email', ['recipient_email' => 'backup.guest@gmail.com'])
            ->assertRedirect(route('tickets.index', ['ticket' => $orderId]))
            ->assertSessionHas('toast_success');

        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $orderId,
            'email_nhan_ve' => 'backup.guest@gmail.com',
            'email_gui_trang_thai' => 'Đã gửi',
        ]);
        Mail::assertSent(TicketConfirmationMail::class, fn ($m) => $m->hasTo('backup.guest@gmail.com'));

        // Email sai định dạng bị từ chối và không ghi đè email cũ
        $this->post('/tickets/'.$orderId.'/resend-email', ['recipient_email' => 'not-an-email'])
            ->assertRedirect(route('tickets.index', ['ticket' => $orderId]))
            ->assertSessionHas('toast_error');
        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $orderId,
            'email_nhan_ve' => 'backup.guest@gmail.com',
        ]);

        // Khi SMTP lỗi thật, lý do lỗi được ghi lại và hiển thị trên trang Vé của tôi
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP connection refused on port 587'));
        $this->post('/tickets/'.$orderId.'/resend-email')
            ->assertRedirect(route('tickets.index', ['ticket' => $orderId]))
            ->assertSessionHas('toast_error');

        $this->assertDatabaseHas('don_hang', [
            'ma_don' => $orderId,
            'email_gui_trang_thai' => 'Gửi lỗi',
            'email_gui_loi' => 'SMTP connection refused on port 587',
        ]);

        $this->get('/tickets?ticket='.$orderId)
            ->assertOk()
            ->assertSee('SMTP connection refused on port 587');
    }
}
