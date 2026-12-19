<?php

namespace App\Services;

use App\Exceptions\SeatConflictException;
use App\Mail\TicketConfirmationMail;
use App\Models\ChiTietCombo;
use App\Models\Combo;
use App\Models\DonHang;
use App\Models\GiaoDichThanhToan;
use App\Models\KhachHang;
use App\Models\SuatChieu;
use App\Models\ThamSo;
use App\Models\TheHoiVien;
use App\Models\Ve;
use App\Models\Voucher;
use App\Repositories\BangGiaKhuyenMaiRepository;
use App\Repositories\DonHangVeRepository;
use App\Repositories\KhachHangRepository;
use App\Repositories\SuatChieuRepository;
use App\Support\CgvFormat;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Tầng nghiệp vụ (BLL / BUS): DatVeBUS, VeBUS, ThanhToanBUS.
 */
class BookingService
{
    public function __construct(
        private SuatChieuRepository $showtimeRepo,
        private DonHangVeRepository $orderRepo,
        private KhachHangRepository $customerRepo,
        private BangGiaKhuyenMaiRepository $pricingRepo,
        private InventoryService $inventoryService,
    ) {}

    /**
     * Xây dựng bản đồ ghế + đơn giá từng ghế cho một suất chiếu (dùng chung cho Đặt vé & POS).
     *
     * @return array<string, array{type: string, status: string, roomMaintenance: bool, price: int}>
     */
    public function buildSeatInventory(SuatChieu $showtime): array
    {
        $tickets = $this->orderRepo->ticketsForShowtime($showtime->ma_suat);
        $inventory = [];

        foreach ($tickets as $ve) {
            if (! $ve->ghe) {
                continue;
            }
            $code = $ve->ghe->hang_ghe.$ve->ghe->so_thu_tu;
            $inventory[$code] = [
                'type' => $ve->ghe->loai_ghe,
                'status' => $ve->trang_thai,
                'roomMaintenance' => $ve->ghe->trang_thai === 'Bảo trì',
                'price' => $this->pricingRepo->resolveSeatPrice(
                    $ve->ghe->loai_ghe,
                    $showtime->dinh_dang_chieu,
                    'Cuối tuần',
                    'Sau 17:00',
                    (int) $showtime->gia_co_ban
                ),
            ];
        }

        return $inventory;
    }

    /**
     * Chọn mặc định tối đa 2 ghế trống hợp lệ (ưu tiên D4/D5 hoặc hàng D, không bao giờ trả về ghế đã bán).
     *
     * @param  array<string, array{type: string, status: string, roomMaintenance: bool, price: int}>  $seatInventory
     * @return string[]
     */
    public function pickDefaultAvailableSeats(array $seatInventory): array
    {
        $isAvailable = fn (string $code): bool => isset($seatInventory[$code])
            && $seatInventory[$code]['status'] === 'Trống'
            && ! $seatInventory[$code]['roomMaintenance'];

        foreach ([['D4', 'D5'], ['D6', 'D7'], ['C3', 'C4']] as $pair) {
            if ($isAvailable($pair[0]) && $isAvailable($pair[1])) {
                return $pair;
            }
        }

        $picked = [];
        foreach ($seatInventory as $code => $info) {
            if ($info['status'] === 'Trống' && ! $info['roomMaintenance']) {
                $picked[] = $code;
                if (count($picked) >= 2) {
                    break;
                }
            }
        }

        return $picked;
    }

