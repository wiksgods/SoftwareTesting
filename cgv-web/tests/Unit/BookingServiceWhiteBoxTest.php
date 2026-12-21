<?php

namespace Tests\Unit;

use App\Models\KhachHang;
use App\Models\SuatChieu;
use App\Models\Voucher;
use App\Services\BookingService;
use Carbon\Carbon;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Kiểm thử đơn vị & hộp trắng cho BookingService (Hàm #2: calculateSummary, holdOrUpdateOrder, buildSeatInventory).
 * Áp dụng: Basis Path, Loop Testing (0, 1, 2, nhiều phần tử), MC/DC đổi điểm, Decision Table & EP/BVA từ CSV.
 */
class BookingServiceWhiteBoxTest extends TestCase
{
    use RefreshDatabase;

    private BookingService $bookingService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CgvDatabaseSeeder::class);
        $this->bookingService = app(BookingService::class);
    }

    /**
     * @return array<string, array{0: int, 1: string[], 2: bool, 3: string}>
     */
    public static function seatCountBvaCsvProvider(): array
    {
        $path = dirname(__DIR__, 3).'/tests/data/ep_bva_seat_count.csv';
        $rows = [];
        if (($h = fopen($path, 'r')) !== false) {
            fgetcsv($h, 0, ',', '"', '');
            while (($data = fgetcsv($h, 0, ',', '"', '')) !== false) {
                if (count($data) < 5) {
                    continue;
                }
                $seats = $data[2] === '' ? [] : explode('|', $data[2]);
                $rows[$data[0]] = [
                    (int) $data[1],
                    $seats,
                    strtolower($data[3]) === 'true',
                    (string) $data[4],
                ];
            }
            fclose($h);
        }

        return $rows;
    }

    #[DataProvider('seatCountBvaCsvProvider')]
    public function test_hold_order_seat_count_ep_bva_from_csv(int $count, array $seats, bool $expectedValid, string $note): void
    {
        if (! $expectedValid) {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Vui lòng chọn từ 1 đến tối đa 8 ghế');
        }

        $res = $this->bookingService->holdOrUpdateOrder([
            'ma_suat' => 'SC-101',
            'ma_kh' => 'KH01',
            'seats' => $seats,
            'hold_token' => 'test-token-bva-'.$count,
        ]);

        if ($expectedValid) {
            $this->assertCount($count, $res['summary']['seats'], $note);
        }
    }

    /**
     * @return array<string, array{0: string[], 1: string, 2: bool, 3: string, 4: int, 5: int, 6: bool, 7: string}>
     */
    public static function decisionTablePricingCsvProvider(): array
    {
        $path = dirname(__DIR__, 3).'/tests/data/decision_table_pricing.csv';
        $rows = [];
        if (($h = fopen($path, 'r')) !== false) {
            fgetcsv($h, 0, ',', '"', '');
            while (($data = fgetcsv($h, 0, ',', '"', '')) !== false) {
                if (count($data) < 9) {
                    continue;
                }
                $seats = explode('|', $data[1]);
                $rows[$data[0]] = [
                    $seats,
                    (string) $data[2],
                    strtolower($data[3]) === 'true',
                    (string) $data[4],
                    (int) $data[5],
                    (int) $data[6],
                    strtolower($data[7]) === 'true',
                    (string) $data[8],
                ];
            }
            fclose($h);
        }

        return $rows;
    }

    #[DataProvider('decisionTablePricingCsvProvider')]
    public function test_calculate_summary_decision_table_from_csv(
        array $seats,
        string $voucherCode,
        bool $redeemPoints,
        string $customerTier,
        int $customerPoints,
        int $expectedDiscount,
        bool $expectVoucherError,
        string $note
    ): void {
        $showtime = SuatChieu::with(['phongChieu.ghes', 'phongChieu.rapChieu'])->findOrFail('SC-101');
        $khCode = match ($customerTier) {
            'VIP' => 'KH02',
            'Gold' => 'KH01',
            default => 'KH03',
        };
        $customer = KhachHang::with('theHoiVien')->findOrFail($khCode);
        if ($customer->theHoiVien && (int) $customer->theHoiVien->diem_tich_luy !== $customerPoints) {
            $customer->theHoiVien->update(['diem_tich_luy' => $customerPoints]);
            $customer->refresh()->load('theHoiVien');
        }
        $this->assertSame($customerPoints, (int) $customer->theHoiVien?->diem_tich_luy, $note);

        $summary = $this->bookingService->calculateSummary(
            $showtime,
            $seats,
            [],
            $voucherCode,
            $redeemPoints,
            $customer
        );

        $this->assertSame($expectedDiscount, $summary['discount'], $note);
        if ($expectVoucherError) {
            $this->assertNotNull($summary['voucherError'], $note);
        } else {
            $this->assertNull($summary['voucherError'], $note);
        }
    }

    // === LOOP TESTING & WHITE-BOX PATHS CHO calculateSummary() ===

    /** Loop = 0 ghế, 0 combo */
    public function test_calculate_summary_loop_zero_seats_zero_combos(): void
    {
        $showtime = SuatChieu::with(['phongChieu.ghes', 'phongChieu.rapChieu'])->findOrFail('SC-101');
        $summary = $this->bookingService->calculateSummary($showtime, [], []);

        $this->assertSame(0, $summary['ticketSubtotal']);
        $this->assertSame(0, $summary['comboSubtotal']);
        $this->assertSame(0, $summary['totalPayable']);
        $this->assertSame('0 vé', $summary['unitPriceLabel']);
        $this->assertSame('Không kèm combo', $summary['comboSummary']);
    }

    /** Loop nhiều loại ghế (Thường + VIP + Sweetbox) + nhiều combo + voucher phần trăm */
    public function test_calculate_summary_mixed_seat_tiers_combos_and_percent_voucher(): void
    {
        $showtime = SuatChieu::with(['phongChieu.ghes', 'phongChieu.rapChieu'])->findOrFail('SC-101');
        // Tạo voucher % hợp lệ cho mọi hạng
        Voucher::updateOrCreate(['ma_voucher' => 'TEST-PCT-10'], [
            'tieu_de' => 'Test 10%',
            'badge' => 'TEST',
            'hang_yeu_cau' => 'ALL',
            'hien_thi_giam' => '10%',
            'loai_giam' => 'percent',
            'gia_tri_giam' => 10,
            'don_toi_thieu' => 100000,
            'han_su_dung' => Carbon::today('Asia/Ho_Chi_Minh')->addDays(10)->toDateString(),
            'so_luot_con_lai' => 5,
            'quy_tac' => [],
            'trang_thai' => 'Còn hiệu lực',
            'da_luu' => false,
        ]);

        $summary = $this->bookingService->calculateSummary(
            $showtime,
            ['A1', 'D1', 'E1'],
            ['CB01' => 1, 'CB02' => 2, 'INVALID' => 3, 'CB03' => 0],
            'TEST-PCT-10',
            false,
            KhachHang::with('theHoiVien')->find('KH01')
        );

        $this->assertSame('SWEETBOX', $summary['seatTierLabel']);
        $this->assertSame(3, $summary['comboCount']);
        $this->assertSame(89000 + 2 * 119000, $summary['comboSubtotal']);
        $expectedDiscount = (int) round(($summary['ticketSubtotal'] * 10) / 100);
        $this->assertSame($expectedDiscount, $summary['discount']);
        $this->assertSame($summary['ticketSubtotal'] + $summary['comboSubtotal'] - $expectedDiscount, $summary['totalPayable']);
    }

    /** Nhánh voucher bị tạm ngừng & voucher hết lượt sử dụng */
    public function test_calculate_summary_inactive_and_exhausted_voucher_branches(): void
    {
        $showtime = SuatChieu::with(['phongChieu.ghes', 'phongChieu.rapChieu'])->findOrFail('SC-101');
        $kh = KhachHang::with('theHoiVien')->find('KH01');

        Voucher::updateOrCreate(['ma_voucher' => 'TEST-PAUSED'], [
            'tieu_de' => 'Paused',
            'badge' => 'PAUSED',
            'hang_yeu_cau' => 'ALL',
            'hien_thi_giam' => '20.000 đ',
            'loai_giam' => 'fixed',
            'gia_tri_giam' => 20000,
            'don_toi_thieu' => 50000,
            'han_su_dung' => Carbon::today('Asia/Ho_Chi_Minh')->addDays(10)->toDateString(),
            'so_luot_con_lai' => 5,
            'quy_tac' => [],
            'trang_thai' => 'Tạm ngưng',
            'da_luu' => false,
        ]);

        $res1 = $this->bookingService->calculateSummary($showtime, ['D1', 'D2'], [], 'TEST-PAUSED', false, $kh);
        $this->assertStringContainsString('không còn hiệu lực', (string) $res1['voucherError']);

        Voucher::updateOrCreate(['ma_voucher' => 'TEST-ZERO'], [
            'tieu_de' => 'Zero uses',
            'badge' => 'ZERO',
            'hang_yeu_cau' => 'ALL',
            'hien_thi_giam' => '20.000 đ',
            'loai_giam' => 'fixed',
            'gia_tri_giam' => 20000,
            'don_toi_thieu' => 50000,
            'han_su_dung' => Carbon::today('Asia/Ho_Chi_Minh')->addDays(10)->toDateString(),
            'so_luot_con_lai' => 0,
            'quy_tac' => [],
            'trang_thai' => 'Còn hiệu lực',
            'da_luu' => false,
        ]);

        $res2 = $this->bookingService->calculateSummary($showtime, ['D1', 'D2'], [], 'TEST-ZERO', false, $kh);
        $this->assertStringContainsString('hết lượt sử dụng', (string) $res2['voucherError']);
    }

    /**
     * MC/DC cặp độc lập cho điều kiện A ($redeemPoints): giữ cố định B ($card != null) và C (diem_tich_luy = 1450 >= 500),
     * chỉ thay đổi duy nhất lựa chọn đổi điểm (false -> 0 đ, true -> 50.000 đ).
     */
    public function test_calculate_summary_mcdc_redeem_points_flag_only(): void
    {
        $showtime = SuatChieu::with(['phongChieu.ghes', 'phongChieu.rapChieu'])->findOrFail('SC-101');
        $customer = KhachHang::with('theHoiVien')->findOrFail('KH01');
        $this->assertGreaterThanOrEqual(500, (int) $customer->theHoiVien?->diem_tich_luy);

        $withoutRedeem = $this->bookingService->calculateSummary($showtime, ['D1', 'D2'], [], '', false, $customer);
        $withRedeem = $this->bookingService->calculateSummary($showtime, ['D1', 'D2'], [], '', true, $customer);

        $this->assertSame(0, $withoutRedeem['discount']);
        $this->assertSame(50000, $withRedeem['discount']);
        $this->assertSame($withoutRedeem['ticketSubtotal'] - 50000, $withRedeem['totalPayable']);
    }

    /** MC/DC cho điều kiện đổi điểm (redeemPoints=true, customer=null -> $card=null) và cắt trần discount */
    public function test_calculate_summary_redeem_without_customer_and_discount_cap(): void
    {
        $showtime = SuatChieu::with(['phongChieu.ghes', 'phongChieu.rapChieu'])->findOrFail('SC-101');

        // redeemPoints=true nhưng $customer=null -> không cộng giảm giá
        $resNoCard = $this->bookingService->calculateSummary($showtime, ['A1'], [], '', true, null);
        $this->assertSame(0, $resNoCard['discount']);

        // Voucher vượt quá ticketSubtotal -> bị cắt trần đúng bằng ticketSubtotal
        Voucher::updateOrCreate(['ma_voucher' => 'TEST-HUGE'], [
            'tieu_de' => 'Huge',
            'badge' => 'HUGE',
            'hang_yeu_cau' => 'ALL',
            'hien_thi_giam' => '500.000 đ',
            'loai_giam' => 'fixed',
            'gia_tri_giam' => 500000,
            'don_toi_thieu' => 50000,
            'han_su_dung' => Carbon::today('Asia/Ho_Chi_Minh')->addDays(10)->toDateString(),
            'so_luot_con_lai' => 5,
            'quy_tac' => [],
            'trang_thai' => 'Còn hiệu lực',
            'da_luu' => false,
        ]);

        $resCap = $this->bookingService->calculateSummary($showtime, ['A1'], ['CB01' => 1], 'TEST-HUGE', false, null);
        $this->assertSame($resCap['ticketSubtotal'], $resCap['discount']);
        $this->assertSame($resCap['comboSubtotal'], $resCap['totalPayable']);
    }

    /**
     * Regression test cho BUG-05: buildSeatInventory() phải tính đúng giá theo ngày/giờ suất chiếu
     * (Ngày thường trước 17:00 ghế Thường 2D = 75.000 đ, không được hardcode Cuối tuần Sau 17:00 = 95.000 đ).
     */
    public function test_build_seat_inventory_matches_showtime_weekday_morning_pricing(): void
    {
        $st = SuatChieu::with(['phongChieu.rapChieu'])->findOrFail('SC-102');
        $st->bat_dau = Carbon::parse('2026-12-21 10:00:00', 'Asia/Ho_Chi_Minh'); // Thứ Hai trước 17:00
        $st->ngay_chieu = Carbon::parse('2026-12-21', 'Asia/Ho_Chi_Minh');

        $inventory = $this->bookingService->buildSeatInventory($st);

        $this->assertArrayHasKey('A1', $inventory);
        $this->assertSame(75000, $inventory['A1']['price'], 'BUG-05: Giá ghế trên sơ đồ phải khớp bảng giá Ngày thường Trước 17:00 (75.000 đ)');
    }
}
