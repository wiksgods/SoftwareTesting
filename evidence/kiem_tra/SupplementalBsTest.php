<?php

namespace Tests\Feature;

use App\Models\BangGia;
use App\Models\KhachHang;
use App\Models\Phim;
use App\Models\PhongChieu;
use App\Models\SuatChieu;
use App\Models\Ve;
use App\Services\BookingService;
use App\Services\OperationsService;
use Carbon\Carbon;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Bộ kiểm thử thực thi các ca bổ sung (BS-03..BS-26, BS-29, BS-30)
 * trên bản sao dữ liệu thử SQLite :memory: với mốc thời gian cố định 21/12/2026.
 */
class SupplementalBsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-21 12:00:00', 'Asia/Ho_Chi_Minh'));
        $this->seed(CgvDatabaseSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function loginCustomer(string $identifier = '0909123456', string $password = 'cgv2026demo'): void
    {
        $this->post('/auth/login', ['identifier' => $identifier, 'password' => $password])->assertRedirect('/');
    }

    private function loginAdmin(): void
    {
        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])->assertRedirect(route('admin.movies'));
    }

    private function loginPosStaff(): void
    {
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])->assertRedirect(route('ops.overview'));
    }

    public static function ageBoundaryCases(): array
    {
        return [
            'BS-03' => ['BS-03', 'SC-302', 'T13', '2014-12-22', false],
            'BS-04' => ['BS-04', 'SC-302', 'T13', '2013-12-22', true],
            'BS-05' => ['BS-05', 'SC-302', 'T13', '2012-12-22', true],
            'BS-06' => ['BS-06', 'SC-101', 'T16', '2011-12-22', false],
            'BS-07' => ['BS-07', 'SC-101', 'T16', '2010-12-22', true],
            'BS-08' => ['BS-08', 'SC-101', 'T16', '2009-12-22', true],
            'BS-09' => ['BS-09', 'SC-999', 'T18', '2009-12-22', false],
            'BS-10' => ['BS-10', 'SC-999', 'T18', '2008-12-22', true],
            'BS-11' => ['BS-11', 'SC-999', 'T18', '2007-12-22', true],
        ];
    }

    /** BS-03..BS-11 (R02.5): Biên độ tuổi 12–19 cho nhãn T13, T16, T18 vào ngày chiếu 22/12/2026 */
    #[DataProvider('ageBoundaryCases')]
    public function test_bs_age_boundaries(string $caseId, string $showId, string $rating, string $dob, bool $expectedAllowed): void
    {
        if ($showId === 'SC-999') {
            Phim::create([
                'ma_phim' => 'PH99',
                'ten_phim' => 'Phim Kiểm Thử T18',
                'tagline' => 'Test T18',
                'tom_tat' => 'Phim kiểm thử nhãn T18',
                'the_loai' => 'Tâm lý',
                'thoi_luong' => 115,
                'nhan_do_tuoi' => 'T18',
                'ngon_ngu' => 'Tiếng Việt',
                'ngay_khoi_chieu' => '2026-12-10',
                'dao_dien' => 'Test',
                'dien_vien' => 'Test',
                'dinh_dang_ho_tro' => ['2D Phụ đề'],
                'poster' => '/images/lat-mat-8-poster.jpg',
                'hero' => '/images/lat-mat-8-hero.jpg',
                'trang_thai' => 'Đang chiếu',
            ]);
            SuatChieu::create([
                'ma_suat' => 'SC-999',
                'ma_phim' => 'PH99',
                'ma_phong' => 'P01',
                'ma_bang_gia' => 'BG07',
                'ngay_chieu' => '2026-12-22',
                'bat_dau' => '2026-12-22 20:00:00',
                'ket_thuc' => '2026-12-22 22:05:00',
                'dinh_dang_chieu' => '2D Phụ đề',
                'gia_co_ban' => 95000,
                'trang_thai' => 'Mở bán',
            ]);
            foreach (PhongChieu::with('ghes')->findOrFail('P01')->ghes as $ghe) {
                Ve::create([
                    'ma_ve' => 'SC-999-'.$ghe->hang_ghe.$ghe->so_thu_tu,
                    'ma_suat' => 'SC-999',
                    'ma_ghe' => $ghe->ma_ghe,
                    'ma_bang_gia' => 'BG07',
                    'trang_thai' => 'Trống',
                    'gia_ban' => 95000,
                ]);
            }
        }

        $this->loginCustomer();
        KhachHang::where('ma_kh', 'KH01')->update(['ngay_sinh' => $dob]);

        $resp = $this->postJson("/booking/{$showId}/hold", [
            'seats' => ['A1'],
            'combo_quantities' => [],
        ]);
        $actualAllowed = ($resp->status() === 200 && (bool) $resp->json('ok'));

        printf("%s | rating=%s show=%s dob=%s | expected_allowed=%s actual_allowed=%s http=%d\n",
            $caseId, $rating, $showId, $dob,
            $expectedAllowed ? 'true' : 'false',
            $actualAllowed ? 'true' : 'false',
            $resp->status());

        $this->assertSame($expectedAllowed, $actualAllowed, "{$caseId} ({$rating}, DOB={$dob}) failed age enforcement (BUG-CGV-04)");
    }

    public static function comboBoundaryCases(): array
    {
        return [
            'BS-12' => ['BS-12', -1, false, null],
            'BS-13' => ['BS-13', 0, true, 0],
            'BS-14' => ['BS-14', 1, true, 89000],
            'BS-15' => ['BS-15', 9, true, 801000],
            'BS-16' => ['BS-16', 10, true, 890000],
            'BS-17' => ['BS-17', 11, false, null],
        ];
    }

    /** BS-12..BS-17 (R03.3): Biên số lượng combo (-1, 0, 1, 9, 10, 11) qua POST /booking/SC-101/hold */
    #[DataProvider('comboBoundaryCases')]
    public function test_bs_combo_boundaries(string $caseId, int $qty, bool $expectedAllowed, ?int $expectedSubtotal): void
    {
        $this->loginCustomer();

        $resp = $this->postJson('/booking/SC-101/hold', [
            'seats' => ['A1'],
            'combo_quantities' => ['CB01' => $qty],
        ]);
        $actualAllowed = ($resp->status() === 200 && (bool) $resp->json('ok'));
        $actualCount = $resp->json('summary.comboCount');
        $actualSub = $resp->json('summary.comboSubtotal');

        printf("%s | qty=%d | expected_allowed=%s actual_allowed=%s count=%s subtotal=%s\n",
            $caseId, $qty, $expectedAllowed ? 'true' : 'false', $actualAllowed ? 'true' : 'false',
            var_export($actualCount, true), var_export($actualSub, true));

        $this->assertSame($expectedAllowed, $actualAllowed, "{$caseId} (qty={$qty}) out-of-range combo must be rejected");
        if ($expectedAllowed) {
            $this->assertSame($qty, $actualCount);
            $this->assertSame($expectedSubtotal, $actualSub);
        }
    }

    public static function movieDurationCases(): array
    {
        return [
            'BS-18' => ['BS-18', 59, false],
            'BS-19' => ['BS-19', 60, true],
            'BS-20' => ['BS-20', 61, true],
            'BS-21' => ['BS-21', 239, true],
            'BS-22' => ['BS-22', 240, true],
            'BS-23' => ['BS-23', 241, false],
        ];
    }

    /** BS-18..BS-23 (R04.1): Biên thời lượng phim (59, 60, 61, 239, 240, 241 phút) qua POST /admin/movies */
    #[DataProvider('movieDurationCases')]
    public function test_bs_movie_duration_boundaries(string $caseId, int $minutes, bool $expectedAllowed): void
    {
        $this->loginAdmin();
        $code = 'PHB'.substr($caseId, -2);

        $this->post('/admin/movies', [
            'action' => 'save_movie',
            'ma_phim' => $code,
            'ten_phim' => 'Phim Biên '.$minutes,
            'the_loai' => 'Tâm lý',
            'thoi_luong' => (string) $minutes,
            'nhan_do_tuoi' => 'P',
            'ngon_ngu' => 'Tiếng Việt',
            'ngay_khoi_chieu' => '2026-12-21',
            'dinh_dang_ho_tro' => ['2D Phụ đề'],
            'trang_thai' => 'Đang chiếu',
        ])->assertRedirect();

        $mv = Phim::find($code);
        $savedMinutes = $mv ? (int) $mv->thoi_luong : null;

        printf("%s | input=%d | expected_allowed=%s saved_minutes=%s\n",
            $caseId, $minutes, $expectedAllowed ? 'true' : 'false', var_export($savedMinutes, true));

        if ($expectedAllowed) {
            $this->assertNotNull($mv);
            $this->assertSame($minutes, $savedMinutes);
        } else {
            $this->assertNotSame($minutes, $savedMinutes, "{$caseId} ({$minutes}m) should be rejected (BUG-CGV-08 saved {$savedMinutes}m)");
        }
    }

    /** BS-24 (R04.5): Biên giá vé 1 đồng trên BG03 qua POST /admin/pricing */
    public function test_bs24_pricing_one_vnd(): void
    {
        $this->loginAdmin();
        $this->post('/admin/pricing', [
            'action' => 'save_rule',
            'ma_bang_gia' => 'BG03',
            'loai_ghe' => 'VIP',
            'dinh_dang' => 'IMAX',
            'loai_ngay' => 'Cuối tuần',
            'khung_gio' => 'Sau 17:00',
            'gia_co_ban' => '1',
        ])->assertRedirect();

        $saved = (int) BangGia::findOrFail('BG03')->gia_co_ban;
        $this->get('/admin/pricing?rule=BG03')->assertStatus(200);
        printf("BS-24 | BG03 input=1 -> saved=%d\n", $saved);
        $this->assertSame(1, $saved);
    }

    public static function refundTimeCases(): array
    {
        return [
            'BS-25' => ['BS-25', '2026-12-22 13:00:00', 'A1', 120],
            'BS-26' => ['BS-26', '2026-12-22 12:59:00', 'A2', 121],
        ];
    }

    /** BS-25 & BS-26 (R06.1): Hoàn vé tại biên 120 phút (13:00) và 121 phút (12:59) cho suất 15:00 ngày 22/12/2026 */
    #[DataProvider('refundTimeCases')]
    public function test_bs_refund_time_boundaries(string $caseId, string $clock, string $seat, int $minsBefore): void
    {
        SuatChieu::create([
            'ma_suat' => 'SC-888',
            'ma_phim' => 'PH01',
            'ma_phong' => 'P01',
            'ma_bang_gia' => 'BG01',
            'ngay_chieu' => '2026-12-22',
            'bat_dau' => '2026-12-22 15:00:00',
            'ket_thuc' => '2026-12-22 17:22:00',
            'dinh_dang_chieu' => '2D Phụ đề',
            'gia_co_ban' => 75000,
            'trang_thai' => 'Mở bán',
        ]);
        foreach (PhongChieu::with('ghes')->findOrFail('P01')->ghes as $ghe) {
            Ve::create([
                'ma_ve' => 'SC-888-'.$ghe->hang_ghe.$ghe->so_thu_tu,
                'ma_suat' => 'SC-888',
                'ma_ghe' => $ghe->ma_ghe,
                'ma_bang_gia' => 'BG01',
                'trang_thai' => 'Trống',
                'gia_ban' => 75000,
            ]);
        }

        Carbon::setTestNow(Carbon::parse($clock, 'Asia/Ho_Chi_Minh'));
        $booking = app(BookingService::class);
        $ops = app(OperationsService::class);
        $don = $booking->completeOrder([
            'ma_suat' => 'SC-888',
            'ma_kh' => 'KH01',
            'seats' => [$seat],
            'payment_method' => 'MoMo / ZaloPay',
        ]);

        $elig = $ops->evaluateRefundEligibility($don->fresh(['suatChieu', 'ves.ghe']), ['BAN_VE_HOAN_VE']);
        $this->assertTrue($elig['eligible']);

        $this->loginPosStaff();
        $this->post('/ops/refund', [
            'ticket_code' => $don->ma_don,
            'refund_scope' => 'full_order',
            'refund_method' => 'Tiền mặt tại quầy',
            'reason' => "Kiểm thử biên {$caseId}",
        ])->assertRedirect();

        $after = $don->fresh();
        printf("%s | clock=%s (%dm trước 15:00) | eligible=%s status=%s refunded=%d\n",
            $caseId, $clock, $minsBefore, $elig['eligible'] ? 'true' : 'false',
            $after->trang_thai, (int) $after->so_tien_da_hoan);
        $this->assertTrue($after->isFullyRefunded());
    }

    /** BS-29 (NFR-02): Kiểm soát bcrypt, phân quyền IDOR/RBAC và HMAC webhook */
    public function test_bs29_nfr02_security_controls(): void
    {
        $kh = KhachHang::findOrFail('KH01');
        $bcryptOk = str_starts_with((string) $kh->mat_khau_bam, '$2y$') && Hash::check('cgv2026demo', $kh->mat_khau_bam);
        $this->assertTrue($bcryptOk);

        $this->loginCustomer('0912888999', 'cgv2026demo');
        $idorTicket = $this->get('/tickets?ticket=DH20261130-01')->status();
        $idorResend = $this->post('/tickets/DH20261130-01/resend-email', [])->status();
        $rbacAdmin = $this->get('/admin/movies')->status();
        $rbacOps = $this->get('/ops/refund')->status();
        $this->assertSame(403, $idorTicket);
        $this->assertSame(403, $idorResend);
        $this->assertSame(403, $rbacAdmin);
        $this->assertSame(403, $rbacOps);

        $whGateway = $this->postJson('/payment/gateway/webhook', [
            'order_id' => 'DH20261130-01',
            'status' => 'PAID',
            'amount' => 309000,
            'signature' => 'invalid-hmac',
        ])->status();
        $this->assertTrue(in_array($whGateway, [400, 403, 422], true));

        printf("BS-29-APP | bcrypt=%s idor_ticket=%d idor_resend=%d rbac_admin=%d rbac_ops=%d webhook_bad_hmac=%d\n",
            $bcryptOk ? 'true' : 'false', $idorTicket, $idorResend, $rbacAdmin, $rbacOps, $whGateway);
    }

    /** BS-30 (NFR-03): Kiểm tra ký hiệu phi màu (⊘, ◷, ×) và aria-label trên sơ đồ ghế SC-101 đủ 4 trạng thái */
    public function test_bs30_nfr03_seat_map_accessibility(): void
    {
        app(BookingService::class)->holdOrUpdateOrder([
            'ma_suat' => 'SC-101',
            'ma_kh' => 'KH02',
            'seats' => ['A1'],
            'hold_token' => 'nfr03-hold-token',
        ]);

        $this->loginCustomer('0909123456', 'cgv2026demo');
        $html = $this->get('/booking/SC-101/seats')->assertStatus(200)->getContent();

        $hasAvail = str_contains($html, 'aria-label="Ghế A2 (Thường)"');
        $hasHeld = str_contains($html, 'aria-label="Ghế A1 đang được giữ tạm"') && str_contains($html, '◷');
        $hasMaint = str_contains($html, 'aria-label="Ghế E3 đang bảo trì"') && str_contains($html, '⊘');
        $hasSold = str_contains($html, 'aria-label="Ghế D4 đã bán"') && str_contains($html, '×');

        printf("BS-30 | avail=%s held(◷)=%s maint(⊘)=%s sold(×)=%s\n",
            $hasAvail ? 'true' : 'false', $hasHeld ? 'true' : 'false',
            $hasMaint ? 'true' : 'false', $hasSold ? 'true' : 'false');

        $this->assertTrue($hasAvail && $hasHeld && $hasMaint && $hasSold);
    }
}