    /**
     * Tính chi tiết giá vé theo bảng giá động, combo, voucher và đổi điểm (RB2, RB4, RB6).
     *
     * @param  string[]  $seatCodes
     * @param  array<string, int>  $comboQuantities
     * @return array<string, mixed>
     */
    public function calculateSummary(
        SuatChieu $showtime,
        array $seatCodes,
        array $comboQuantities,
        string $voucherCode = '',
        bool $redeemPoints = false,
        ?KhachHang $customer = null
    ): array {
        $seatCodes = array_values(array_unique(array_filter(array_map('strtoupper', $seatCodes))));
        $seatsByCode = [];
        if ($showtime->phongChieu) {
            foreach ($showtime->phongChieu->ghes as $ghe) {
                $seatsByCode[$ghe->hang_ghe.$ghe->so_thu_tu] = $ghe;
            }
        }

        $ticketSubtotal = 0;
        $seatPrices = [];
        $seatBreakdown = [];
        $hasVip = false;
        $hasSweetbox = false;

        foreach ($seatCodes as $code) {
            $ghe = $seatsByCode[$code] ?? null;
            $loaiGhe = $ghe?->loai_ghe ?? (
                str_starts_with($code, 'C') || str_starts_with($code, 'D')
                    ? 'VIP'
                    : (str_starts_with($code, 'E') ? 'Sweetbox' : 'Thường')
            );
            if ($loaiGhe === 'VIP') {
                $hasVip = true;
            }
            if ($loaiGhe === 'Sweetbox') {
                $hasSweetbox = true;
            }

            $price = $this->pricingRepo->resolveSeatPriceForShowtime($loaiGhe, $showtime);
            $seatPrices[$code] = $price;
            $seatBreakdown[] = [
                'code' => $code,
                'type' => $loaiGhe,
                'price' => $price,
            ];
            $ticketSubtotal += $price;
        }

        $combos = $this->pricingRepo->allCombos()->keyBy('ma_combo');
        $comboLines = [];
        $comboSubtotal = 0;
        $comboCount = 0;
        $comboNames = [];

        foreach ($comboQuantities as $comboId => $qty) {
            $qty = max(0, (int) $qty);
            if ($qty === 0 || ! isset($combos[$comboId])) {
                continue;
            }
            /** @var Combo $c */
            $c = $combos[$comboId];
            $lineTotal = (int) $c->don_gia * $qty;
            $comboSubtotal += $lineTotal;
            $comboCount += $qty;
            $comboNames[] = $qty.' × '.$c->ten_combo;
            $comboLines[] = [
                'ma_combo' => $c->ma_combo,
                'ten_combo' => $c->ten_combo,
                'so_luong' => $qty,
                'don_gia' => (int) $c->don_gia,
                'thanh_tien' => $lineTotal,
            ];
        }

        $discount = 0;
        $appliedVoucher = null;
        $voucherError = null;
        $voucherMessage = null;
        $cleanVoucher = strtoupper(trim($voucherCode));
        $todayVn = Carbon::today('Asia/Ho_Chi_Minh');

        if ($cleanVoucher !== '') {
            $v = $this->pricingRepo->findVoucher($cleanVoucher);
            if (! $v) {
                $voucherError = "Mã ưu đãi \"{$cleanVoucher}\" không tồn tại trên hệ thống.";
            } elseif ($v->trang_thai === 'Hết hạn' || ($v->han_su_dung && $v->han_su_dung->lt($todayVn))) {
                $expStr = $v->han_su_dung ? $v->han_su_dung->format('d/m/Y') : 'trước đó';
                $voucherError = "Mã {$v->ma_voucher} đã hết hạn sử dụng (hạn {$expStr}).";
            } elseif ($v->trang_thai !== 'Còn hiệu lực') {
                $voucherError = "Mã {$v->ma_voucher} hiện không còn hiệu lực ({$v->trang_thai}).";
            } elseif ($v->so_luot_con_lai <= 0) {
                $voucherError = "Mã {$v->ma_voucher} đã hết lượt sử dụng.";
            } else {
                $eligibility = $v->checkEligibility($customer);
                if (! $eligibility['ok']) {
                    $voucherError = $eligibility['message'];
                } elseif ($ticketSubtotal < (int) $v->don_toi_thieu) {
                    $need = CgvFormat::vnd((int) $v->don_toi_thieu);
                    $missing = CgvFormat::vnd((int) $v->don_toi_thieu - $ticketSubtotal);
                    $voucherError = "Mã {$v->ma_voucher} yêu cầu tiền vé tối thiểu {$need} (đơn hiện tại còn thiếu {$missing}).";
                } else {
                    $appliedVoucher = $v;
                    $discount += $v->loai_giam === 'fixed'
                        ? (int) $v->gia_tri_giam
                        : (int) round(($ticketSubtotal * (int) $v->gia_tri_giam) / 100);
                    $voucherMessage = "Đã áp dụng mã {$v->ma_voucher} (giảm {$v->hien_thi_giam}).";
                }
            }
        }

        $card = $customer?->theHoiVien;
        $redeemCost = ThamSo::intValue('REDEEM_POINTS_COST', 500);
        $redeemDiscount = ThamSo::intValue('REDEEM_DISCOUNT_AMOUNT', 50000);
        if ($redeemPoints && $card && $card->diem_tich_luy >= $redeemCost) {
            $discount += $redeemDiscount;
        }
        $discount = min($discount, $ticketSubtotal);
        $totalPayable = max(0, $ticketSubtotal + $comboSubtotal - $discount);
        [$dayType, $timeSlot] = $this->pricingRepo->resolveScheduleRuleParams($showtime);

        $uniquePrices = array_values(array_unique(array_values($seatPrices)));
        $seatCount = count($seatCodes);
        $unitPriceLabel = $seatCount === 0
            ? '0 vé'
            : (count($uniquePrices) === 1
                ? $seatCount.' vé × '.CgvFormat::vnd($uniquePrices[0])
                : $seatCount.' vé');

        return [
            'seats' => $seatCodes,
            'seatPrices' => $seatPrices,
            'seatBreakdown' => $seatBreakdown,
            'seatTierLabel' => $hasSweetbox ? 'SWEETBOX' : ($hasVip ? 'GHẾ VIP' : 'GHẾ THƯỜNG'),
            'seatTierTicketBadge' => $hasSweetbox ? 'SWEETBOX' : ($hasVip ? 'GHẾ VIP' : 'GHẾ THƯỜNG'),
            'unitPriceLabel' => $unitPriceLabel,
            'cinemaSurcharge' => (int) ($showtime->phongChieu?->rapChieu?->phu_thu_rap ?? 0),
            'pricingContext' => [
                'dayType' => $dayType,
                'timeSlot' => $timeSlot,
                'format' => $showtime->dinh_dang_chieu,
                'cinema' => $showtime->phongChieu?->rapChieu?->ten_rap ?? 'CGV Cinemas',
            ],
            'ticketSubtotal' => $ticketSubtotal,
            'comboLines' => $comboLines,
            'comboSubtotal' => $comboSubtotal,
            'comboCount' => $comboCount,
            'comboSummary' => $comboNames ? implode(', ', $comboNames) : 'Không kèm combo',
            'appliedVoucher' => $appliedVoucher,
            'voucherError' => $voucherError,
            'voucherMessage' => $voucherMessage,
            'discount' => $discount,
            'totalPayable' => $totalPayable,
        ];
    }

