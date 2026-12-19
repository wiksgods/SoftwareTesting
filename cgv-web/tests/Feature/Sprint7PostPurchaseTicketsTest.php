<?php

namespace Tests\Feature;

use App\Mail\TicketConfirmationMail;
use App\Models\DonHang;
use App\Models\Ve;
use App\Services\SandboxGatewayService;
use Carbon\Carbon;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Sprint7PostPurchaseTicketsTest extends TestCase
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

    public function test_ls01_splits_upcoming_and_history_shows_card_metadata_and_hides_qr_for_pending_orders(): void
    {
        Mail::fake();
        /** @var SandboxGatewayService $gw */
        $gw = app(SandboxGatewayService::class);

        // 1. Đơn Sắp chiếu (đã thanh toán)
        $paidHold = $this->postJson('/booking/SC-101/hold', ['seats' => ['D6', 'D7'], 'combo_quantities' => []])->assertOk();
        $paidOrderId = $paidHold->json('orderCode');
        $this->post('/booking/SC-101/complete', ['payment_method' => 'MoMo / ZaloPay', 'demo_simulate' => '1'])
            ->assertRedirectContains('/tickets');

        // 2. Đơn Chờ xác nhận cổng
        session()->forget(['active_hold_order_id', 'booking_hold_token', 'booking_draft']);
        $gwHold = $this->postJson('/booking/SC-101/hold', ['seats' => ['F2'], 'combo_quantities' => []])->assertOk();
        $gwOrderId = $gwHold->json('orderCode');
        $this->post('/booking/SC-101/gateway', ['payment_method' => 'MoMo / ZaloPay'])->assertRedirect();
        $gwModel = DonHang::findOrFail($gwOrderId);
        $gwSig = $gw->buildSignature($gwOrderId, (int) $gwModel->tong_thanh_toan, 'PENDING_GATEWAY', (string) $gwModel->ma_tra_cuu_cong);
        $this->post('/payment/gateway/'.$gwOrderId.'/confirm', [
            'status' => 'PENDING_GATEWAY',
            'amount' => (int) $gwModel->tong_thanh_toan,
            'reference' => $gwModel->ma_tra_cuu_cong,
            'signature' => $gwSig,
        ])->assertRedirect(route('gateway.result', $gwOrderId));

        // 3. Đơn Chờ thanh toán (đang giữ ghế)
        session()->forget(['active_hold_order_id', 'booking_hold_token', 'booking_draft']);
        $pendingHold = $this->postJson('/booking/SC-101/hold', ['seats' => ['C7'], 'combo_quantities' => []])->assertOk();
        $pendingOrderId = $pendingHold->json('orderCode');

        // 4. Đơn Đã hủy / Đã hoàn (thuộc Lịch sử)
        session()->forget(['active_hold_order_id', 'booking_hold_token', 'booking_draft']);
        $cancelHold = $this->postJson('/booking/SC-101/hold', ['seats' => ['F3'], 'combo_quantities' => []])->assertOk();
        $canceledOrderId = $cancelHold->json('orderCode');
        $this->post('/booking/SC-101/complete', ['payment_method' => 'MoMo / ZaloPay', 'demo_simulate' => '1'])
            ->assertRedirectContains('/tickets');

        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])->assertRedirect(route('ops.overview'));
        $this->post('/ops/refund', ['ticket_code' => $canceledOrderId, 'reason' => 'Khách đổi kế hoạch', 'refund_method' => 'Tiền mặt tại quầy'])
            ->assertSessionHas('toast_success');

        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])->assertRedirect(route('home'));

        $page = $this->get('/tickets')->assertOk();
        $html = $page->getContent();

        $page->assertSee('id="tickets-upcoming-list"', false);
        $page->assertSee('id="tickets-history-list"', false);
        $page->assertSee('Chờ thanh toán · Chưa có QR');
        $page->assertSee('Chờ đối soát cổng · Chưa có QR');
        $page->assertSee('2 ghế (D6, D7)');
        $page->assertSee('CGV Hùng Vương Plaza');

        $upcomingPos = strpos($html, 'id="tickets-upcoming-list"');
        $historyPos = strpos($html, 'id="tickets-history-list"');
        $this->assertNotFalse($upcomingPos);
        $this->assertNotFalse($historyPos);
        $upcomingSlice = substr($html, $upcomingPos, $historyPos - $upcomingPos);
        $historySlice = substr($html, $historyPos);

        $this->assertStringContainsString($paidOrderId, $upcomingSlice);
        $this->assertStringContainsString($gwOrderId, $upcomingSlice);
        $this->assertStringContainsString($pendingOrderId, $upcomingSlice);
        $this->assertStringContainsString($canceledOrderId, $historySlice);

        // Đơn Chờ xác nhận cổng không hiển thị QR, có nhãn & link đối soát
        $gwDetail = $this->get('/tickets?status='.urlencode('Chờ xác nhận cổng'))->assertOk();
        $gwDetail->assertSee('id="ticket-no-qr-notice"', false);
        $gwDetail->assertSee((string) $gwModel->ma_tra_cuu_cong);
        $gwDetail->assertDontSee('id="active-qr-showcase"', false);
        $gwDetail->assertDontSee('id="per-seat-qr-grid"', false);

        // Đơn Chờ thanh toán không hiển thị QR, có nút Tiếp tục thanh toán
        $pendDetail = $this->get('/tickets?status='.urlencode('Chờ thanh toán'))->assertOk();
        $pendDetail->assertSee('id="ticket-no-qr-notice"', false);
        $pendDetail->assertSee('Tiếp tục thanh toán');
        $pendDetail->assertDontSee('id="active-qr-showcase"', false);
    }

    public function test_ls02_email_ticket_link_survives_session_expiry_and_switches_between_two_seat_qrs(): void
    {
        Mail::fake();

        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['D6', 'D7'], 'combo_quantities' => []])->assertOk();
        $orderId = $hold->json('orderCode');
        $this->post('/booking/SC-101/complete', ['payment_method' => 'MoMo / ZaloPay', 'demo_simulate' => '1'])
            ->assertRedirectContains('/tickets');

        $expectedTicketUrl = route('tickets.index', ['ticket' => $orderId]);
        Mail::assertSent(TicketConfirmationMail::class, function (TicketConfirmationMail $mail) use ($expectedTicketUrl) {
            $rendered = $mail->render();

            return str_contains($rendered, 'Xem vé') && str_contains($rendered, $expectedTicketUrl);
        });

        $tickets = Ve::where('ma_don', $orderId)->get()->keyBy('ma_ghe');
        $qrD6 = $tickets['P03-D6']->ma_qr;
        $qrD7 = $tickets['P03-D7']->ma_qr;

        // Phiên hết hạn (khách chưa đăng nhập) bấm link Xem vé trong email -> về Đăng nhập rồi tự quay lại đúng đơn
        $this->post('/auth/logout')->assertRedirect(route('auth.login'));
        $guestAttempt = $this->get('/tickets?ticket='.$orderId);
        $guestAttempt->assertRedirect(route('auth.login'));

        $loginAfterEmail = $this->post('/auth/login', [
            'identifier' => 'minhanh@gmail.com',
            'password' => 'cgv2026demo',
        ]);
        $loginAfterEmail->assertRedirect($expectedTicketUrl);

        // Mở đúng đơn, mặc định hiển thị QR ghế D6 và có bộ chuyển đổi qua lại D6 <-> D7
        $view1 = $this->get('/tickets?ticket='.$orderId)->assertOk();
        $view1->assertSee('id="active-qr-showcase"', false);
        $view1->assertSee('id="qr-seat-switcher"', false);
        $view1->assertSee($qrD6);
        $view1->assertSee($qrD7);
        $view1->assertSee('Ghế D6');
        $view1->assertSee('Ghế D7');

        // Chuyển sang QR ghế thứ 2 (D7) rồi quay lại D6
        $view2 = $this->get('/tickets?ticket='.$orderId.'&qr='.urlencode($qrD7))->assertOk();
        $view2Html = $view2->getContent();
        $showcasePos = strpos($view2Html, 'id="active-qr-showcase"');
        $switcherPos = strpos($view2Html, 'id="qr-seat-switcher"');
        $this->assertNotFalse($showcasePos);
        $this->assertNotFalse($switcherPos);
        $showcaseBlock = substr($view2Html, $showcasePos, $switcherPos - $showcasePos);
        $this->assertStringContainsString($qrD7, $showcaseBlock);
        $this->assertStringContainsString('Ghế D7', $showcaseBlock);

        // Nếu người khác (KH02) bấm nhầm đường dẫn vé -> bị từ chối 403
        $this->post('/auth/login', ['identifier' => 'quocbao@gmail.com', 'password' => 'cgv2026demo'])->assertRedirect(route('home'));
        $this->get('/tickets?ticket='.$orderId)->assertForbidden();
    }

    public function test_ls03_support_request_tracking_code_staff_progress_update_and_refund_visibility(): void
    {
        Mail::fake();

        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['D6', 'D7'], 'combo_quantities' => []])->assertOk();
        $orderId = $hold->json('orderCode');
        $this->post('/booking/SC-101/complete', ['payment_method' => 'MoMo / ZaloPay', 'demo_simulate' => '1'])
            ->assertRedirectContains('/tickets');

        // Khách chọn lý do hỗ trợ, gửi yêu cầu và nhận mã theo dõi HT-...
        $this->post('/tickets/'.$orderId.'/support', [
            'support_reason' => 'Hủy vé và hoàn tiền trước giờ chiếu',
            'support_note' => 'Kẹt lịch công tác đột xuất',
        ])->assertRedirect(route('tickets.index', ['ticket' => $orderId]))
            ->assertSessionHas('toast_success');

        $order = DonHang::findOrFail($orderId);
        $trackingCode = (string) $order->ma_yeu_cau;
        $this->assertStringStartsWith('HT-', $trackingCode);
        $this->assertSame('Đang chờ xử lý', $order->trang_thai_ho_tro);

        $customerView1 = $this->get('/tickets?ticket='.$orderId)->assertOk();
        $customerView1->assertSee('id="support-tracking-box"', false);
        $customerView1->assertSee($trackingCode);
        $customerView1->assertSee('Đang chờ xử lý');
        $customerView1->assertSee('Hủy vé và hoàn tiền trước giờ chiếu');
        $customerView1->assertSee('Kẹt lịch công tác đột xuất');

        // Nhân viên NV01 tra cứu theo mã theo dõi HT-..., cập nhật trạng thái hỗ trợ
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])->assertRedirect(route('ops.overview'));
        $staffLookup = $this->get('/ops/refund?q='.urlencode($trackingCode))->assertOk();
        $staffLookup->assertSee($orderId);
        $staffLookup->assertSee($trackingCode);

        $this->post('/ops/refund/support', [
            'code' => $trackingCode,
            'trang_thai_ho_tro' => 'Đang tiếp nhận',
            'phan_hoi_ho_tro' => 'Quầy đã tiếp nhận và đang kiểm tra điều kiện hoàn 100%.',
        ])->assertRedirect(route('ops.refund', ['q' => $orderId]))
            ->assertSessionHas('toast_success');

        // Khách nhìn thấy kết quả cập nhật từ nhân viên
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])->assertRedirect(route('home'));
        $customerView2 = $this->get('/tickets?ticket='.$orderId)->assertOk();
        $customerView2->assertSee('Đang tiếp nhận');
        $customerView2->assertSee('Quầy đã tiếp nhận và đang kiểm tra điều kiện hoàn 100%.');

        // Nhân viên NV01 thực hiện hoàn tiền -> tự chuyển trạng thái hỗ trợ sang Đã hoàn tiền & hiển thị số tiền hoàn cho khách
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])->assertRedirect(route('ops.overview'));
        $this->post('/ops/refund', [
            'ticket_code' => $orderId,
            'reason' => 'Khách đổi lịch / sai suất',
            'refund_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_success');

        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])->assertRedirect(route('home'));
        $customerView3 = $this->get('/tickets?ticket='.$orderId)->assertOk();
        $customerView3->assertSee('Đã hoàn tiền');
        $customerView3->assertSee('270.000 đ');
    }

    public function test_ls05_payment_history_is_displayed_on_tickets_page_and_scoped_to_customer(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        $hold = $this->postJson('/booking/SC-101/hold', ['seats' => ['D6', 'D7'], 'combo_quantities' => []])->assertOk();
        $orderId = $hold->json('orderCode');
        $this->post('/booking/SC-101/complete', ['payment_method' => 'VNPAY-QR', 'demo_simulate' => '1'])
            ->assertRedirectContains('/tickets');

        $html = $this->get('/tickets')->assertOk()->getContent();
        $historyPos = strpos($html, 'id="tickets-history-list"');
        $paymentPos = strpos($html, 'id="payment-history-list"');
        $paymentEnd = strpos($html, 'Hoạt động điểm gần đây');
        $this->assertNotFalse($historyPos);
        $this->assertNotFalse($paymentPos);
        $this->assertNotFalse($paymentEnd);
        $this->assertGreaterThan($historyPos, $paymentPos);

        $paymentSlice = substr($html, $paymentPos, $paymentEnd - $paymentPos);
        $this->assertStringContainsString('Lịch sử thanh toán', $paymentSlice);
        $this->assertStringContainsString('GD-20261130-9012', $paymentSlice);
        $this->assertStringContainsString('GD-20261015-7910', $paymentSlice);
        $this->assertStringContainsString('GD-20260922-6520', $paymentSlice);
        $this->assertStringContainsString($orderId, $paymentSlice);
        $this->assertStringContainsString('270.000 đ', $paymentSlice);

        // Khách khác (KH02) không được nhìn thấy giao dịch của KH01
        $kh02Html = $this->withSession([
            'auth_type' => 'customer',
            'auth_customer_id' => 'KH02',
            'auth_customer_name' => 'Lê Minh Tuấn',
        ])->get('/tickets')->assertOk()->getContent();
        $kh02PaymentPos = strpos($kh02Html, 'id="payment-history-list"');
        $kh02PaymentEnd = strpos($kh02Html, 'Hoạt động điểm gần đây');
        $this->assertNotFalse($kh02PaymentPos);
        $this->assertNotFalse($kh02PaymentEnd);
        $kh02PaymentSlice = substr($kh02Html, $kh02PaymentPos, $kh02PaymentEnd - $kh02PaymentPos);
        $this->assertStringNotContainsString('GD-20261130-9012', $kh02PaymentSlice);
        $this->assertStringNotContainsString('GD-20261015-7910', $kh02PaymentSlice);
        $this->assertStringNotContainsString($orderId, $kh02PaymentSlice);
    }
}
