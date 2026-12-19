<?php

namespace Tests\Feature;

use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CgvRoutesAndRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CgvDatabaseSeeder::class);
    }

    public function test_all_21_screens_render_successfully(): void
    {
        // Các trang xác thực mở cho khách chưa đăng nhập
        foreach (['/auth/login', '/auth/register', '/auth/forgot-password'] as $url) {
            $this->get($url)->assertStatus(200);
        }

        // Khu vực khách hàng yêu cầu đăng nhập khách hàng
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));
        foreach (['/', '/schedule', '/movie/PH01', '/booking/SC-101/seats', '/booking/SC-101/payment', '/tickets', '/promotions'] as $url) {
            $this->get($url)->assertStatus(200);
        }

        // Khu vực vận hành & quản trị theo quyền nhân viên / quản lý
        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));
        foreach ([
            '/ops',
            '/ops/pos',
            '/ops/concessions',
            '/ops/refund',
            '/ops/shift',
            '/ops/checkin',
            '/admin/movies',
            '/admin/rooms',
            '/admin/pricing',
            '/admin/people',
            '/admin/reports',
            '/admin/settings',
            '/admin/notifications',
        ] as $url) {
            $this->get($url)->assertStatus(200);
        }

        $this->get('/ops')
            ->assertStatus(200)
            ->assertSee('Vận hành')
            ->assertSee('Quản trị')
            ->assertSee(route('admin.movies'), false);

        $this->get('/admin/movies')
            ->assertStatus(200)
            ->assertSee('Phim &amp; lịch chiếu', false)
            ->assertSee('Cấu hình web', false);

        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $this->get('/')
            ->assertStatus(200)
            ->assertDontSee('Quản trị hệ thống')
            ->assertDontSee(route('admin.movies'), false);

        $this->get('/admin/movies')->assertStatus(403);
    }

    public function test_booking_and_refund_update_seat_inventory_atomically(): void
    {
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $post = $this->post('/booking/SC-101/complete', [
            'seats' => 'A1,A2',
            'payment_method' => 'VietQR / Ngân hàng (payOS)',
            'voucher_code' => '',
        ]);
        $post->assertRedirect();

        $this->assertDatabaseHas('ve', [
            'ma_suat' => 'SC-101',
            'ma_ghe' => 'P03-A1',
            'trang_thai' => 'Đã bán',
        ]);

        // Thử đặt lại đúng ghế A1 phải bị từ chối
        $dup = $this->post('/booking/SC-101/complete', [
            'seats' => 'A1',
            'payment_method' => 'VietQR / Ngân hàng (payOS)',
        ]);
        $dup->assertRedirect();
        $dup->assertSessionHas('toast_error');

        // Đăng nhập nhân viên POS để thực hiện hoàn vé mẫu VE-88412 (RB3)
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        $refund = $this->post('/ops/refund', [
            'ticket_code' => 'VE-88412',
            'reason' => 'Khách đổi lịch / sai suất',
            'refund_method' => 'Tiền mặt tại quầy',
        ]);
        $refund->assertRedirect();
        $refund->assertSessionHas('toast_success');

        $this->assertDatabaseHas('ve', [
            'ma_suat' => 'SC-101',
            'ma_ghe' => 'P03-D4',
            'trang_thai' => 'Trống',
        ]);
        $this->assertDatabaseHas('don_hang', [
            'ma_don' => 'DH20261130-01',
            'trang_thai' => 'Hoàn tiền',
        ]);
    }

    public function test_schedule_conflict_rb1_rejects_overlap_and_csv_export_works(): void
    {
        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));

        // SC-101 chiếu 19:45 - 21:57 ngày mai tại P03, dọn phòng 15p -> 22:00 xung đột, 22:20 hợp lệ
        $tomorrowDmy = now('Asia/Ho_Chi_Minh')->addDay()->format('d/m/Y');
        $conflict = $this->post('/admin/movies', [
            'action' => 'publish_schedule',
            'sched_movie' => 'PH01',
            'sched_room' => 'P03',
            'sched_date' => $tomorrowDmy,
            'sched_time' => '22:00',
        ]);
        $conflict->assertSessionHas('active_modal', 'schedule-conflict');

        $valid = $this->post('/admin/movies', [
            'action' => 'publish_schedule',
            'sched_movie' => 'PH01',
            'sched_room' => 'P03',
            'sched_date' => $tomorrowDmy,
            'sched_time' => '22:20',
        ]);
        $valid->assertSessionHas('toast_success');

        $csv = $this->get('/admin/reports/export-csv');
        $csv->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
    }

    public function test_auth_pos_concessions_checkin_and_admin_actions_persist_to_db(): void
    {
        // Login Staff NV01 để bán vé POS & F&B
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        // POS bán vé tại quầy
        $this->post('/ops/pos', [
            'ma_suat' => 'SC-101',
            'seats' => 'A3,A4',
            'combo_quantities' => ['CB01' => 1],
            'member_phone' => '0909123456',
            'payment_method' => 'Tiền mặt tại quầy',
        ])->assertSessionHas('toast_success');
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-A3', 'trang_thai' => 'Đã bán']);

        // Bán combo riêng 0 vé (RB5)
        $this->post('/ops/concessions', [
            'action' => 'create',
            'combo_quantities' => ['CB01' => 1, 'CB04' => 1],
            'payment_method' => 'Tiền mặt tại quầy F&B',
        ])->assertSessionHas('toast_success');

        // Soát vé QR (NV02 có quyền SOAT_VE)
        $this->post('/auth/login', ['identifier' => 'NV02', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));
        $this->post('/ops/checkin', ['action' => 'inspect', 'scan_code' => 'VE-88410'])
            ->assertSessionHas('active_modal', 'age-denied');
        $this->post('/ops/checkin', ['action' => 'admit', 'scan_code' => 'VE-88412'])
            ->assertSessionHas('toast_success');
        $this->assertDatabaseHas('ve', ['ma_suat' => 'SC-101', 'ma_ghe' => 'P03-D4', 'trang_thai' => 'Đã sử dụng']);

        // Đăng nhập Quản lý QL01 để sửa phòng & duyệt đối soát
        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));
        $this->post('/admin/rooms', ['action' => 'paint_seat', 'ma_phong' => 'P03', 'seat_code' => 'A5', 'brush' => 'maintenance'])
            ->assertRedirect();
        $this->assertDatabaseHas('ghe', ['ma_ghe' => 'P03-A5', 'trang_thai' => 'Bảo trì']);

        $this->post('/admin/reports/approve', ['ma_bb' => 'BB-3011-C2', 'recon_note' => 'Đã kiểm tra khớp'])
            ->assertRedirect();
        $this->assertDatabaseHas('bien_ban_ban_giao_ca', ['ma_bb' => 'BB-3011-C2', 'trang_thai' => 'Đã phê duyệt']);
    }

    public function test_payos_vietqr_checkout_and_polling_finalize_order_idempotently(): void
    {
        $checksumKey = str_repeat('a', 64);
        config([
            'services.payos.client_id' => 'test-client-id',
            'services.payos.api_key' => 'test-api-key',
            'services.payos.checksum_key' => $checksumKey,
            'services.payos.base_url' => 'https://api-merchant.payos.vn',
        ]);

        $sampleQr = '00020101021238570010A0000007270127000697042201130399998888770208QRIBFTTA530370454063090005802VN62130809CGV1234566304ABCD';

        Http::fake([
            'https://api-merchant.payos.vn/v2/payment-requests' => function ($request) use ($checksumKey, $sampleQr) {
                $body = $request->data();
                $expectedSig = hash_hmac(
                    'sha256',
                    "amount={$body['amount']}&cancelUrl={$body['cancelUrl']}&description={$body['description']}&orderCode={$body['orderCode']}&returnUrl={$body['returnUrl']}",
                    $checksumKey
                );
                $this->assertSame($expectedSig, $body['signature']);
                $this->assertLessThanOrEqual(9, strlen($body['description']));

                return Http::response([
                    'code' => '00',
                    'desc' => 'success',
                    'data' => [
                        'bin' => '970422',
                        'accountNumber' => '039999888877',
                        'accountName' => 'VAN TAI',
                        'amount' => $body['amount'],
                        'description' => $body['description'],
                        'orderCode' => 987654321,
                        'currency' => 'VND',
                        'paymentLinkId' => 'link-payos-987654321',
                        'status' => 'PENDING',
                        'qrCode' => $sampleQr,
                        'checkoutUrl' => 'https://pay.payos.vn/web/link-payos-987654321',
                    ],
                ], 200);
            },
            'https://api-merchant.payos.vn/v2/payment-requests/987654321' => Http::response([
                'code' => '00',
                'desc' => 'success',
                'data' => [
                    'orderCode' => 987654321,
                    'status' => 'PAID',
                    'amount' => 309000,
                ],
            ], 200),
        ]);

        // Đăng nhập khách hàng trước khi mở trang thanh toán
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $this->withSession([
            'booking_draft' => [
                'showtimeId' => 'SC-101',
                'selectedSeats' => ['A1', 'A2'],
                'comboQuantities' => ['CB01' => 1, 'CB02' => 0],
                'voucherCode' => 'CGV-GOLD-50K',
                'redeemPoints' => false,
                'paymentMethod' => 'VietQR / Ngân hàng (payOS)',
            ],
        ])->get('/booking/SC-101/payment')
            ->assertStatus(200)
            ->assertSee('MB Bank')
            ->assertSee('039999888877')
            ->assertSee('VAN TAI')
            ->assertSee('https://pay.payos.vn/web/link-payos-987654321');

        // Polling xác nhận PAID -> xuất vé và ghi giao dịch PAYOS-987654321
        $status1 = $this->getJson('/payos/status/987654321');
        $status1->assertStatus(200)->assertJson([
            'ok' => true,
            'paid' => true,
            'status' => 'PAID',
        ]);
        $orderId = $status1->json('orderId');
        $this->assertNotEmpty($orderId);

        $this->assertDatabaseHas('giao_dich_thanh_toan', [
            'ma_don' => $orderId,
            'ma_tham_chieu' => 'PAYOS-987654321',
            'trang_thai' => 'Thành công',
        ]);
        $this->assertDatabaseHas('ve', [
            'ma_suat' => 'SC-101',
            'ma_ghe' => 'P03-A1',
            'trang_thai' => 'Đã bán',
        ]);

        // Gọi lại lần 2 phải idempotent
        $this->getJson('/payos/status/987654321')
            ->assertStatus(200)
            ->assertJson([
                'paid' => true,
                'orderId' => $orderId,
            ]);
    }

    public function test_payos_webhook_signature_validation_and_pos_concessions_qr(): void
    {
        $checksumKey = str_repeat('b', 64);
        config([
            'services.payos.client_id' => 'test-client-id',
            'services.payos.api_key' => 'test-api-key',
            'services.payos.checksum_key' => $checksumKey,
            'services.payos.base_url' => 'https://api-merchant.payos.vn',
        ]);

        Http::fake([
            'https://api-merchant.payos.vn/v2/payment-requests' => fn ($req) => Http::response([
                'code' => '00',
                'desc' => 'success',
                'data' => [
                    'bin' => '970436',
                    'accountNumber' => '1012345678',
                    'accountName' => 'VAN TAI',
                    'amount' => $req->data()['amount'],
                    'description' => $req->data()['description'],
                    'orderCode' => 777888999,
                    'status' => 'PENDING',
                    'qrCode' => '00020101021238570010A000000727012700069704360110101234567853037045802VN63041234',
                    'checkoutUrl' => 'https://pay.payos.vn/web/pos-fb-777888999',
                ],
            ], 200),
        ]);

        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        // Tạo QR payOS cho quầy F&B
        $this->postJson('/payos/create', [
            'flow' => 'concessions',
            'combo_quantities' => ['CB01' => 1, 'CB04' => 1],
            'payment_method' => 'QR / Ví điện tử',
        ])->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.bankName', 'Vietcombank');

        // Webhook chữ ký sai phải bị từ chối (400)
        $webhookData = [
            'accountNumber' => '1012345678',
            'amount' => 158000,
            'code' => '00',
            'currency' => 'VND',
            'desc' => 'success',
            'description' => 'CGV888999',
            'orderCode' => 777888999,
            'paymentLinkId' => 'link-777888999',
        ];
        $this->postJson('/payos/webhook', [
            'code' => '00',
            'success' => true,
            'data' => $webhookData,
            'signature' => 'invalid-signature',
        ])->assertStatus(400);

        // Webhook chữ ký chuẩn HMAC-SHA256 hợp lệ -> xác nhận đơn F&B thành công (200)
        $sorted = $webhookData;
        ksort($sorted);
        $sigStr = implode('&', array_map(fn ($k, $v) => $k.'='.$v, array_keys($sorted), $sorted));
        $validSig = hash_hmac('sha256', $sigStr, $checksumKey);

        $this->postJson('/payos/webhook', [
            'code' => '00',
            'desc' => 'success',
            'success' => true,
            'data' => $webhookData,
            'signature' => $validSig,
        ])->assertStatus(200)->assertJson(['error' => 0]);

        $this->assertDatabaseHas('giao_dich_thanh_toan', [
            'ma_tham_chieu' => 'PAYOS-777888999',
            'so_tien' => 158000,
            'trang_thai' => 'Thành công',
        ]);

        // Webhook kiểm thử xác minh URL từ trang quản trị my.payos.vn (orderCode=123 / VQRIO123) phải trả 200
        $probeData = [
            'accountNumber' => '12345678',
            'amount' => 3000,
            'code' => '00',
            'counterAccountBankId' => '',
            'counterAccountBankName' => '',
            'counterAccountName' => '',
            'counterAccountNumber' => '',
            'currency' => 'VND',
            'desc' => 'Thành công',
            'description' => 'VQRIO123',
            'orderCode' => 123,
            'paymentLinkId' => '124c33293c43417ab7879e14c8d9eb18',
            'reference' => 'TF230204212323',
            'transactionDateTime' => '2023-02-04 18:25:00',
            'virtualAccountName' => '',
            'virtualAccountNumber' => '',
        ];
        ksort($probeData);
        $probeSigStr = implode('&', array_map(fn ($k, $v) => $k.'='.$v, array_keys($probeData), $probeData));
        $probeSig = hash_hmac('sha256', $probeSigStr, $checksumKey);

        $this->postJson('/payos/webhook', [
            'code' => '00',
            'desc' => 'success',
            'success' => true,
            'data' => $probeData,
            'signature' => $probeSig,
        ])->assertStatus(200)->assertJson([
            'success' => true,
            'error' => 0,
            'message' => 'Webhook verified',
        ]);

        // Webhook chữ ký hợp lệ nhưng mã đơn không có trong cache chờ vẫn trả 200 để payOS không tắt webhook
        $unknownData = [
            'accountNumber' => '1012345678',
            'amount' => 50000,
            'code' => '00',
            'currency' => 'VND',
            'desc' => 'success',
            'description' => 'CGV999999',
            'orderCode' => 999888777,
            'paymentLinkId' => 'link-unknown-999',
        ];
        ksort($unknownData);
        $unknownSigStr = implode('&', array_map(fn ($k, $v) => $k.'='.$v, array_keys($unknownData), $unknownData));
        $unknownSig = hash_hmac('sha256', $unknownSigStr, $checksumKey);

        $this->postJson('/payos/webhook', [
            'code' => '00',
            'desc' => 'success',
            'success' => true,
            'data' => $unknownData,
            'signature' => $unknownSig,
        ])->assertStatus(200)->assertJson([
            'success' => true,
            'error' => 0,
            'ignored' => true,
        ]);
    }

    public function test_zero_amount_voucher_clears_payos_qr_and_completes_free_order(): void
    {
        \App\Models\Voucher::create([
            'ma_voucher' => 'FREE-FULL-100',
            'tieu_de' => 'MIỄN PHÍ 100%',
            'badge' => 'MIỄN PHÍ',
            'hien_thi_giam' => '200.000 đ',
            'loai_giam' => 'fixed',
            'gia_tri_giam' => 200000,
            'don_toi_thieu' => 0,
            'han_su_dung' => now()->addMonth()->toDateString(),
            'so_luot_con_lai' => 10,
            'quy_tac' => ['Giảm tối đa 200.000 đ cho đơn test.'],
            'trang_thai' => 'Còn hiệu lực',
            'da_luu' => false,
        ]);

        $this->post('/auth/login', ['identifier' => '0909123456', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));
        $this->postJson('/booking/SC-101/hold', [
            'seats' => ['F1'],
            'combo_quantities' => [],
        ])->assertStatus(200);

        $draftRes = $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-101',
            'voucher_code' => 'FREE-FULL-100',
            'refresh_payos' => true,
        ])->assertStatus(200)
            ->assertJsonPath('summary.totalPayable', 0)
            ->assertJsonPath('payos.ok', false)
            ->assertJsonPath('payos.zero_amount', true);

        $this->assertNull(session('payos_pending_order'));

        $this->get('/booking/SC-101/payment')
            ->assertStatus(200)
            ->assertSee('Đơn hàng miễn phí (0 đ)')
            ->assertSee('Xác nhận xuất vé (0 đ)');

        $this->post('/booking/SC-101/complete', [
            'seats' => 'F1',
            'voucher_code' => 'FREE-FULL-100',
            'payment_method' => 'VietQR / Ngân hàng (payOS)',
            'payos_order_code' => '',
        ])->assertRedirectContains('/tickets?ticket=');

        $this->assertDatabaseHas('don_hang', [
            'ma_suat' => 'SC-101',
            'ma_voucher' => 'FREE-FULL-100',
            'tong_thanh_toan' => 0,
            'trang_thai' => 'Đã thanh toán',
        ]);
    }

    public function test_payos_slow_api_retry_duplicate_code_recovery_and_unpaid_submit_guard(): void
    {
        $checksumKey = str_repeat('c', 64);
        config([
            'services.payos.client_id' => 'test-client-id',
            'services.payos.api_key' => 'test-api-key',
            'services.payos.checksum_key' => $checksumKey,
            'services.payos.base_url' => 'https://api-merchant.payos.vn',
        ]);

        $sampleQr = '00020101021238570010A0000007270127000697042201130399998888770208QRIBFTTA530370454062200005802VN62130809CGV1234566304ABCD';

        Http::fake([
            'https://api-merchant.payos.vn/v2/payment-requests' => Http::sequence()
                // 1-2: Lần mở /payment SSR gặp 504 + retry vẫn 504 (không treo, không render QR giả)
                ->push(['message' => 'Gateway Timeout'], 504)
                ->push(['message' => 'Gateway Timeout'], 504)
                // 3-5: Khi client gọi POST /payos/create: gặp 503 tạm thời -> retry gặp 231 trùng mã -> tự sinh mã mới & thành công
                ->push(['message' => 'Service Unavailable'], 503)
                ->push(['code' => '231', 'desc' => 'Đơn thanh toán đã tồn tại'], 200)
                ->push([
                    'code' => '00',
                    'desc' => 'success',
                    'data' => [
                        'bin' => '970422',
                        'accountNumber' => '039999888877',
                        'accountName' => 'VAN TAI',
                        'amount' => 270000,
                        'description' => 'CGV555666',
                        'orderCode' => 555666777,
                        'currency' => 'VND',
                        'paymentLinkId' => 'link-payos-555666777',
                        'status' => 'PENDING',
                        'qrCode' => $sampleQr,
                        'checkoutUrl' => 'https://pay.payos.vn/web/link-payos-555666777',
                    ],
                ], 200),
            'https://api-merchant.payos.vn/v2/payment-requests/555666777' => Http::sequence()
                ->push(['message' => 'Timeout'], 504)
                ->push(['message' => 'Timeout'], 504)
                ->push([
                    'code' => '00',
                    'desc' => 'success',
                    'data' => [
                        'orderCode' => 555666777,
                        'status' => 'PAID',
                        'amount' => 270000,
                    ],
                ], 200),
        ]);

        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $hold = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['F1', 'F2'],
            'combo_quantities' => [],
            'voucher_code' => '',
        ])->assertStatus(200);
        $holdOrderId = $hold->json('orderCode');

        // 1. SSR khi payOS lỗi tạm: trang vẫn render 200, không sinh QR giả CGV-PAY|, giữ đơn chờ nguyên vẹn
        $ssr = $this->get('/booking/SC-101/payment')->assertStatus(200);
        $ssr->assertDontSee('CGV-PAY|');
        $ssr->assertSee('Đang kết nối payOS để lấy mã VietQR...');

        // 2. Nếu submit Kiểm tra giao dịch từ trang payment khi chưa có payos_order_code, server KHÔNG được tự chốt vé miễn phí
        $this->post('/booking/SC-101/complete', [
            'from_payment_page' => '1',
            'seats' => 'F1,F2',
            'payment_method' => 'VietQR / Ngân hàng (payOS)',
            'payos_order_code' => '',
        ])->assertRedirect(route('booking.payment', 'SC-101'))
            ->assertSessionHas('toast_warning');
        $this->assertDatabaseHas('don_hang', ['ma_don' => $holdOrderId, 'trang_thai' => 'Chờ thanh toán']);

        // 3. Frontend tự retry /payos/create -> vượt qua 503 + 231 để trả QR thật & gắn đúng holdOrderId
        $createRes = $this->postJson('/payos/create', [
            'flow' => 'booking',
            'showtime_id' => 'SC-101',
            'force_new' => true,
        ])->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.orderCode', 555666777)
            ->assertJsonPath('data.bankName', 'MB Bank');

        $pending = session('payos_pending_order');
        $this->assertSame($holdOrderId, $pending['hold_order_id'] ?? null);

        // 4. Khi kiểm tra trạng thái lúc payOS đang lỗi 504 -> trả cảnh báo lỗi rõ ràng, KHÔNG chốt nhầm hay báo PENDING giả
        $this->post('/booking/SC-101/complete', [
            'from_payment_page' => '1',
            'payment_method' => 'VietQR / Ngân hàng (payOS)',
            'payos_order_code' => '555666777',
        ])->assertRedirect()->assertSessionHas('toast_warning');
        $this->assertDatabaseHas('don_hang', ['ma_don' => $holdOrderId, 'trang_thai' => 'Chờ thanh toán']);

        // 5. Khi payOS trả PAID -> chốt đúng đơn hold thành Đã thanh toán
        $this->getJson('/payos/status/555666777')
            ->assertStatus(200)
            ->assertJson(['ok' => true, 'paid' => true, 'orderId' => $holdOrderId]);

        $this->assertDatabaseHas('don_hang', ['ma_don' => $holdOrderId, 'trang_thai' => 'Đã thanh toán']);
    }

    public function test_auth_login_rejection_and_password_reset_flow(): void
    {
        $this->post('/auth/login', [
            'identifier' => '0909123456',
            'password' => 'wrong-password',
        ])->assertRedirect()
            ->assertSessionHasErrors('identifier');

        $this->assertNull(session('auth_role'));

        \Illuminate\Support\Facades\Mail::fake();

        $this->post('/auth/forgot-password', [
            'email' => 'minhanh@gmail.com',
        ])->assertRedirect(route('auth.forgot'))
            ->assertSessionHas('toast_success');

        $resetMail = \Illuminate\Support\Facades\Mail::sent(\App\Mail\ResetPasswordMail::class)->last();
        $this->assertNotNull($resetMail);

        $parts = parse_url($resetMail->resetUrl);
        $token = basename($parts['path'] ?? '');
        parse_str($parts['query'] ?? '', $qs);

        $this->post('/auth/reset-password', [
            'token' => $token,
            'email' => $qs['email'] ?? 'minhanh@gmail.com',
            'password' => 'cgvnew2026',
            'password_confirmation' => 'cgvnew2026',
        ])->assertRedirect('/auth/login')
            ->assertSessionHas('toast_success');

        $this->post('/auth/login', [
            'identifier' => 'minhanh@gmail.com',
            'password' => 'cgvnew2026',
        ])->assertRedirect('/')
            ->assertSessionHas('auth_customer_id', 'KH01');

        $this->post('/auth/logout')
            ->assertRedirect('/auth/login');
        $this->assertNull(session('auth_role'));
    }

    public function test_unknown_ticket_refund_and_checkin_and_duplicate_checkin_guards(): void
    {
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        $this->get('/ops/refund?q=VE-UNKNOWN-999')
            ->assertStatus(200)
            ->assertSee('Không tìm thấy mã đơn hoặc mã vé phù hợp')
            ->assertDontSee('Chi tiết hoàn tiền');

        $this->post('/auth/login', ['identifier' => 'NV02', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));

        $this->post('/ops/checkin', [
            'action' => 'inspect',
            'scan_code' => 'VE-UNKNOWN-999',
        ])->assertRedirect();

        $this->get('/ops/checkin')
            ->assertStatus(200)
            ->assertSee('VE-UNKNOWN-999')
            ->assertSee('Không tìm thấy');

        $this->post('/ops/checkin', [
            'action' => 'admit',
            'scan_code' => 'VE-88412',
        ])->assertRedirect()
            ->assertSessionHas('toast_success');

        $this->post('/ops/checkin', [
            'action' => 'admit',
            'scan_code' => 'VE-88412',
        ])->assertRedirect()
            ->assertSessionHas('toast_error');
    }

    public function test_admin_pricing_filters_duplicate_rule_guard_and_room_delete(): void
    {
        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));

        $this->get('/admin/pricing?format=IMAX&seat=VIP')
            ->assertStatus(200)
            ->assertSee('BG03');

        $this->post('/admin/pricing', [
            'action' => 'add_rule',
            'loai_ghe' => 'VIP',
            'dinh_dang' => 'IMAX',
            'loai_ngay' => 'Cuối tuần',
            'khung_gio' => 'Sau 17:00',
            'gia_co_ban' => '155000',
        ])->assertRedirect()
            ->assertSessionHas('toast_error');

        $this->post('/admin/pricing', [
            'action' => 'add_rule',
            'loai_ghe' => 'Sweetbox',
            'dinh_dang' => '3D',
            'loai_ngay' => 'Ngày lễ',
            'khung_gio' => 'Sau 17:00',
            'gia_co_ban' => '210000',
        ])->assertRedirect()
            ->assertSessionHas('toast_success');

        $createdRule = \App\Models\BangGia::where('loai_ghe', 'Sweetbox')
            ->where('dinh_dang', '3D')
            ->where('loai_ngay', 'Ngày lễ')
            ->firstOrFail();

        $this->post('/admin/pricing', [
            'action' => 'delete_rule',
            'ma_bang_gia' => $createdRule->ma_bang_gia,
        ])->assertRedirect()
            ->assertSessionHas('toast_warning');

        $this->assertDatabaseMissing('bang_gia', ['ma_bang_gia' => $createdRule->ma_bang_gia]);

        $this->post('/admin/rooms', [
            'action' => 'delete_room',
            'ma_phong' => 'P03',
        ])->assertRedirect()
            ->assertSessionHas('toast_error');

        $existingRoomIds = \App\Models\PhongChieu::pluck('ma_phong')->all();
        $this->post('/admin/rooms', ['action' => 'add_room'])
            ->assertRedirect()
            ->assertSessionHas('toast_success');

        $addedRoom = \App\Models\PhongChieu::whereNotIn('ma_phong', $existingRoomIds)->firstOrFail();

        $this->post('/admin/rooms', [
            'action' => 'delete_room',
            'ma_phong' => $addedRoom->ma_phong,
        ])->assertRedirect()
            ->assertSessionHas('toast_success');

        $this->assertDatabaseMissing('phong_chieu', ['ma_phong' => $addedRoom->ma_phong]);
    }

    public function test_domain_sync_gold_member_and_age_ratings_render(): void
    {
        $ph01ExpectedMode = is_file(public_path('videos/ph01-gatto-1080p.mp4')) ? 'video' : 'image';

        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $this->get('/')
            ->assertStatus(200)
            ->assertSee('T16')
            ->assertSee('T13')
            ->assertSee('GOLD')
            ->assertSee("data-hero-mode=\"{$ph01ExpectedMode}\"", false)
            ->assertDontSee('youtube.com')
            ->assertDontSee('Xem trailer')
            ->assertDontSee('cgvSetHeroMode')
            ->assertDontSee('cgvToggleHeroSound');

        $movieDetailRes = $this->get('/movie/PH01')
            ->assertStatus(200)
            ->assertSee("data-hero-mode=\"{$ph01ExpectedMode}\"", false)
            ->assertDontSee('youtube.com')
            ->assertDontSee('Xem trailer');

        if ($ph01ExpectedMode === 'video') {
            $movieDetailRes->assertSee('/videos/ph01-gatto-1080p.mp4', false);
        }

        // Không còn cho nhúng YouTube link; chỉ dùng file video gốc tải lên + thumbnail first frame
        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));

        $this->post('/admin/movies', [
            'action' => 'save_movie',
            'ma_phim' => 'PH02',
            'ten_phim' => 'Kung Fu Panda 4',
            'the_loai' => 'Hoạt hình, Gia đình',
            'thoi_luong' => '94',
            'nhan_do_tuoi' => 'P',
            'ngay_khoi_chieu' => '15/11/2026',
            'trang_thai' => 'Đang chiếu (Mở bán)',
            'hero_media_mode' => 'video',
            'trailer_url' => 'https://www.youtube.com/watch?v=fq7Q-dtIZeM',
        ])->assertRedirect();

        $this->assertDatabaseHas('phim', [
            'ma_phim' => 'PH02',
            'trailer_url' => null,
            'hero_media_mode' => 'image',
        ]);

        // Upload file MP4 gốc kèm first-frame JPEG poster
        $fakeMp4 = \Illuminate\Http\UploadedFile::fake()->create('demo-clip.mp4', 128, 'video/mp4');
        $fakeFirstFrame = 'data:image/jpeg;base64,'.base64_encode('fake-first-frame-jpeg');

        $this->post('/admin/movies', [
            'action' => 'save_movie',
            'ma_phim' => 'PH02',
            'ten_phim' => 'Kung Fu Panda 4',
            'the_loai' => 'Hoạt hình, Gia đình',
            'thoi_luong' => '94',
            'nhan_do_tuoi' => 'P',
            'ngay_khoi_chieu' => '15/11/2026',
            'trang_thai' => 'Đang chiếu (Mở bán)',
            'hero_media_mode' => 'video',
            'trailer_file' => $fakeMp4,
            'trailer_poster_data' => $fakeFirstFrame,
        ])->assertRedirect()
            ->assertSessionHas('toast_success');

        $ph02 = \App\Models\Phim::findOrFail('PH02');
        $this->assertSame('video', $ph02->hero_media_mode);
        $this->assertStringStartsWith('/videos/ph02-', (string) $ph02->trailer_url);

        $expectedPosterUrl = preg_replace('/\.mp4$/i', '-poster.jpg', (string) $ph02->trailer_url);
        $this->assertTrue(is_file(public_path(ltrim((string) $ph02->trailer_url, '/'))));
        $this->assertTrue(is_file(public_path(ltrim((string) $expectedPosterUrl, '/'))));

        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $this->get('/movie/PH02')
            ->assertStatus(200)
            ->assertSee('data-hero-mode="video"', false)
            ->assertSee($expectedPosterUrl, false)
            ->assertSee((string) $ph02->trailer_url, false);

        // Xóa video sẽ dọn sạch file video + poster khỏi public/videos và quay về chế độ Ảnh nền
        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));

        $this->post('/admin/movies', [
            'action' => 'remove_trailer_video',
            'ma_phim' => 'PH02',
        ])->assertRedirect()
            ->assertSessionHas('toast_warning');

        $this->assertDatabaseHas('phim', [
            'ma_phim' => 'PH02',
            'trailer_url' => null,
            'hero_media_mode' => 'image',
        ]);
        $this->assertFalse(is_file(public_path(ltrim((string) $ph02->trailer_url, '/'))));
        $this->assertFalse(is_file(public_path(ltrim((string) $expectedPosterUrl, '/'))));

        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $this->get('/tickets')
            ->assertStatus(200)
            ->assertSee('GOLD MEMBER')
            ->assertSee('8.200.000 / 10.000.000 đ');

        $this->get('/promotions')
            ->assertStatus(200)
            ->assertSee('Gold Member')
            ->assertSee('DÀNH CHO HỘI VIÊN GOLD');

        $this->get('/booking/SC-101/payment')
            ->assertStatus(200)
            ->assertSee('VietQR / Ngân hàng (payOS)');
    }

    public function test_admin_controls_every_website_feature_end_to_end(): void
    {
        $asAdmin = fn () => $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])->assertRedirect(route('admin.movies'));
        $asCustomer = fn () => $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])->assertRedirect(route('home'));

        $asAdmin();

        // 1. Cấu hình Web & Quy tắc nghiệp vụ tại /admin/settings
        $this->post('/admin/settings', [
            'action' => 'save_settings',
            'settings' => [
                'BRAND_SUBTITLE' => 'VIP CINEMAS',
                'ACTIVE_CINEMA_ID' => 'RAP01',
                'HERO_MAX_SLIDES' => '2',
                'EXPLORE_HEADLINE' => 'Đêm điện ảnh rực rỡ',
                'EXPLORE_SUBTITLE' => 'Cập nhật từ Admin',
                'FOOTER_TAGLINE' => 'Trải nghiệm khác biệt.',
                'HOTLINE' => '1900 9999',
                'SUPPORT_HOURS' => '09:00 – 23:00',
                'PROMO_BANNER_EYEBROW' => 'ƯU ĐÃI ĐỘC QUYỀN',
                'PROMO_BANNER_TITLE' => 'Đặc quyền thành viên mới.',
                'PROMO_BANNER_STAT' => '80K',
                'PROMO_BANNER_SUBTITLE' => 'CHỈ CÓ TẠI CGV',
                'THOI_GIAN_GIU_GHE' => '15',
                'SO_GHE_TOI_DA' => '6',
                'KHOANG_DON_PHONG' => '15',
                'SO_PHUT_QUANG_CAO' => '10',
                'GIO_HOAN_TOI_THIEU' => '3',
                'NGUONG_DUYET_HOAN' => '600000',
                'NGUONG_GOLD' => '4000000',
                'NGUONG_VIP' => '10000000',
                'LOYALTY_VND_PER_POINT' => '10000',
                'REDEEM_POINTS_COST' => '400',
                'REDEEM_DISCOUNT_AMOUNT' => '40000',
                'ONLINE_BOOKING_ENABLED' => '1',
                'PAY_PAYOS_ENABLED' => '1',
                'PAY_WALLET_ENABLED' => '1',
                // Tắt thanh toán thẻ để kiểm tra phản chiếu lên /booking/.../payment
            ],
        ])->assertRedirect(route('admin.settings'))->assertSessionHas('toast_success');

        $asCustomer();

        $this->get('/')
            ->assertStatus(200)
            ->assertSee('VIP CINEMAS')
            ->assertSee('Đêm điện ảnh rực rỡ')
            ->assertSee('1900 9999');

        $this->get('/promotions')
            ->assertStatus(200)
            ->assertSee('80K')
            ->assertSee('CHỈ CÓ TẠI CGV')
            ->assertSee('400 điểm');

        $this->get('/booking/SC-101/payment')
            ->assertStatus(200)
            ->assertSee('data-seconds="900"', false)
            ->assertDontSee('data-pay-method="ATM / Visa / Mastercard"', false);

        // Tắt đặt vé trực tuyến -> POST hoàn tất phải bị chặn
        $asAdmin();
        $this->post('/admin/settings', [
            'action' => 'save_settings',
            'settings' => [
                'PAY_PAYOS_ENABLED' => '1',
                'PAY_WALLET_ENABLED' => '1',
                'PAY_CARD_ENABLED' => '1',
            ],
        ])->assertRedirect(route('admin.settings'));

        $asCustomer();
        $this->post('/booking/SC-101/complete', [
            'seats' => 'A1',
            'payment_method' => 'MoMo / ZaloPay',
        ])->assertRedirect()->assertSessionHas('toast_error');

        // Bật lại đặt vé trực tuyến
        $asAdmin();
        $this->post('/admin/settings', ['action' => 'reset_settings'])
            ->assertRedirect(route('admin.settings'));

        // 2. Quản lý Cụm rạp & Lưới ghế phòng mới
        $this->post('/admin/settings', ['action' => 'add_cinema'])->assertRedirect();
        $newCinema = \App\Models\RapChieu::orderByDesc('ma_rap')->firstOrFail();
        $this->post('/admin/settings', [
            'action' => 'save_cinema',
            'ma_rap' => $newCinema->ma_rap,
            'ten_rap' => 'CGV Thủ Đức Arena',
            'thanh_pho' => 'TP. Thủ Đức',
            'dia_chi' => '240 Võ Văn Ngân',
            'so_dien_thoai' => '19006017',
        ])->assertRedirect();

        $asCustomer();
        $this->get('/')->assertStatus(200)->assertSee('Thủ Đức Arena');

        $asAdmin();
        $this->post('/admin/rooms', ['action' => 'add_room', 'ma_rap' => $newCinema->ma_rap])->assertRedirect();
        $newRoom = \App\Models\PhongChieu::where('ma_rap', $newCinema->ma_rap)->firstOrFail();
        $this->post('/admin/rooms', [
            'action' => 'save_room',
            'ma_phong' => $newRoom->ma_phong,
            'ma_rap' => $newCinema->ma_rap,
            'ten_phong' => 'Phòng IMAX Arena',
            'dinh_dang_phong' => 'IMAX',
            'trang_thai' => 'Hoạt động',
        ])->assertRedirect()->assertSessionHas('toast_success');
        $this->post('/admin/rooms', [
            'action' => 'resize_grid',
            'ma_phong' => $newRoom->ma_phong,
            'so_hang' => 6,
            'so_cot' => 8,
        ])->assertRedirect()->assertSessionHas('toast_success');
        $this->assertDatabaseHas('phong_chieu', ['ma_phong' => $newRoom->ma_phong, 'so_ghe' => 48, 'dinh_dang_phong' => 'IMAX']);

        // 3. Chỉnh đầy đủ hồ sơ phim & lịch chiếu (update + delete)
        $fakePoster = \Illuminate\Http\UploadedFile::fake()->create('custom-poster.jpg', 32, 'image/jpeg');
        $this->post('/admin/movies', [
            'action' => 'save_movie',
            'ma_phim' => 'PH03',
            'ten_phim' => 'Dune: Phần Hai',
            'tagline' => 'Tagline mới do Admin chỉnh.',
            'tom_tat' => 'Tóm tắt mới từ trang quản trị.',
            'dao_dien' => 'Denis Villeneuve',
            'dien_vien' => 'Timothée Chalamet',
            'the_loai' => 'Khoa học viễn tưởng, Sử thi',
            'thoi_luong' => '166',
            'nhan_do_tuoi' => 'T13',
            'ngay_khoi_chieu' => now('Asia/Ho_Chi_Minh')->subDays(22)->format('d/m/Y'),
            'dinh_dang_ho_tro' => ['IMAX', '4DX'],
            'poster_file' => $fakePoster,
            'trang_thai' => 'Đang chiếu',
        ])->assertRedirect()->assertSessionHas('toast_success');

        $asCustomer();
        $this->get('/movie/PH03')
            ->assertStatus(200)
            ->assertSee('Tóm tắt mới từ trang quản trị.');

        $ph03 = \App\Models\Phim::findOrFail('PH03');
        if (str_starts_with((string) $ph03->poster, '/images/uploads/') && is_file(public_path(ltrim($ph03->poster, '/')))) {
            @unlink(public_path(ltrim($ph03->poster, '/')));
        }

        $asAdmin();
        $this->post('/admin/movies', [
            'action' => 'publish_schedule',
            'sched_movie' => 'PH03',
            'sched_room' => $newRoom->ma_phong,
            'sched_date' => now('Asia/Ho_Chi_Minh')->addDays(3)->format('d/m/Y'),
            'sched_time' => '18:00',
        ])->assertRedirect()->assertSessionHas('toast_success');

        $createdShow = \App\Models\SuatChieu::where('ma_phong', $newRoom->ma_phong)->firstOrFail();
        $this->post('/admin/movies', [
            'action' => 'update_schedule',
            'ma_suat' => $createdShow->ma_suat,
            'sched_format' => '2D Phụ đề',
            'sched_price' => '145000',
            'sched_status' => 'Mở bán',
        ])->assertRedirect()->assertSessionHas('toast_success');
        $this->assertDatabaseHas('suat_chieu', ['ma_suat' => $createdShow->ma_suat, 'gia_co_ban' => 145000]);

        $this->post('/admin/movies', [
            'action' => 'delete_schedule',
            'ma_suat' => $createdShow->ma_suat,
        ])->assertRedirect()->assertSessionHas('toast_warning');
        $this->assertDatabaseMissing('suat_chieu', ['ma_suat' => $createdShow->ma_suat]);

        // 4. Voucher & Hội viên + Nhân sự 5 quyền + Hoàn vé từ Admin
        $this->post('/admin/pricing', ['action' => 'add_voucher'])->assertRedirect();
        $createdVoucher = \App\Models\Voucher::where('ma_voucher', 'like', 'CGV-NEW-%')->firstOrFail();
        $this->post('/admin/pricing', [
            'action' => 'delete_voucher',
            'ma_voucher' => $createdVoucher->ma_voucher,
        ])->assertRedirect()->assertSessionHas('toast_warning');

        $this->post('/admin/people', ['action' => 'add_member'])->assertRedirect()->assertSessionHas('toast_success');
        $this->post('/admin/people', [
            'action' => 'save_staff',
            'ma_nv' => 'NV01',
            'ho_ten' => 'Trần Hùng',
            'chuc_vu' => 'Nhân viên bán vé',
            'ma_rap' => 'RAP01',
            'ca_lam_viec' => 'Ca tối',
            'trang_thai' => 'Hoạt động',
            'perm_pos' => '1',
            'perm_member' => '1',
            'perm_checkin' => '1',
            'perm_admin' => '1',
        ])->assertRedirect()->assertSessionHas('toast_success');

        $this->assertDatabaseHas('phan_quyen', ['ma_nv' => 'NV01', 'ma_quyen' => 'SOAT_VE']);
        $this->assertDatabaseHas('phan_quyen', ['ma_nv' => 'NV01', 'ma_quyen' => 'QUAN_LY_RAP']);

        $this->post('/admin/reports/refund', ['ticket_code' => 'VE-88412'])
            ->assertRedirect(route('admin.reports'))
            ->assertSessionHas('toast_success');
        $this->assertDatabaseHas('don_hang', ['ma_don' => 'DH20261130-01', 'trang_thai' => 'Hoàn tiền']);

        // 5. Ghim đích danh phim đứng đầu Hero từ /admin/movies và /admin/settings
        $this->post('/admin/movies', [
            'action' => 'pin_hero_movie',
            'ma_phim' => 'PH03',
        ])->assertRedirect(route('admin.movies', ['movie' => 'PH03']))->assertSessionHas('toast_success');

        $asCustomer();
        $homePin3 = $this->get('/')->assertStatus(200)->getContent();
        $this->assertMatchesRegularExpression('/data-hero-slide="0"[^>]*>.*?Dune: Phần Hai/s', $homePin3);

        $asAdmin();
        $this->post('/admin/settings', [
            'action' => 'save_settings',
            'settings' => [
                'HERO_PINNED_MOVIE' => 'PH02',
                'ONLINE_BOOKING_ENABLED' => '1',
                'PAY_PAYOS_ENABLED' => '1',
                'PAY_WALLET_ENABLED' => '1',
                'PAY_CARD_ENABLED' => '1',
            ],
        ])->assertRedirect(route('admin.settings'));

        $asCustomer();
        $homePin2 = $this->get('/')->assertStatus(200)->getContent();
        $this->assertMatchesRegularExpression('/data-hero-slide="0"[^>]*>.*?Kung Fu Panda 4/s', $homePin2);

        $asAdmin();
        $this->post('/admin/movies', [
            'action' => 'unpin_hero_movie',
            'ma_phim' => 'PH02',
        ])->assertRedirect()->assertSessionHas('toast_info');
    }
}