    /**
     * Giải phóng các lượt giữ ghế đã quá hạn tại máy chủ và mở bán lại ghế (GH03).
     */
    public function releaseExpiredHolds(?string $showtimeId = null): int
    {
        $now = Carbon::now('Asia/Ho_Chi_Minh');

        $expiredOrders = DonHang::query()
            ->where('trang_thai', 'Chờ thanh toán')
            ->whereNotNull('han_giu_cho')
            ->where('han_giu_cho', '<=', $now)
            ->when($showtimeId, fn ($q) => $q->where('ma_suat', $showtimeId))
            ->get();

        $expiredIds = $expiredOrders->pluck('ma_don')->all();
        if (count($expiredIds) > 0) {
            Ve::whereIn('ma_don', $expiredIds)
                ->where('trang_thai', 'Đang giữ')
                ->update([
                    'ma_don' => null,
                    'trang_thai' => 'Trống',
                    'thoi_gian_giu_cho' => null,
                ]);

            DonHang::whereIn('ma_don', $expiredIds)
                ->where('trang_thai', 'Chờ thanh toán')
                ->update(['trang_thai' => 'Hết hạn']);
        }

        // Dọn thêm vé Đang giữ quá hạn (nếu không gắn đơn chờ)
        Ve::query()
            ->where('trang_thai', 'Đang giữ')
            ->whereNotNull('thoi_gian_giu_cho')
            ->where('thoi_gian_giu_cho', '<=', $now)
            ->when($showtimeId, fn ($q) => $q->where('ma_suat', $showtimeId))
            ->update([
                'ma_don' => null,
                'trang_thai' => 'Trống',
                'thoi_gian_giu_cho' => null,
            ]);

        return count($expiredIds);
    }

    /**
     * Tìm đơn chờ còn hạn của người giữ trên suất chiếu (GH02, GH03, GH06).
     */
    public function findActiveHold(
        ?string $holdOrderId = null,
        ?string $showtimeId = null,
        ?string $customerId = null,
        ?string $holdToken = null
    ): ?DonHang {
        $this->releaseExpiredHolds($showtimeId);
        $now = Carbon::now('Asia/Ho_Chi_Minh');

        $query = DonHang::with(['chiTietCombos', 'voucher'])
            ->where('trang_thai', 'Chờ thanh toán')
            ->where('han_giu_cho', '>', $now);

        if ($holdOrderId) {
            $order = (clone $query)->find($holdOrderId);
            if ($order && ($holdToken === null || $order->hold_token === null || $order->hold_token === $holdToken)
                && ($customerId === null || $order->ma_kh === null || $order->ma_kh === $customerId)
            ) {
                return $order;
            }
        }

        if ($showtimeId && $holdToken) {
            return (clone $query)
                ->where('ma_suat', $showtimeId)
                ->where('hold_token', $holdToken)
                ->when($customerId, fn ($q) => $q->where('ma_kh', $customerId))
                ->latest('thoi_gian_tao')
                ->first();
        }

        return null;
    }

    /**
     * Tạo mới hoặc cập nhật đơn chờ giữ ghế tại máy chủ, chống giữ trùng đồng thời (GH02, GH03, GH06).
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function holdOrUpdateOrder(array $params): array
    {
        $maxSeats = ThamSo::intValue('SO_GHE_TOI_DA', 8);
        $seatCodes = array_values(array_unique(array_filter(array_map('strtoupper', $params['seats'] ?? []))));
        if (count($seatCodes) === 0 || count($seatCodes) > $maxSeats) {
            throw new RuntimeException("Vui lòng chọn từ 1 đến tối đa {$maxSeats} ghế cho mỗi đơn.");
        }

        return DB::transaction(function () use ($params, $seatCodes) {
            $now = Carbon::now('Asia/Ho_Chi_Minh');
            $maSuat = (string) $params['ma_suat'];
            $this->releaseExpiredHolds($maSuat);

            $showtime = $this->showtimeRepo->findDetailed($maSuat);
            if ($showtime->isPast() || $showtime->isClosed()) {
                throw new RuntimeException($showtime->bookingBlockReason() ?? 'Suất chiếu đã ngừng nhận đặt vé.');
            }

            $customer = ! empty($params['ma_kh'])
                ? $this->customerRepo->findCustomerWithCard($params['ma_kh'])
                : null;
            $holdToken = trim((string) ($params['hold_token'] ?? ''));

            $existingHold = $this->findActiveHold(
                $params['hold_order_id'] ?? null,
                $maSuat,
                $customer?->ma_kh,
                $holdToken !== '' ? $holdToken : null
            );

            $seatIds = [];
            foreach ($seatCodes as $code) {
                $seatIds[$code] = $showtime->ma_phong.'-'.$code;
            }

            $tickets = Ve::with('ghe')
                ->where('ma_suat', $showtime->ma_suat)
                ->whereIn('ma_ghe', array_values($seatIds))
                ->lockForUpdate()
                ->get()
                ->keyBy('ma_ghe');

            $conflictReasons = [];
            foreach ($seatCodes as $code) {
                $maGhe = $seatIds[$code];
                /** @var Ve|null $ve */
                $ve = $tickets[$maGhe] ?? null;

