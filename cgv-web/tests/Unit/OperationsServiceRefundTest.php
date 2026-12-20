<?php

namespace Tests\Unit;

use App\Models\DonHang;
use App\Services\BookingService;
use App\Services\OperationsService;
use Carbon\Carbon;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kiểm thử đơn vị cho OperationsService::evaluateRefundEligibility (CN6 - Hủy vé & Hoàn tiền).
 * Kiểm tra các ranh giới quyền hạn, trạng thái đơn, mốc 2 giờ trước suất chiếu, và ngưỡng duyệt 500.000 đ.
 */
class OperationsServiceRefundTest extends TestCase
{
    use RefreshDatabase;

    private OperationsService $opsService;

    private BookingService $bookingService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CgvDatabaseSeeder::class);
        $this->opsService = app(OperationsService::class);
        $this->bookingService = app(BookingService::class);
    }

    public function test_refund_eligibility_rejects_null_order(): void
    {
        $res = $this->opsService->evaluateRefundEligibility(null);
        $this->assertFalse($res['eligible']);
        $this->assertStringContainsString('Không tìm thấy', (string) $res['reason']);
    }

    public function test_refund_eligibility_rejects_staff_without_permission(): void
    {
        $don = $this->bookingService->completeOrder([
            'ma_suat' => 'SC-101',
            'ma_kh' => 'KH01',
            'seats' => ['A1'],
            'payment_method' => 'MoMo / ZaloPay',
        ]);

        $res = $this->opsService->evaluateRefundEligibility($don, ['SOAT_VE']);
        $this->assertFalse($res['eligible']);
        $this->assertStringContainsString('không có quyền hoàn vé', (string) $res['reason']);
    }

    public function test_refund_eligibility_rejects_unpaid_pending_order(): void
    {
        $hold = $this->bookingService->holdOrUpdateOrder([
            'ma_suat' => 'SC-101',
            'ma_kh' => 'KH01',
            'seats' => ['A1'],
            'hold_token' => 'refund-pending-tok',
        ]);

        $res = $this->opsService->evaluateRefundEligibility($hold['order'], ['BAN_VE_HOAN_VE']);
        $this->assertFalse($res['eligible']);
        $this->assertStringContainsString('Chỉ hoàn vé cho đơn đã thanh toán', (string) $res['reason']);
    }

    public function test_refund_eligibility_rejects_fnb_only_order(): void
    {
        $fnbOrder = $this->bookingService->createConcessionOrder(['CB01' => 1], 'Tiền mặt', 'NV01');
        $res = $this->opsService->evaluateRefundEligibility($fnbOrder, ['BAN_VE_HOAN_VE']);
        $this->assertFalse($res['eligible']);
        $this->assertStringContainsString('Đơn F&B không có vé xem phim', (string) $res['reason']);
    }

    public function test_refund_eligibility_enforces_2_hour_boundary_before_showtime(): void
    {
        $don = $this->bookingService->completeOrder([
            'ma_suat' => 'SC-101',
            'ma_kh' => 'KH01',
            'seats' => ['A1'],
            'payment_method' => 'MoMo / ZaloPay',
        ]);

        // Đặt suất chiếu còn 119 phút (< 2 giờ) -> bị từ chối
        $don->suatChieu->update([
            'bat_dau' => Carbon::now('Asia/Ho_Chi_Minh')->addMinutes(119),
        ]);
        $resTooClose = $this->opsService->evaluateRefundEligibility($don->fresh(['suatChieu', 'ves.ghe']), ['BAN_VE_HOAN_VE']);
        $this->assertFalse($resTooClose['eligible']);
        $this->assertStringContainsString('tối thiểu 2 giờ', (string) $resTooClose['reason']);

        // Đặt suất chiếu còn 125 phút (>= 2 giờ) -> hợp lệ
        $don->suatChieu->update([
            'bat_dau' => Carbon::now('Asia/Ho_Chi_Minh')->addMinutes(125),
        ]);
        $resOk = $this->opsService->evaluateRefundEligibility($don->fresh(['suatChieu', 'ves.ghe']), ['BAN_VE_HOAN_VE']);
        $this->assertTrue($resOk['eligible']);
        $this->assertSame('full_order', $resOk['mode']);
    }

    public function test_refund_eligibility_requires_manager_when_amount_exceeds_500k(): void
    {
        // 5 ghế VIP IMAX (5 * 135.000 = 675.000 > 500.000)
        $don = $this->bookingService->completeOrder([
            'ma_suat' => 'SC-101',
            'ma_kh' => 'KH01',
            'seats' => ['D6', 'D7', 'D8', 'D9', 'D10'],
            'payment_method' => 'MoMo / ZaloPay',
        ]);
        $don->suatChieu->update([
            'bat_dau' => Carbon::now('Asia/Ho_Chi_Minh')->addHours(5),
        ]);
        $freshDon = $don->fresh(['suatChieu', 'ves.ghe']);

        // Nhân viên thường không đủ quyền duyệt > 500.000 đ
        $resStaff = $this->opsService->evaluateRefundEligibility($freshDon, ['BAN_VE_HOAN_VE']);
        $this->assertFalse($resStaff['eligible']);
        $this->assertTrue($resStaff['requiresManagerApproval']);
        $this->assertStringContainsString('QUAN_LY_RAP', (string) $resStaff['reason']);

        // Quản lý rạp duyệt được
        $resMgr = $this->opsService->evaluateRefundEligibility($freshDon, ['BAN_VE_HOAN_VE', 'QUAN_LY_RAP']);
        $this->assertTrue($resMgr['eligible']);
        $this->assertSame(675000, $resMgr['refundAmount']);
    }
}