                if (! $ve || $ve->ghe?->trang_thai === 'Bảo trì' || in_array($ve->trang_thai, ['Bảo trì', 'Đã hủy'], true)) {
                    $conflictReasons[$code] = 'đang bảo trì';
                } elseif (in_array($ve->trang_thai, ['Đã bán', 'Đã sử dụng'], true)) {
                    $conflictReasons[$code] = 'đã bán';
                } elseif ($ve->trang_thai === 'Đang giữ') {
                    $heldBySelf = $existingHold && $ve->ma_don === $existingHold->ma_don;
                    if (! $heldBySelf) {
                        $conflictReasons[$code] = 'đang được khách khác giữ';
                    }
                } elseif ($ve->trang_thai !== 'Trống') {
                    $conflictReasons[$code] = 'không khả dụng';
                }
            }

            if (count($conflictReasons) > 0) {
                $codesText = implode(', ', array_keys($conflictReasons));
                $details = collect($conflictReasons)->map(fn ($r, $c) => "{$c} ({$r})")->implode(', ');
                throw new SeatConflictException(
                    array_keys($conflictReasons),
                    "Ghế {$codesText} hiện đã bận hoặc không thể đặt ({$details}). Vui lòng chọn lại ghế khác."
                );
            }

            $summary = $this->calculateSummary(
                $showtime,
                $seatCodes,
                $params['combo_quantities'] ?? [],
                $params['voucher_code'] ?? '',
                (bool) ($params['redeem_points'] ?? false),
                $customer
            );

            $holdMinutes = ThamSo::intValue('THOI_GIAN_GIU_GHE', 10);
            $expiresAt = $existingHold?->han_giu_cho
                ? $existingHold->han_giu_cho->copy()
                : $now->copy()->ceilSecond()->addMinutes($holdMinutes);

            if ($existingHold) {
                $holdOrder = $existingHold;
                // Trả lại các ghế trước đó nếu người dùng quay lại đổi ghế khi còn hạn (GH06)
                Ve::where('ma_suat', $showtime->ma_suat)
                    ->where('ma_don', $holdOrder->ma_don)
                    ->where('trang_thai', 'Đang giữ')
                    ->whereNotIn('ma_ghe', array_values($seatIds))
                    ->update([
                        'ma_don' => null,
                        'trang_thai' => 'Trống',
                        'thoi_gian_giu_cho' => null,
                    ]);

                $holdOrder->update([
                    'ma_voucher' => $summary['appliedVoucher']?->ma_voucher,
                    'tong_tien_ve' => $summary['ticketSubtotal'],
                    'tong_tien_combo' => $summary['comboSubtotal'],
                    'tien_giam_gia' => $summary['discount'],
                    'tong_thanh_toan' => $summary['totalPayable'],
                    'phuong_thuc' => $params['payment_method'] ?? $holdOrder->phuong_thuc ?? 'VietQR / Ngân hàng (payOS)',
                    'ghe_tom_tat' => implode(', ', $seatCodes),
                    'hang_ghe_label' => $summary['seatTierLabel'],
                    'combo_tom_tat' => $summary['comboSummary'],
                    'so_luong_combo' => $summary['comboCount'],
                    'email_nhan_ve' => $customer?->email ?? $holdOrder->email_nhan_ve,
                ]);
                ChiTietCombo::where('ma_don', $holdOrder->ma_don)->delete();
                foreach ($summary['comboLines'] as $line) {
                    ChiTietCombo::create([
                        'ma_don' => $holdOrder->ma_don,
                        'ma_combo' => $line['ma_combo'],
                        'so_luong' => $line['so_luong'],
                        'don_gia' => $line['don_gia'],
                        'thanh_tien' => $line['thanh_tien'],
                    ]);
                }
            } else {
                $orderCode = 'DH'.$now->format('YmdHis').'-'.random_int(100, 999);
                $holdOrder = $this->orderRepo->createOrderRecord([
                    'ma_don' => $orderCode,
                    'ma_kh' => $customer?->ma_kh,
                    'ma_nv' => null,
                    'ma_voucher' => $summary['appliedVoucher']?->ma_voucher,
                    'kenh_ban' => 'Trực tuyến',
                    'thoi_gian_tao' => $now,
                    'han_giu_cho' => $expiresAt,
                    'tong_tien_ve' => $summary['ticketSubtotal'],
                    'tong_tien_combo' => $summary['comboSubtotal'],
                    'tien_giam_gia' => $summary['discount'],
                    'tong_thanh_toan' => $summary['totalPayable'],
                    'phuong_thuc' => $params['payment_method'] ?? 'VietQR / Ngân hàng (payOS)',
                    'ma_suat' => $showtime->ma_suat,
                    'ma_ve_hien_thi' => 'HOLD-'.substr($orderCode, -6),
                    'ma_fb_hien_thi' => null,
                    'ghe_tom_tat' => implode(', ', $seatCodes),
                    'hang_ghe_label' => $summary['seatTierLabel'],
                    'combo_tom_tat' => $summary['comboSummary'],
                    'so_luong_combo' => $summary['comboCount'],
                    'ten_nguoi_giu' => $customer?->ho_ten ?? 'Khách CGV',
                    'email_nhan_ve' => $customer?->email,
                    'hold_token' => $holdToken !== '' ? $holdToken : null,
                    'nam_sinh_nguoi_giu' => $customer?->ngay_sinh ? (int) $customer->ngay_sinh->format('Y') : 2000,
                    'trang_thai' => 'Chờ thanh toán',
                ], $summary['comboLines']);
            }

            // Chiếm ghế nguyên tử (chỉ thành công cho đúng 1 luồng cạnh tranh - GH02)
            $claimedCount = Ve::where('ma_suat', $showtime->ma_suat)
                ->whereIn('ma_ghe', array_values($seatIds))
                ->where(function ($q) use ($holdOrder) {
                    $q->where('trang_thai', 'Trống')
                        ->orWhere(function ($q2) use ($holdOrder) {
                            $q2->where('trang_thai', 'Đang giữ')
                                ->where('ma_don', $holdOrder->ma_don);
                        });
                })
                ->update([
                    'ma_don' => $holdOrder->ma_don,
                    'trang_thai' => 'Đang giữ',
                    'thoi_gian_giu_cho' => $expiresAt,
                ]);

            if ($claimedCount !== count($seatIds)) {
                throw new SeatConflictException(
                    $seatCodes,
                    'Ghế '.implode(', ', $seatCodes).' vừa được người khác giữ đồng thời. Vui lòng chọn lại ghế khác.'
                );
            }

            foreach ($seatCodes as $code) {
                Ve::where('ma_suat', $showtime->ma_suat)
                    ->where('ma_ghe', $seatIds[$code])
                    ->where('ma_don', $holdOrder->ma_don)
                    ->update(['gia_ban' => $summary['seatPrices'][$code] ?? (int) $showtime->gia_co_ban]);
            }

            return [
                'order' => $holdOrder->fresh(['chiTietCombos']),
                'summary' => $summary,
                'expiresAt' => $expiresAt,
                'remainingSeconds' => $now->greaterThanOrEqualTo($expiresAt)
                    ? 0
                    : min($holdMinutes * 60, (int) ceil($now->diffInSeconds($expiresAt, false))),
            ];
        }, 3);
    }

    /**
     * Hủy chủ động một đơn giữ chỗ và mở bán lại ghế ngay lập tức.
     */
    public function releaseHoldOrder(string $holdOrderId, ?string $customerId = null): bool
    {
        return DB::transaction(function () use ($holdOrderId, $customerId) {
            $order = DonHang::where('ma_don', $holdOrderId)
                ->where('trang_thai', 'Chờ thanh toán')
                ->when($customerId, fn ($q) => $q->where('ma_kh', $customerId))
                ->lockForUpdate()
                ->first();

            if (! $order) {
                return false;
            }

            Ve::where('ma_don', $order->ma_don)
                ->where('trang_thai', 'Đang giữ')
                ->update([
                    'ma_don' => null,
                    'trang_thai' => 'Trống',
                    'thoi_gian_giu_cho' => null,
                ]);

            $order->update(['trang_thai' => 'Đã hủy']);

            return true;
        });
    }

    /**
     * Khóa ghế và hoàn tất đặt vé (hoặc bán tại quầy) trong 1 giao dịch nguyên tử (RB2, RB4, RB5, RB6, RB7, RB8, GH02-GH06).
     *
     * @param  string[]  $seatCodes
     * @param  array<string, int>  $comboQuantities
     */
    public function completeOrder(array $params): DonHang
    {
        $maxSeats = ThamSo::intValue('SO_GHE_TOI_DA', 8);
        $seatCodes = array_values(array_unique(array_filter(array_map('strtoupper', $params['seats'] ?? []))));

        if (count($seatCodes) === 0 || count($seatCodes) > $maxSeats) {
            throw new RuntimeException("Vui lòng chọn từ 1 đến tối đa {$maxSeats} ghế cho mỗi đơn.");
        }

        $don = DB::transaction(function () use ($params, $seatCodes) {
            $now = Carbon::now('Asia/Ho_Chi_Minh');
            $this->releaseExpiredHolds((string) $params['ma_suat']);

            $showtime = $this->showtimeRepo->findDetailed($params['ma_suat']);
            if ($showtime->isPast() || $showtime->isClosed()) {
                throw new RuntimeException($showtime->bookingBlockReason() ?? 'Suất chiếu đã ngừng nhận đặt vé.');
            }
            $customer = ! empty($params['ma_kh'])
                ? $this->customerRepo->findCustomerWithCard($params['ma_kh'])
                : (! empty($params['member_phone']) ? $this->customerRepo->findByPhoneOrEmail($params['member_phone']) : null);

            $holdOrder = null;
            if (! empty($params['payment_reference'])) {
                $existingPaid = $this->orderRepo->findOrderByPaymentReference((string) $params['payment_reference']);
                if ($existingPaid && $existingPaid->trang_thai === 'Đã thanh toán') {
                    return $existingPaid->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs']);
                }
            }

            if (! empty($params['hold_order_id'])) {
                $candidateHold = DonHang::lockForUpdate()->find((string) $params['hold_order_id']);
                if (! $candidateHold || in_array($candidateHold->trang_thai, [DonHang::STATUS_EXPIRED, DonHang::STATUS_CANCELLED, DonHang::STATUS_NEEDS_REFUND, DonHang::STATUS_REFUNDED], true)) {
                    throw new RuntimeException('Đã hết thời gian giữ ghế. Các ghế đã được mở bán lại, vui lòng chọn lại ghế.');
                }
                if ($candidateHold->trang_thai === 'Đã thanh toán') {
                    return $candidateHold->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs']);
                }
                if ($candidateHold->trang_thai === 'Chờ thanh toán' && $candidateHold->han_giu_cho && $candidateHold->han_giu_cho->lte($now)) {
                    throw new RuntimeException('Đã hết thời gian giữ ghế. Các ghế đã được mở bán lại, vui lòng chọn lại ghế.');
                }
                if (in_array($candidateHold->trang_thai, ['Chờ thanh toán', 'Chờ cổng thanh toán'], true)) {
                    $alreadyPaidTx = GiaoDichThanhToan::where('ma_don', $candidateHold->ma_don)
                        ->where('loai_giao_dich', 'Thanh toán')
                        ->where('trang_thai', 'Thành công')
                        ->exists();
                    if ($alreadyPaidTx) {
                        return $candidateHold->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs']);
                    }
                    $holdOrder = $candidateHold;
                }
            }

            $summary = $this->calculateSummary(
                $showtime,
                $seatCodes,
                $params['combo_quantities'] ?? [],
                $params['voucher_code'] ?? '',
                (bool) ($params['redeem_points'] ?? false),
                $customer
            );

            // Kiểm tra từng ghế thuộc đúng phòng của suất chiếu & còn Trống (hoặc chính đơn giữ này đang giữ - GH02)
            $seatIds = [];
            foreach ($seatCodes as $code) {
                $seatIds[$code] = $showtime->ma_phong.'-'.$code;
            }

            $tickets = Ve::with('ghe')
                ->where('ma_suat', $showtime->ma_suat)
                ->whereIn('ma_ghe', array_values($seatIds))
                ->lockForUpdate()
                ->get()
                ->keyBy('ma_ghe');

            $conflictCodes = [];
            foreach ($seatCodes as $code) {
                $maGhe = $seatIds[$code];
                /** @var Ve|null $ve */
                $ve = $tickets[$maGhe] ?? null;
                $heldByThisOrder = $ve && $holdOrder && $ve->trang_thai === 'Đang giữ' && $ve->ma_don === $holdOrder->ma_don;
                $isAvailable = $ve && $ve->ghe?->trang_thai !== 'Bảo trì' && ($ve->trang_thai === 'Trống' || $heldByThisOrder);

                if (! $isAvailable) {
                    $conflictCodes[] = $code;
                }
            }
            if (count($conflictCodes) > 0) {
                throw new SeatConflictException(
                    $conflictCodes,
                    'Ghế '.implode(', ', $conflictCodes).' vừa được người khác giữ hoặc đã bán. Vui lòng chọn ghế khác.'
                );
            }

            $ticketSuffix = (string) random_int(10000, 99999);
            $ticketCode = 'VE-'.$ticketSuffix;
            $fbCode = $summary['comboSubtotal'] > 0 ? '#FB'.substr($ticketSuffix, 0, 3) : null;

            if ($holdOrder) {
                $don = $holdOrder;
                Ve::where('ma_suat', $showtime->ma_suat)
                    ->where('ma_don', $don->ma_don)
                    ->where('trang_thai', 'Đang giữ')
                    ->whereNotIn('ma_ghe', array_values($seatIds))
                    ->update([
                        'ma_don' => null,
                        'trang_thai' => 'Trống',
                        'thoi_gian_giu_cho' => null,
                    ]);

                $don->update([
                    'ma_kh' => $customer?->ma_kh ?? $don->ma_kh,
                    'ma_voucher' => $summary['appliedVoucher']?->ma_voucher,
                    'thoi_gian_tao' => $now,
                    'han_giu_cho' => null,
                    'tong_tien_ve' => $summary['ticketSubtotal'],
                    'tong_tien_combo' => $summary['comboSubtotal'],
                    'tien_giam_gia' => $summary['discount'],
                    'tong_thanh_toan' => $summary['totalPayable'],
                    'phuong_thuc' => $params['payment_method'] ?? $don->phuong_thuc ?? 'MoMo / ZaloPay',
                    'ma_ve_hien_thi' => $ticketCode,
                    'ma_fb_hien_thi' => $fbCode,
                    'ghe_tom_tat' => implode(', ', $seatCodes),
                    'hang_ghe_label' => $summary['seatTierLabel'],
                    'combo_tom_tat' => $summary['comboSummary'],
                    'so_luong_combo' => $summary['comboCount'],
                    'ten_nguoi_giu' => $customer?->ho_ten ?? $don->ten_nguoi_giu ?? 'Khách vãng lai',
                    'email_nhan_ve' => $customer?->email ?? $don->email_nhan_ve,
                    'trang_thai_cong' => 'PAID',
                    'ly_do_cong' => null,
                    'trang_thai' => 'Đã thanh toán',
                ]);
                ChiTietCombo::where('ma_don', $don->ma_don)->delete();
                foreach ($summary['comboLines'] as $line) {
                    ChiTietCombo::create([
                        'ma_don' => $don->ma_don,
                        'ma_combo' => $line['ma_combo'],
                        'so_luong' => $line['so_luong'],
                        'don_gia' => $line['don_gia'],
                        'thanh_tien' => $line['thanh_tien'],
                    ]);
                }
            } else {
                $orderCode = 'DH'.$now->format('Ymd').'-'.str_pad((string) (DonHang::count() + 10), 2, '0', STR_PAD_LEFT).random_int(10, 99);
                $don = $this->orderRepo->createOrderRecord([
                    'ma_don' => $orderCode,
                    'ma_kh' => $customer?->ma_kh,
                    'ma_nv' => $params['ma_nv'] ?? null,
                    'ma_voucher' => $summary['appliedVoucher']?->ma_voucher,
                    'kenh_ban' => ($params['is_pos'] ?? false) ? 'Quầy' : 'Trực tuyến',
                    'thoi_gian_tao' => $now,
                    'tong_tien_ve' => $summary['ticketSubtotal'],
                    'tong_tien_combo' => $summary['comboSubtotal'],
                    'tien_giam_gia' => $summary['discount'],
                    'tong_thanh_toan' => $summary['totalPayable'],
                    'phuong_thuc' => $params['payment_method'] ?? 'MoMo / ZaloPay',
                    'ma_suat' => $showtime->ma_suat,
                    'ma_ve_hien_thi' => $ticketCode,
                    'ma_fb_hien_thi' => $fbCode,
                    'ghe_tom_tat' => implode(', ', $seatCodes),
                    'hang_ghe_label' => $summary['seatTierLabel'],
                    'combo_tom_tat' => $summary['comboSummary'],
                    'so_luong_combo' => $summary['comboCount'],
                    'ten_nguoi_giu' => $customer?->ho_ten ?? 'Khách vãng lai',
                    'email_nhan_ve' => $customer?->email,
                    'nam_sinh_nguoi_giu' => $customer?->ngay_sinh ? (int) $customer->ngay_sinh->format('Y') : 2000,
                    'trang_thai' => 'Đã thanh toán',
                ], $summary['comboLines']);
            }

            // Cập nhật trạng thái từng vé sang Đã bán & sinh mã QR riêng từng ghế (RB3, VE01, VE03)
            foreach ($seatCodes as $code) {
                $maGhe = $seatIds[$code];
                $ve = $tickets[$maGhe];
                $ve->update([
                    'ma_don' => $don->ma_don,
                    'trang_thai' => 'Đã bán',
                    'gia_ban' => $summary['seatPrices'][$code] ?? (int) $showtime->gia_co_ban,
                    'ma_qr' => $ticketCode.'-'.$code,
                    'thoi_gian_giu_cho' => null,
                ]);
            }

            // Trừ lượt voucher nguyên tử (RB6, HV01)
            if ($summary['appliedVoucher']) {
                /** @var Voucher $v */
                $v = $summary['appliedVoucher'];
                $affected = Voucher::where('ma_voucher', $v->ma_voucher)
                    ->where('so_luot_con_lai', '>', 0)
                    ->decrement('so_luot_con_lai');
                if ($affected === 0) {
                    throw new RuntimeException("Mã {$v->ma_voucher} đã hết lượt sử dụng.");
                }
            }

            // Xuất kho nguyên liệu theo combo đã bán (VH05)
            $this->inventoryService->deductForOrder($don, $summary['comboLines'], $params['ma_nv'] ?? null);

            // Ghi nhận duy nhất 1 giao dịch thành công (RB7) vào cả giao_dich_thanh_toan & giaodich
            $this->orderRepo->recordPaymentTransaction([
                'ma_giao_dich' => 'GD-'.$now->format('Ymd').'-'.random_int(1000, 9999),
                'ma_don' => $don->ma_don,
                'so_ghe' => implode(', ', $seatCodes),
                'pham_vi' => \App\Models\GiaoDich::SCOPE_ORDER,
                'loai_giao_dich' => 'Thanh toán',
                'phuong_thuc' => $don->phuong_thuc,
                'so_tien' => $don->tong_thanh_toan,
                'thoi_gian' => $now,
                'ma_tham_chieu' => $params['payment_reference'] ?? ('REF-'.$don->ma_don.'-'.random_int(100, 999)),
                'trang_thai' => 'Thành công',
            ]);

            // Tích điểm & xét nâng hạng hội viên (Bảng 2.19, RB8)
            if ($customer && $customer->theHoiVien) {
                $redeemCost = ThamSo::intValue('REDEEM_POINTS_COST', 500);
                $this->applyLoyaltyChange(
                    $customer->theHoiVien,
                    $don->tong_thanh_toan,
                    ! empty($params['redeem_points']) ? -$redeemCost : 0,
                    ($params['is_pos'] ?? false) ? 'Tích điểm mua vé tại quầy' : 'Tích điểm đặt vé'
                );
            }

            return $don->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs']);
        }, 3);

        if (
            $don->trang_thai === 'Đã thanh toán'
            && ($don->email_gui_trang_thai ?? 'Chưa gửi') === 'Chưa gửi'
            && ! ($params['is_pos'] ?? false)
            && empty($params['skip_email'])
        ) {
            $this->sendConfirmationEmail($don);
            $don = $don->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs']);
        }

        return $don;
    }

    /**
     * Gửi hoặc gửi lại email xác nhận đặt vé mà không tạo đơn hoặc vé mới (VE02).
     *
     * @return array{ok: bool, message: string, email: ?string}
     */
    public function sendConfirmationEmail(DonHang $don): array
    {
        $don->loadMissing(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'khachHang']);

        $customer = $don->khachHang;
        $recipient = trim((string) ($don->email_nhan_ve ?: $customer?->email));
        if ($recipient === '') {
            return ['ok' => false, 'message' => 'Đơn hàng chưa có email nhận vé.', 'email' => null];
        }
        if ($customer && $customer->trang_thai !== 'Đã kích hoạt') {
            $msg = 'Email tài khoản chưa được xác thực nên chưa thể gửi vé điện tử.';
            $don->update(['email_gui_trang_thai' => 'Gửi lỗi', 'email_gui_loi' => $msg]);

            return ['ok' => false, 'message' => $msg, 'email' => $recipient];
        }

        try {
            Mail::to($recipient)->send(new TicketConfirmationMail($don));
            $don->update([
                'email_gui_trang_thai' => 'Đã gửi',
                'email_gui_loi' => null,
                'email_gui_luc' => Carbon::now('Asia/Ho_Chi_Minh'),
            ]);

            return [
                'ok' => true,
                'message' => "Đã gửi email xác nhận vé tới {$recipient}.",
                'email' => $recipient,
            ];
        } catch (Throwable $e) {
            $err = mb_substr($e->getMessage() ?: 'Không thể gửi email qua máy chủ SMTP.', 0, 240);
            Log::error('Ticket confirmation email failed', [
                'ma_don' => $don->ma_don,
                'recipient' => $recipient,
                'error' => $e->getMessage(),
            ]);
            $don->update([
                'email_gui_trang_thai' => 'Gửi lỗi',
                'email_gui_loi' => $err,
            ]);

            return [
                'ok' => false,
                'message' => 'Gửi email xác nhận thất bại. Bạn có thể bấm Gửi lại email trên trang Vé của tôi.',
                'email' => $recipient,
            ];
        }
    }

    /**
     * Bán combo bắp nước riêng tại quầy (0 vé, ≥ 1 combo theo RB5).
     *
     * @param  array<string, int>  $comboQuantities
     */
    public function createConcessionOrder(array $comboQuantities, string $paymentMethod, string $maNv = 'NV01', ?string $paymentReference = null): DonHang
    {
        $combos = $this->pricingRepo->allCombos()->keyBy('ma_combo');
        $lines = [];
        $total = 0;
        $count = 0;
        $names = [];

        foreach ($comboQuantities as $id => $qty) {
            $qty = max(0, (int) $qty);
            if ($qty === 0 || ! isset($combos[$id])) {
                continue;
            }
            $c = $combos[$id];
            $sub = (int) $c->don_gia * $qty;
            $total += $sub;
            $count += $qty;
            $names[] = $qty.' × '.$c->ten_combo;
            $lines[] = [
                'ma_combo' => $c->ma_combo,
                'so_luong' => $qty,
                'don_gia' => (int) $c->don_gia,
                'thanh_tien' => $sub,
            ];
        }

        if ($count === 0) {
            throw new RuntimeException('Vui lòng chọn ít nhất 1 combo trước khi lập hóa đơn.');
        }

        return DB::transaction(function () use ($lines, $total, $count, $names, $paymentMethod, $maNv, $paymentReference) {
            $orderCode = 'HD-FB-'.random_int(2100, 9999);
            $don = $this->orderRepo->createOrderRecord([
                'ma_don' => $orderCode,
                'ma_nv' => $maNv,
                'kenh_ban' => 'Quầy',
                'thoi_gian_tao' => now(),
                'tong_tien_ve' => 0,
                'tong_tien_combo' => $total,
                'tien_giam_gia' => 0,
                'tong_thanh_toan' => $total,
                'phuong_thuc' => $paymentMethod,
                'ma_fb_hien_thi' => '#FB'.random_int(100, 999),
                'combo_tom_tat' => implode(', ', $names),
                'so_luong_combo' => $count,
                'ten_nguoi_giu' => 'Khách mua F&B tại quầy',
                'trang_thai' => 'Đã thanh toán',
            ], $lines);

            $this->orderRepo->recordPaymentTransaction([
                'ma_giao_dich' => 'GD-FB-'.random_int(10000, 99999),
                'ma_don' => $don->ma_don,
                'loai_giao_dich' => 'Thanh toán',
                'phuong_thuc' => $paymentMethod,
                'so_tien' => $total,
                'thoi_gian' => now(),
                'ma_tham_chieu' => $paymentReference ?? ('FB-'.$orderCode),
                'trang_thai' => 'Thành công',
            ]);

            $this->inventoryService->deductForOrder($don, $lines, $maNv);

            return $don;
        });
    }

    public function applyLoyaltyChange(TheHoiVien $card, int $spendDelta, int $redeemDelta, string $title): void
    {
        $vndPerPoint = max(1000, ThamSo::intValue('LOYALTY_VND_PER_POINT', 10000));
        $earned = $spendDelta >= 0 ? (int) round($spendDelta / $vndPerPoint) : -(int) round(abs($spendDelta) / $vndPerPoint);
        $newPoints = max(0, $card->diem_tich_luy + $earned + $redeemDelta);
        $newSpend = max(0, (int) $card->tong_chi_tieu_nam + $spendDelta);

        $goldMin = ThamSo::intValue('NGUONG_GOLD', 4000000);
        $vipMin = ThamSo::intValue('NGUONG_VIP', 10000000);
        $tier = $card->hang_the;
        if ($tier !== 'U22') {
            if ($newSpend >= $vipMin) {
                $tier = 'VIP';
            } elseif ($newSpend >= $goldMin) {
                $tier = 'Gold Member';
            } else {
                $tier = 'Member';
            }
        }

        $card->update([
            'diem_tich_luy' => $newPoints,
            'tong_chi_tieu_nam' => $newSpend,
            'hang_the' => $tier,
        ]);

        if ($redeemDelta !== 0) {
            $this->customerRepo->addPointActivity($card->ma_the, 'Đổi điểm giảm giá đơn', $redeemDelta);
        }
        if ($earned !== 0) {
            $this->customerRepo->addPointActivity($card->ma_the, $title, $earned);
        }
        if ($redeemDelta !== 0) {
            $this->customerRepo->addPointActivity($card->ma_the, 'Đổi điểm thanh toán vé', $redeemDelta);
        }
    }
}
