<?php

namespace App\Services;

use App\Models\BienBanBanGiaoCa;
use App\Models\DonHang;
use App\Models\GiaoDich;
use App\Models\GiaoDichThanhToan;
use App\Models\ThamSo;
use App\Models\Ve;
use App\Repositories\BangGiaKhuyenMaiRepository;
use App\Repositories\DonHangVeRepository;
use App\Support\CgvFormat;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tầng nghiệp vụ (BLL / BUS): HoanVeBUS (hoàn từng vé, toàn đơn, thanh toán trễ, payOS Payout), SoatVeBUS, DoiSoatBUS.
 */
class OperationsService
{
    public function __construct(
        private DonHangVeRepository $orderRepo,
        private BangGiaKhuyenMaiRepository $pricingRepo,
        private BookingService $bookingService,
        private PayosService $payosService,
    ) {}

    /**
     * Phân rã số tiền hoàn thực tế cho từng vé trong đơn (tính theo tỷ lệ sau giảm giá & chống hoàn vượt quá thực thu).
     *
     * @return array<string, mixed>
     */
    public function computeTicketRefundBreakdown(DonHang $don): array
    {
        $don->loadMissing(['ves.ghe', 'giaoDichChiTiets', 'chiTietCombos.combo']);

        $totalPaid = ((int) $don->tong_thanh_toan > 0 || (int) $don->tien_giam_gia > 0)
            ? (int) $don->tong_thanh_toan
            : (int) $don->tong_tien_ve;
        $alreadyRefunded = (int) $don->so_tien_da_hoan;
        $remainingPaid = max(0, $totalPaid - $alreadyRefunded);

        $grossTicket = max(0, (int) $don->tong_tien_ve);
        $grossCombo = max(0, (int) $don->tong_tien_combo);
        $discount = max(0, (int) $don->tien_giam_gia);
        $grossOrder = max(1, $grossTicket + $grossCombo);

        if ($grossCombo === 0) {
            $ticketNetPool = $totalPaid;
            $comboNetPool = 0;
        } else {
            $ticketDiscount = (int) round($discount * ($grossTicket / $grossOrder));
            $ticketNetPool = max(0, $grossTicket - $ticketDiscount);
            $comboNetPool = max(0, $totalPaid - $ticketNetPool);
        }

        $comboAlreadyRefunded = $don->giaoDichChiTiets
            ->where('pham_vi', GiaoDich::SCOPE_COMBO)
            ->where('trang_thai', 'Thành công')
            ->isNotEmpty()
            || $don->isFullyRefunded();

        $comboRefundable = ($grossCombo > 0 && ! $comboAlreadyRefunded)
            ? min($comboNetPool, $remainingPaid)
            : 0;

        $sortedVes = $don->ves->sortBy(function (Ve $v): string {
            $row = $v->ghe?->hang_ghe ?? 'Z';
            $num = str_pad((string) ($v->ghe?->so_thu_tu ?? 0), 2, '0', STR_PAD_LEFT);

            return $row.$num;
        })->values();

        $items = [];
        $refundableIndices = [];
        $usedSeats = [];

        foreach ($sortedVes as $idx => $ve) {
            $seatCode = $ve->ghe ? ($ve->ghe->hang_ghe.$ve->ghe->so_thu_tu) : $ve->ma_ghe;
            $grossPrice = (int) $ve->gia_ban;
            $netAmount = $grossTicket > 0
                ? (int) round($ticketNetPool * ($grossPrice / $grossTicket))
                : 0;
            $canRefund = $ve->trang_thai === 'Đã bán';
            $isUsed = $ve->trang_thai === 'Đã sử dụng';

            if ($canRefund) {
                $refundableIndices[] = $idx;
            }
            if ($isUsed) {
                $usedSeats[] = $seatCode;
            }

            $items[] = [
                'ma_ve' => $ve->ma_ve,
                'ma_ghe' => $ve->ma_ghe,
                'seat_code' => $seatCode,
                'ma_qr' => $ve->ma_qr,
                'trang_thai' => $ve->trang_thai,
                'gia_ban' => $grossPrice,
                'net_amount' => min($netAmount, $remainingPaid),
                'can_refund' => $canRefund,
                'is_used' => $isUsed,
            ];
        }

        // Khử sai số làm tròn khi hoàn toàn bộ các vé còn lại (không có vé đã soát và không còn combo)
        if (count($refundableIndices) > 0 && count($usedSeats) === 0 && $comboRefundable === 0) {
            $sumExceptLast = 0;
            $lastIdx = end($refundableIndices);
            foreach ($refundableIndices as $rIdx) {
                if ($rIdx !== $lastIdx) {
                    $sumExceptLast += $items[$rIdx]['net_amount'];
                }
            }
            $items[$lastIdx]['net_amount'] = max(0, $remainingPaid - $sumExceptLast);
        }

        $refundableSum = 0;
        foreach ($refundableIndices as $rIdx) {
            $refundableSum += $items[$rIdx]['net_amount'];
        }
        $refundableSum = min($refundableSum, $remainingPaid);

        $fullOrderRefundAmount = count($usedSeats) === 0
            ? $remainingPaid
            : $refundableSum;

        $ledgerAll = $don->giaoDichChiTiets->sortByDesc('thoi_gian')->values();
        $refundedLedger = $ledgerAll
            ->filter(fn (GiaoDich $gd) => in_array($gd->loai_giao_dich, [GiaoDich::TYPE_REFUND, GiaoDich::TYPE_PARTIAL_REFUND], true))
            ->values();

        return [
            'totalPaid' => $totalPaid,
            'alreadyRefunded' => $alreadyRefunded,
            'remainingPaid' => $remainingPaid,
            'comboRefundable' => $comboRefundable,
            'items' => $items,
            'refundableCount' => count($refundableIndices),
            'usedCount' => count($usedSeats),
            'usedSeats' => $usedSeats,
            'totalActiveCount' => count($items),
            'refundableTicketsSum' => $refundableSum,
            'fullOrderRefundAmount' => $fullOrderRefundAmount,
            'ledgerAll' => $ledgerAll,
            'refundedLedger' => $refundedLedger,
        ];
    }

    /**
     * Đánh giá chi tiết điều kiện hoàn vé theo quyền, giờ chiếu, trạng thái soát, hoàn từng vé / toàn đơn / thanh toán trễ & ngưỡng duyệt (VE04).
     *
     * @param  string[]  $staffPermissions
     * @param  string[]|null  $selectedVeIds
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function evaluateRefundEligibility(
        ?DonHang $don,
        array $staffPermissions = ['BAN_VE_HOAN_VE'],
        ?array $selectedVeIds = null,
        array $options = []
    ): array {
        $minHours = ThamSo::intValue('GIO_HOAN_TOI_THIEU', 2);
        $approvalThreshold = ThamSo::intValue('NGUONG_DUYET_HOAN', 500000);
        $hasManagerPerm = in_array('QUAN_LY_RAP', $staffPermissions, true);
        $forDisplay = ! empty($options['for_display']);

        $base = [
            'eligible' => false,
            'reason' => null,
            'mode' => 'none',
            'minHours' => $minHours,
            'approvalThreshold' => $approvalThreshold,
            'requiresManagerApproval' => false,
            'hasManagerPermission' => $hasManagerPerm,
            'refundAmount' => 0,
            'fullOrderRefundAmount' => 0,
            'includeCombo' => false,
            'targetTickets' => collect(),
            'breakdown' => null,
        ];

        if (! $don) {
            $base['reason'] = 'Không tìm thấy mã đơn hoặc mã vé phù hợp.';

            return $base;
        }

        $breakdown = $this->computeTicketRefundBreakdown($don);
        $base['breakdown'] = $breakdown;
        $base['fullOrderRefundAmount'] = $breakdown['fullOrderRefundAmount'];

        if (! in_array('BAN_VE_HOAN_VE', $staffPermissions, true)) {
            $base['reason'] = 'Nhân viên không có quyền hoàn vé (BAN_VE_HOAN_VE).';

            return $base;
        }

        if ($don->isFullyRefunded()) {
            $base['reason'] = 'Đơn/vé này đã được hoàn tiền toàn bộ trước đó.';

            return $base;
        }

        // CASE A: Đơn nhận tiền TRỄ sau khi hết giờ giữ ghế hoặc mất ghế (Cần hoàn tiền)
        if ($don->needsRefund()) {
            $amountDue = (int) ($don->so_tien_can_hoan ?: max(0, (int) $don->tong_thanh_toan - (int) $don->so_tien_da_hoan));
            if ($amountDue <= 0) {
                $base['reason'] = 'Không còn số dư cần hoàn cho đơn thanh toán trễ này.';

                return $base;
            }

            $requiresMgr = $amountDue > $approvalThreshold;
            $base['mode'] = 'late_payment';
            $base['refundAmount'] = $amountDue;
            $base['fullOrderRefundAmount'] = $amountDue;
            $base['requiresManagerApproval'] = $requiresMgr;

            if ($requiresMgr && ! $hasManagerPerm && ! $forDisplay) {
                $base['reason'] = 'Số tiền hoàn '.CgvFormat::vnd($amountDue).' vượt ngưỡng '.CgvFormat::vnd($approvalThreshold).' — yêu cầu Quản lý rạp (QUAN_LY_RAP) phê duyệt.';

                return $base;
            }

            $base['eligible'] = true;

            return $base;
        }

        // CASE B: Đơn bình thường (Đã thanh toán / Hoàn tiền một phần)
        if (! in_array($don->trang_thai, [DonHang::STATUS_PAID, DonHang::STATUS_PARTIAL_REFUND], true)) {
            $base['reason'] = "Chỉ hoàn vé cho đơn đã thanh toán, hoàn một phần hoặc cần hoàn tiền (trạng thái hiện tại: {$don->trang_thai}).";

            return $base;
        }

        if ((int) $don->tong_tien_ve <= 0 || ! $don->suatChieu) {
            $base['reason'] = 'Đơn F&B không có vé xem phim để hoàn trả.';

            return $base;
        }

        if ($don->suatChieu?->bat_dau) {
            $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
            $minsBefore = $nowVn->diffInMinutes($don->suatChieu->bat_dau, false);
            if ($minsBefore <= 0) {
                $base['reason'] = 'Suất chiếu đã bắt đầu hoặc đã kết thúc, không thể hoàn vé.';

                return $base;
            }
            if ($minsBefore < $minHours * 60) {
                $base['reason'] = "Chỉ hỗ trợ hoàn vé trước giờ chiếu tối thiểu {$minHours} giờ (suất {$don->suatChieu->bat_dau->format('H:i d/m/Y')}).";

                return $base;
            }
        }

        $scope = (string) ($options['refund_scope'] ?? '');
        $cleanSelectedIds = $selectedVeIds !== null
            ? array_values(array_unique(array_filter(array_map('trim', $selectedVeIds))))
            : [];

        $vesById = $don->ves->keyBy('ma_ve');
        $itemsById = collect($breakdown['items'])->keyBy('ma_ve');

        // Subcase B1: Hoàn từng vé (có chọn cụ thể danh sách ma_ve)
        if (count($cleanSelectedIds) > 0 || $scope === 'partial') {
            if (count($cleanSelectedIds) === 0) {
                $base['reason'] = 'Vui lòng chọn ít nhất 1 vé (ghế) cần hoàn.';

                return $base;
            }

            $targetTickets = collect();
            $selectedSum = 0;

            foreach ($cleanSelectedIds as $veId) {
                /** @var Ve|null $ve */
                $ve = $vesById->get($veId);
                if (! $ve) {
                    $alreadyRef = GiaoDich::where('ma_don', $don->ma_don)
                        ->where('ma_ve', $veId)
                        ->whereIn('loai_giao_dich', [GiaoDich::TYPE_REFUND, GiaoDich::TYPE_PARTIAL_REFUND])
                        ->where('trang_thai', 'Thành công')
                        ->first();
                    $base['reason'] = $alreadyRef
                        ? "Vé {$veId} (ghế {$alreadyRef->so_ghe}) đã được hoàn trước đó."
                        : "Vé {$veId} không thuộc đơn {$don->ma_don} hoặc không hợp lệ.";

                    return $base;
                }
                $seatCode = $ve->ghe ? ($ve->ghe->hang_ghe.$ve->ghe->so_thu_tu) : $ve->ma_ghe;
                if ($ve->trang_thai === 'Đã sử dụng') {
                    $base['reason'] = "Ghế {$seatCode} ({$veId}) đã qua cổng soát QR, không đủ điều kiện hoàn.";

                    return $base;
                }
                if ($ve->trang_thai !== 'Đã bán') {
                    $base['reason'] = "Ghế {$seatCode} đang ở trạng thái {$ve->trang_thai}, không thể hoàn.";

                    return $base;
                }

                $targetTickets->push($ve);
                $selectedSum += (int) ($itemsById->get($veId)['net_amount'] ?? 0);
            }

            $allRemainingSelected = $targetTickets->count() === $breakdown['refundableCount'] && $breakdown['usedCount'] === 0;
            $includeCombo = ! empty($options['include_combo']) && $breakdown['comboRefundable'] > 0;

            if ($allRemainingSelected && ($breakdown['comboRefundable'] === 0 || $includeCombo)) {
                $refundAmount = $breakdown['remainingPaid'];
                $mode = 'full_order';
            } else {
                $refundAmount = min($breakdown['remainingPaid'], $selectedSum + ($includeCombo ? $breakdown['comboRefundable'] : 0));
                $mode = 'partial_tickets';
            }

            $requiresMgr = $refundAmount > $approvalThreshold;
            $base['mode'] = $mode;
            $base['refundAmount'] = $refundAmount;
            $base['includeCombo'] = $includeCombo;
            $base['targetTickets'] = $targetTickets;
            $base['requiresManagerApproval'] = $requiresMgr;

            if ($requiresMgr && ! $hasManagerPerm && ! $forDisplay) {
                $base['reason'] = 'Số tiền hoàn '.CgvFormat::vnd($refundAmount).' vượt ngưỡng '.CgvFormat::vnd($approvalThreshold).' — yêu cầu Quản lý rạp (QUAN_LY_RAP) phê duyệt.';

                return $base;
            }

            $base['eligible'] = true;

            return $base;
        }

        // Subcase B2: Hoàn toàn bộ đơn (mặc định khi không truyền ve_ids)
        if ($breakdown['refundableCount'] === 0) {
            if ($breakdown['usedCount'] > 0) {
                $base['reason'] = 'Vé hoặc ghế trong đơn đã qua cổng soát QR, không đủ điều kiện hoàn.';

                return $base;
            }
            if ($breakdown['comboRefundable'] > 0 && $breakdown['remainingPaid'] > 0) {
                $refundAmount = $breakdown['remainingPaid'];
                $requiresMgr = $refundAmount > $approvalThreshold;
                $base['mode'] = 'full_order';
                $base['refundAmount'] = $refundAmount;
                $base['includeCombo'] = true;
                $base['requiresManagerApproval'] = $requiresMgr;
                if ($requiresMgr && ! $hasManagerPerm && ! $forDisplay) {
                    $base['reason'] = 'Số tiền hoàn '.CgvFormat::vnd($refundAmount).' vượt ngưỡng '.CgvFormat::vnd($approvalThreshold).' — yêu cầu Quản lý rạp (QUAN_LY_RAP) phê duyệt.';

                    return $base;
                }
                $base['eligible'] = true;

                return $base;
            }

            $base['reason'] = 'Đơn hàng không còn vé hợp lệ để hoàn trả.';

            return $base;
        }

        // Nếu có ít nhất 1 ghế đã soát QR nhưng vẫn còn ghế chưa soát:
        // - Khi hiển thị UI ($forDisplay): cho phép mở giao diện hoàn từng vé cho các ghế chưa soát.
        // - Khi submit hoàn toàn bộ đơn: chặn hoàn toàn đơn và hướng dẫn chọn hoàn từng vé!
        if ($breakdown['usedCount'] > 0) {
            $usedList = implode(', ', $breakdown['usedSeats']);
            if (! $forDisplay) {
                $base['reason'] = "Đơn có ghế đã qua cổng soát QR ({$usedList}). Không thể hoàn toàn bộ đơn — vui lòng chọn hoàn từng vé cho các ghế chưa sử dụng.";

                return $base;
            }

            $targetTickets = $don->ves->where('trang_thai', 'Đã bán')->values();
            $refundAmount = $breakdown['refundableTicketsSum'];
            $base['eligible'] = true;
            $base['mode'] = 'partial_tickets';
            $base['refundAmount'] = $refundAmount;
            $base['includeCombo'] = false;
            $base['targetTickets'] = $targetTickets;
            $base['requiresManagerApproval'] = $refundAmount > $approvalThreshold;
            $base['reason'] = "Ghế {$usedList} đã soát QR nên không thể hoàn toàn đơn; bạn chỉ có thể chọn hoàn từng vé cho các ghế chưa sử dụng.";

            return $base;
        }

        $targetTickets = $don->ves->where('trang_thai', 'Đã bán')->values();
        $refundAmount = $breakdown['remainingPaid'];
        $requiresMgr = $refundAmount > $approvalThreshold;

        $base['mode'] = 'full_order';
        $base['refundAmount'] = $refundAmount;
        $base['includeCombo'] = $breakdown['comboRefundable'] > 0;
        $base['targetTickets'] = $targetTickets;
        $base['requiresManagerApproval'] = $requiresMgr;

        if ($requiresMgr && ! $hasManagerPerm && ! $forDisplay) {
            $base['reason'] = 'Số tiền hoàn '.CgvFormat::vnd($refundAmount).' vượt ngưỡng '.CgvFormat::vnd($approvalThreshold).' — yêu cầu Quản lý rạp (QUAN_LY_RAP) phê duyệt.';

            return $base;
        }

        $base['eligible'] = true;

        return $base;
    }

    /**
     * Hoàn vé có kiểm soát: hỗ trợ Hoàn từng vé, Hoàn toàn bộ đơn, Hoàn đơn thanh toán trễ quá giờ giữ chỗ,
     * tích hợp Kênh chi payOS Payout (nếu chọn) và ghi sổ cái chi tiết vào bảng giaodich + giao_dich_thanh_toan.
     *
     * @param  string[]  $staffPermissions
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, message: string, order: ?DonHang, payout?: ?array}
     */
    public function refundTicket(
        string $code,
        string $reason,
        string $refundMethod,
        array $staffPermissions = ['BAN_VE_HOAN_VE'],
        array $options = []
    ): array {
        if (! in_array('BAN_VE_HOAN_VE', $staffPermissions, true)) {
            return ['ok' => false, 'message' => 'Bạn không có quyền thực hiện hoàn vé (BAN_VE_HOAN_VE).', 'order' => null];
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập lý do hoàn vé trước khi xác nhận.', 'order' => null];
        }

        $found = $this->orderRepo->findOrderByTicketOrOrderCode($code);
        if (! $found) {
            return ['ok' => false, 'message' => 'Không tìm thấy mã đơn hoặc mã vé phù hợp.', 'order' => null];
        }

        $selectedVeIds = isset($options['ve_ids']) && is_array($options['ve_ids'])
            ? array_values(array_unique(array_filter(array_map('trim', $options['ve_ids']))))
            : null;
        if ($selectedVeIds !== null && count($selectedVeIds) === 0 && ($options['refund_scope'] ?? '') !== 'partial') {
            $selectedVeIds = null;
        }

        $staffId = (string) ($options['staff_id'] ?? session('auth_staff_id', 'NV01'));
        $hasManagerPerm = in_array('QUAN_LY_RAP', $staffPermissions, true);
        $usePayosPayout = ! empty($options['use_payos_payout'])
            || str_contains(mb_strtolower($refundMethod), 'payos');

        // Bước 1: Kiểm tra trước điều kiện & chuẩn bị thông tin chuyển khoản nếu dùng payOS Payout (trước khi mở DB transaction lâu)
        $preEval = $this->evaluateRefundEligibility($found, $staffPermissions, $selectedVeIds, $options);
        if (! $preEval['eligible']) {
            return ['ok' => false, 'message' => (string) $preEval['reason'], 'order' => $found];
        }

        $rawBankBin = (string) ($options['bank_bin'] ?? $found->tai_khoan_hoan_bin ?? $found->khachHang?->tai_khoan_hoan_bin ?? '');
        $bankBin = PayosService::normalizeToNapasBin($rawBankBin) ?: preg_replace('/\D/', '', $rawBankBin);
        $bankAccount = preg_replace('/\s+/', '', trim((string) ($options['bank_account'] ?? $found->tai_khoan_hoan_so ?? $found->khachHang?->tai_khoan_hoan_so ?? '')));
        $bankAccountName = trim((string) ($options['bank_account_name'] ?? $found->tai_khoan_hoan_ten ?? $found->khachHang?->tai_khoan_hoan_ten ?? '')) ?: null;
        $bankName = $bankBin !== '' ? PayosService::bankNameFromBin((string) $bankBin) : null;

        $payoutResult = null;
        $payoutId = null;
        $payoutRaw = null;
        $batchRef = 'REFUND-'.$found->ma_don.'-'.random_int(100, 999);

        if ($usePayosPayout && (int) $preEval['refundAmount'] > 0) {
            if (strlen((string) $bankBin) !== 6 || $bankAccount === '') {
                return [
                    'ok' => false,
                    'message' => 'Hoàn qua payOS Payout yêu cầu chọn ngân hàng (mã BIN 6 số) và nhập số tài khoản người nhận.',
                    'order' => $found,
                ];
            }

            $payoutResult = $this->payosService->createPayout([
                'reference_id' => $batchRef,
                'idempotency_key' => $batchRef.'-'.($selectedVeIds ? implode('_', $selectedVeIds) : 'ALL'),
                'amount' => (int) $preEval['refundAmount'],
                'description' => 'Hoan ve '.$found->ma_don,
                'to_bin' => (string) $bankBin,
                'to_account_number' => $bankAccount,
            ]);

            if (empty($payoutResult['ok'])) {
                $nowFail = Carbon::now('Asia/Ho_Chi_Minh');
                $this->orderRepo->recordLedgerEntry([
                    'ma_giao_dich' => 'RFF-'.$nowFail->format('Ymd').'-'.random_int(1000, 9999),
                    'ma_don' => $found->ma_don,
                    'so_ghe' => $found->ghe_tom_tat,
                    'pham_vi' => $preEval['mode'] === 'late_payment'
                        ? GiaoDich::SCOPE_LATE_PAYMENT
                        : ($preEval['mode'] === 'partial_tickets' ? GiaoDich::SCOPE_TICKET : GiaoDich::SCOPE_ORDER),
                    'loai_giao_dich' => $preEval['mode'] === 'partial_tickets' ? GiaoDich::TYPE_PARTIAL_REFUND : GiaoDich::TYPE_REFUND,
                    'phuong_thuc' => $refundMethod,
                    'so_tien' => (int) $preEval['refundAmount'],
                    'ma_tham_chieu' => $batchRef,
                    'so_tai_khoan_nhan' => $bankAccount,
                    'ma_ngan_hang_nhan' => (string) $bankBin,
                    'ten_ngan_hang_nhan' => $bankName,
                    'ten_chu_tai_khoan' => $bankAccountName,
                    'ma_nv_thuc_hien' => $staffId,
                    'ly_do' => $cleanReason,
                    'phan_hoi_cong' => (string) ($payoutResult['message'] ?? 'Lỗi payOS Payout'),
                    'trang_thai' => 'Cần hoàn thủ công',
                    'thoi_gian' => $nowFail,
                ]);

                return [
                    'ok' => false,
                    'message' => ($payoutResult['message'] ?? 'Hoàn tiền qua payOS Payout thất bại.').' Hệ thống đã ghi log — bạn có thể thử lại hoặc chọn hoàn tiền mặt / chuyển khoản thủ công.',
                    'order' => $found->fresh(['giaoDichChiTiets']),
                    'payout' => $payoutResult,
                ];
            }

            $payoutId = (string) ($payoutResult['payout_id'] ?? $batchRef);
            $payoutRaw = $payoutResult['raw'] ?? null;
        }

        // Bước 2: Khóa nguyên tử đơn hàng + các vé liên quan để chống hoàn trùng đồng thời
        return DB::transaction(function () use (
            $found,
            $cleanReason,
            $refundMethod,
            $staffPermissions,
            $selectedVeIds,
            $options,
            $staffId,
            $hasManagerPerm,
            $bankBin,
            $bankAccount,
            $bankAccountName,
            $bankName,
            $batchRef,
            $payoutId,
            $payoutRaw,
            $payoutResult
        ) {
            /** @var DonHang|null $don */
            $don = DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'khachHang.theHoiVien', 'ves.ghe', 'giaoDichChiTiets'])
                ->lockForUpdate()
                ->find($found->ma_don);

            if (! $don) {
                return ['ok' => false, 'message' => 'Không tìm thấy đơn hàng.', 'order' => null];
            }

            // Khóa toàn bộ vé thuộc đơn trong giao dịch
            Ve::where('ma_don', $don->ma_don)->lockForUpdate()->get();
            $don->load(['ves.ghe', 'giaoDichChiTiets']);

            $check = $this->evaluateRefundEligibility($don, $staffPermissions, $selectedVeIds, $options);
            if (! $check['eligible']) {
                return ['ok' => false, 'message' => (string) $check['reason'], 'order' => $don];
            }

            $mode = (string) $check['mode'];
            $refundAmount = (int) $check['refundAmount'];
            /** @var Collection<int, Ve> $targetTickets */
            $targetTickets = $check['targetTickets'];
            $breakdown = $check['breakdown'];
            $includeCombo = (bool) $check['includeCombo'];
            $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
            $managerApprover = ($check['requiresManagerApproval'] || $hasManagerPerm) ? $staffId : null;

            $originalPaymentTx = GiaoDich::where('ma_don', $don->ma_don)
                ->whereIn('loai_giao_dich', [GiaoDich::TYPE_PAYMENT, GiaoDich::TYPE_LATE_PAYMENT])
                ->where('trang_thai', 'Thành công')
                ->latest('thoi_gian')
                ->first();
            $originalTxId = $originalPaymentTx?->ma_giao_dich;

            $alreadyRefunded = (int) $don->so_tien_da_hoan;
            $newTotalRefunded = $alreadyRefunded + $refundAmount;
            $totalPaid = $mode === 'late_payment'
                ? max((int) $don->so_tien_can_hoan, (int) $don->tong_thanh_toan)
                : (int) ($breakdown['totalPaid'] ?? $don->tong_thanh_toan);

            // Bảo vệ chống hoàn vượt tổng tiền đã thu
            if ($mode !== 'late_payment' && $newTotalRefunded > $totalPaid) {
                return [
                    'ok' => false,
                    'message' => 'Số tiền yêu cầu hoàn vượt quá số dư còn lại có thể hoàn của đơn hàng.',
                    'order' => $don,
                ];
            }

            $itemsById = collect($breakdown['items'] ?? [])->keyBy('ma_ve');
            $refundedSeatCodes = [];
            $targetIds = [];

            foreach ($targetTickets as $ve) {
                $targetIds[] = $ve->ma_ve;
                $seatCode = $ve->ghe ? ($ve->ghe->hang_ghe.$ve->ghe->so_thu_tu) : $ve->ma_ghe;
                $refundedSeatCodes[] = $seatCode;
            }

            $remainingActiveSeatsAfter = max(0, (int) ($breakdown['totalActiveCount'] ?? 0) - count($targetIds));
            $isFullCompletion = $mode === 'late_payment'
                || ($remainingActiveSeatsAfter === 0 && $newTotalRefunded >= $totalPaid);

            $txType = $isFullCompletion ? GiaoDich::TYPE_REFUND : GiaoDich::TYPE_PARTIAL_REFUND;
            $scopeCode = match ($mode) {
                'late_payment' => GiaoDich::SCOPE_LATE_PAYMENT,
                'partial_tickets' => GiaoDich::SCOPE_TICKET,
                default => GiaoDich::SCOPE_ORDER,
            };

            // 1. Ghi sổ cái chi tiết vào bảng giaodich (từng vé hoặc toàn đơn / thanh toán trễ)
            if ($mode === 'late_payment') {
                $this->orderRepo->recordLedgerEntry([
                    'ma_giao_dich' => 'RF-'.$nowVn->format('Ymd').'-'.random_int(1000, 9999),
                    'ma_don' => $don->ma_don,
                    'so_ghe' => $don->ghe_tom_tat,
                    'pham_vi' => GiaoDich::SCOPE_LATE_PAYMENT,
                    'loai_giao_dich' => GiaoDich::TYPE_REFUND,
                    'phuong_thuc' => $refundMethod,
                    'so_tien' => $refundAmount,
                    'ma_tham_chieu' => $batchRef,
                    'ma_giao_dich_goc' => $originalTxId,
                    'payos_order_code' => $originalPaymentTx?->payos_order_code,
                    'payos_payout_id' => $payoutId,
                    'so_tai_khoan_nhan' => $bankAccount !== '' ? $bankAccount : null,
                    'ma_ngan_hang_nhan' => $bankBin !== '' ? (string) $bankBin : null,
                    'ten_ngan_hang_nhan' => $bankName,
                    'ten_chu_tai_khoan' => $bankAccountName,
                    'ma_nv_thuc_hien' => $staffId,
                    'ma_ql_duyet' => $managerApprover,
                    'ly_do' => $cleanReason,
                    'phan_hoi_cong' => $payoutRaw,
                    'trang_thai' => 'Thành công',
                    'thoi_gian' => $nowVn,
                ]);
            } else {
                $allocatedTicketsSum = 0;
                $comboPart = $includeCombo ? (int) ($breakdown['comboRefundable'] ?? 0) : 0;
                $targetTicketsBudget = max(0, $refundAmount - $comboPart);
                $ticketCount = $targetTickets->count();

                foreach ($targetTickets->values() as $idx => $ve) {
                    $seatCode = $ve->ghe ? ($ve->ghe->hang_ghe.$ve->ghe->so_thu_tu) : $ve->ma_ghe;
                    $metaItem = $itemsById->get($ve->ma_ve);
                    $perTicketAmt = (int) ($metaItem['net_amount'] ?? $ve->gia_ban);
                    if ($idx === $ticketCount - 1) {
                        $perTicketAmt = max(0, $targetTicketsBudget - $allocatedTicketsSum);
                    }
                    $allocatedTicketsSum += $perTicketAmt;

                    $this->orderRepo->recordLedgerEntry([
                        'ma_giao_dich' => 'RFV-'.$nowVn->format('ymdHis').'-'.($idx + 1).random_int(10, 99),
                        'ma_don' => $don->ma_don,
                        'ma_ve' => $ve->ma_ve,
                        'ma_ghe' => $ve->ma_ghe,
                        'so_ghe' => $seatCode,
                        'ma_qr_ve' => $ve->ma_qr,
                        'pham_vi' => $mode === 'partial_tickets' ? GiaoDich::SCOPE_TICKET : GiaoDich::SCOPE_ORDER,
                        'loai_giao_dich' => $txType,
                        'phuong_thuc' => $refundMethod,
                        'so_tien' => $perTicketAmt,
                        'gia_ve_goc' => (int) $ve->gia_ban,
                        'ma_tham_chieu' => $batchRef,
                        'ma_giao_dich_goc' => $originalTxId,
                        'payos_order_code' => $originalPaymentTx?->payos_order_code,
                        'payos_payout_id' => $payoutId,
                        'so_tai_khoan_nhan' => $bankAccount !== '' ? $bankAccount : null,
                        'ma_ngan_hang_nhan' => $bankBin !== '' ? (string) $bankBin : null,
                        'ten_ngan_hang_nhan' => $bankName,
                        'ten_chu_tai_khoan' => $bankAccountName,
                        'ma_nv_thuc_hien' => $staffId,
                        'ma_ql_duyet' => $managerApprover,
                        'ly_do' => $cleanReason,
                        'phan_hoi_cong' => $payoutRaw,
                        'trang_thai' => 'Thành công',
                        'thoi_gian' => $nowVn,
                    ]);
                }

                if ($comboPart > 0) {
                    $this->orderRepo->recordLedgerEntry([
                        'ma_giao_dich' => 'RFC-'.$nowVn->format('ymdHis').'-'.random_int(100, 999),
                        'ma_don' => $don->ma_don,
                        'so_ghe' => 'Combo F&B',
                        'pham_vi' => GiaoDich::SCOPE_COMBO,
                        'loai_giao_dich' => $txType,
                        'phuong_thuc' => $refundMethod,
                        'so_tien' => $comboPart,
                        'gia_ve_goc' => (int) $don->tong_tien_combo,
                        'ma_tham_chieu' => $batchRef,
                        'ma_giao_dich_goc' => $originalTxId,
                        'payos_payout_id' => $payoutId,
                        'so_tai_khoan_nhan' => $bankAccount !== '' ? $bankAccount : null,
                        'ma_ngan_hang_nhan' => $bankBin !== '' ? (string) $bankBin : null,
                        'ten_ngan_hang_nhan' => $bankName,
                        'ten_chu_tai_khoan' => $bankAccountName,
                        'ma_nv_thuc_hien' => $staffId,
                        'ma_ql_duyet' => $managerApprover,
                        'ly_do' => $cleanReason.' (Hoàn combo)',
                        'phan_hoi_cong' => $payoutRaw,
                        'trang_thai' => 'Thành công',
                        'thoi_gian' => $nowVn,
                    ]);
                }
            }

            // 2. Ghi 1 chứng từ tổng hợp cho đợt hoàn này vào giao_dich_thanh_toan (tương thích RB4, RB7 & báo cáo cũ)
            $firstVe = $targetTickets->first();
            $this->orderRepo->recordPaymentTransaction([
                'ma_giao_dich' => 'RF-'.$nowVn->format('Ymd').'-'.random_int(1000, 9999),
                'ma_don' => $don->ma_don,
                'ma_ve' => $firstVe?->ma_ve,
                'so_ghe' => count($refundedSeatCodes) > 0 ? implode(', ', $refundedSeatCodes) : ($don->ghe_tom_tat ?? null),
                'ma_qr_cu' => $firstVe?->ma_qr,
                'loai_giao_dich' => $txType,
                'pham_vi_hoan' => $scopeCode,
                'phuong_thuc' => $refundMethod,
                'so_tien' => $refundAmount,
                'thoi_gian' => $nowVn,
                'ma_tham_chieu' => $batchRef,
                'payos_payout_id' => $payoutId,
                'so_tai_khoan_nhan' => $bankAccount !== '' ? $bankAccount : null,
                'ma_ngan_hang_nhan' => $bankBin !== '' ? (string) $bankBin : null,
                'ten_chu_tai_khoan' => $bankAccountName,
                'ly_do' => $cleanReason,
                'ma_nv_thuc_hien' => $staffId,
                'ma_ql_duyet' => $managerApprover,
                'trang_thai' => 'Thành công',
                'phan_hoi_cong' => $payoutRaw,
            ], mirrorToLedger: false);

            // 3. Giải phóng ĐÚNG các ghế được hoàn về Trống & vô hiệu hóa mã QR cũ (RB3); KHÔNG chạm ghế ở case thanh toán trễ!
            if ($mode !== 'late_payment' && count($targetIds) > 0) {
                Ve::where('ma_don', $don->ma_don)
                    ->whereIn('ma_ve', $targetIds)
                    ->update([
                        'ma_don' => null,
                        'trang_thai' => 'Trống',
                        'ma_qr' => null,
                        'thoi_gian_giu_cho' => null,
                    ]);
            }

            $prevRefundedSeats = array_filter(array_map('trim', explode(',', (string) ($don->ghe_da_hoan ?? ''))));
            $mergedRefundedSeats = array_values(array_unique(array_merge($prevRefundedSeats, $refundedSeatCodes)));

            $nextOrderStatus = $isFullCompletion
                ? DonHang::STATUS_REFUNDED
                : DonHang::STATUS_PARTIAL_REFUND;

            $seatNote = count($refundedSeatCodes) > 0
                ? ' (ghế '.implode(', ', $refundedSeatCodes).')'
                : '';
            $payoutNote = $payoutId ? " [payOS Payout: {$payoutId}]" : '';

            $don->update([
                'trang_thai' => $nextOrderStatus,
                'so_tien_da_hoan' => $newTotalRefunded,
                'so_tien_can_hoan' => $mode === 'late_payment' ? 0 : (int) $don->so_tien_can_hoan,
                'ghe_da_hoan' => count($mergedRefundedSeats) > 0 ? implode(', ', $mergedRefundedSeats) : $don->ghe_da_hoan,
                'so_ve_da_hoan' => (int) $don->so_ve_da_hoan + count($refundedSeatCodes),
                'ly_do_hoan_tien' => mb_substr($cleanReason, 0, 255),
                'thoi_gian_hoan_cuoi' => $nowVn,
                'tai_khoan_hoan_bin' => $bankBin !== '' ? (string) $bankBin : $don->tai_khoan_hoan_bin,
                'tai_khoan_hoan_so' => $bankAccount !== '' ? $bankAccount : $don->tai_khoan_hoan_so,
                'tai_khoan_hoan_ten' => $bankAccountName ?: $don->tai_khoan_hoan_ten,
                'trang_thai_cong' => $mode === 'late_payment' ? 'LATE_REFUNDED' : $don->trang_thai_cong,
                'trang_thai_ho_tro' => $isFullCompletion ? 'Đã hoàn tiền' : 'Hoàn tiền một phần',
                'phan_hoi_ho_tro' => 'Đã hoàn '.CgvFormat::vnd($refundAmount).$seatNote.$payoutNote.' ('.$cleanReason.').',
            ]);
            PayosService::rememberCustomerRefundBank($don->ma_kh, (string) $bankBin, (string) $bankAccount, $bankAccountName);

            // 4. Hoàn trả đúng 1 lượt voucher CHỈ KHI hoàn toàn bộ đơn bình thường (chống trục lợi mua 2 vé hoàn 1 vé giữ voucher)
            if ($mode !== 'late_payment' && $isFullCompletion && ! empty($don->ma_voucher)) {
                $voucher = \App\Models\Voucher::find($don->ma_voucher);
                if ($voucher) {
                    $voucher->increment('so_luot_con_lai');
                    if ($voucher->trang_thai === 'Hết lượt') {
                        $voucher->update(['trang_thai' => 'Còn hiệu lực']);
                    }
                }
            }

            // 5. Điều chỉnh điểm & chi tiêu hội viên tương ứng đúng số tiền đã hoàn (không trừ điểm ở case thanh toán trễ vì chưa từng cộng)
            if ($mode !== 'late_payment' && $refundAmount > 0 && $don->khachHang && $don->khachHang->theHoiVien) {
                $this->bookingService->applyLoyaltyChange(
                    $don->khachHang->theHoiVien,
                    -$refundAmount,
                    0,
                    ($isFullCompletion ? 'Điều chỉnh điểm hoàn vé ' : 'Điều chỉnh điểm hoàn 1 phần ').($don->ma_ve_hien_thi ?: $don->ma_don)
                );
            }

            $freshOrder = $don->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets']);
            $successMsg = match ($mode) {
                'late_payment' => 'Đã hoàn '.CgvFormat::vnd($refundAmount)." cho đơn thanh toán trễ {$don->ma_don}{$payoutNote} và chuyển trạng thái sang Hoàn tiền!",
                'partial_tickets' => 'Đã hoàn từng vé (ghế '.implode(', ', $refundedSeatCodes).') số tiền '.CgvFormat::vnd($refundAmount)." cho đơn {$don->ma_don}{$payoutNote}! Các ghế còn lại vẫn giữ hiệu lực.",
                default => 'Đã hoàn '.CgvFormat::vnd($refundAmount)." cho đơn {$don->ma_don} và trả ghế ".(count($refundedSeatCodes) > 0 ? implode(', ', $refundedSeatCodes) : ($don->ghe_tom_tat ?: '—'))." về sơ đồ{$payoutNote}!",
            };

            return [
                'ok' => true,
                'message' => $successMsg,
                'order' => $freshOrder,
                'payout' => $payoutResult,
            ];
        });
    }

    /**
     * Danh sách các đơn thanh toán trễ (quá giờ giữ chỗ / mất ghế) đang chờ hoàn tiền.
     */
    public function latePaymentRefundQueue(): Collection
    {
        return DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'khachHang', 'giaoDichChiTiets'])
            ->where('trang_thai', DonHang::STATUS_NEEDS_REFUND)
            ->orderByDesc('updated_at')
            ->get();
    }

    /**
     * Kiểm tra mã QR từng ghế trước khi ghi nhận vào phòng (VE03, 14b, UC17, UC19).
     * Từ chối mã lạ, vé hủy/hoàn từng ghế, sai suất và quét lặp.
     *
     * @return array<string, mixed>
     */
    public function inspectTicket(string $code, ?string $expectedShowtimeId = null): array
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return [
                'stage' => 'denied',
                'ok' => false,
                'reason' => 'Vui lòng nhập hoặc quét mã QR vé.',
                'modal' => null,
                'result' => $this->formatDeniedCard('TRỐNG', 'Chưa nhập mã QR vé.'),
                'log' => null,
            ];
        }

        // Case minh họa khách chưa đủ 16 tuổi từ UI & tài liệu Word
        if ($clean === 'VE-88410') {
            $log = $this->orderRepo->appendCheckInLog([
                'ma_ve' => 'VE-88410',
                'phim_va_suat' => 'Lật Mặt 8 / 19:45',
                'ghe' => 'C3',
                'gio_soat' => Carbon::now('Asia/Ho_Chi_Minh')->format('H:i'),
                'ket_qua' => 'Từ chối · Chưa đủ 16 tuổi',
                'cho_phep' => false,
            ]);

            return [
                'stage' => 'denied',
                'ok' => false,
                'reason' => 'Khách chưa đủ 16 tuổi theo quy định nhãn C16.',
                'modal' => 'age-denied',
                'result' => [
                    'code' => 'VE-88410',
                    'movieTitle' => 'Lật Mặt 8',
                    'ageRating' => 'C16',
                    'time' => '19:45',
                    'seats' => 'C3',
                    'room' => 'Phòng 03 IMAX',
                    'holder' => 'Khách kiểm tra độ tuổi',
                    'birthYear' => 2012,
                    'note' => 'Khách chưa đủ 16 tuổi theo quy định nhãn C16.',
                ],
                'log' => $log,
            ];
        }

        $resolved = $this->resolveTicketForGate($clean, $expectedShowtimeId);
        if (! $resolved['ok']) {
            $log = $this->orderRepo->appendCheckInLog([
                'ma_ve' => $clean,
                'phim_va_suat' => $resolved['showLabel'],
                'ghe' => $resolved['seatCode'],
                'gio_soat' => Carbon::now('Asia/Ho_Chi_Minh')->format('H:i'),
                'ket_qua' => $resolved['logResult'],
                'cho_phep' => false,
            ]);

            return [
                'stage' => 'denied',
                'ok' => false,
                'reason' => $resolved['reason'],
                'modal' => $resolved['modal'] ?? null,
                'result' => $resolved['result'],
                'log' => $log,
            ];
        }

        /** @var Ve $ve */
        $ve = $resolved['ticket'];

        return [
            'stage' => 'pending',
            'ok' => true,
            'reason' => 'Vé hợp lệ · Chưa ghi nhận vào phòng.',
            'modal' => null,
            'result' => $this->formatCheckInTicketCard($ve, 'Vé hợp lệ · Chưa ghi nhận vào phòng'),
            'log' => null,
        ];
    }

    /**
     * Ghi nhận lượt vào phòng chiếu cho ĐÚNG MỘT GHẾ trên mã QR được quét (VE03, UC16, UC18, RB3).
     */
    public function admitTicket(string $code, string $maNv = 'NV02', ?string $expectedShowtimeId = null): array
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return ['stage' => 'denied', 'ok' => false, 'reason' => 'Không tìm thấy mã QR hợp lệ.', 'result' => $this->formatDeniedCard('TRỐNG', 'Mã QR trống.')];
        }

        if ($clean === 'VE-88410') {
            return $this->inspectTicket($clean, $expectedShowtimeId);
        }

        return DB::transaction(function () use ($clean, $maNv, $expectedShowtimeId) {
            $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
            $resolved = $this->resolveTicketForGate($clean, $expectedShowtimeId, true);

            if (! $resolved['ok']) {
                $this->orderRepo->appendCheckInLog([
                    'ma_ve' => $clean,
                    'phim_va_suat' => $resolved['showLabel'],
                    'ghe' => $resolved['seatCode'],
                    'gio_soat' => $nowVn->format('H:i'),
                    'ket_qua' => $resolved['logResult'],
                    'cho_phep' => false,
                ]);

                return [
                    'stage' => 'denied',
                    'ok' => false,
                    'reason' => $resolved['reason'],
                    'result' => $resolved['result'],
                ];
            }

            /** @var Ve $ve */
            $ve = $resolved['ticket'];
            $don = $ve->donHang;
            $seatCode = $ve->ghe ? $ve->ghe->hang_ghe.$ve->ghe->so_thu_tu : ($don?->ghe_tom_tat ?? '');
            $nowTime = $nowVn->format('H:i');

            // Chỉ đánh dấu DUY NHẤT vé (ghế) tương ứng với mã QR đã quét (VE03)
            $ve->update([
                'trang_thai' => 'Đã sử dụng',
                'thoi_gian_checkin' => $nowVn,
                'ma_nv_soat' => $maNv,
            ]);
            if ($don) {
                $don->update(['gio_checkin_cuoi' => $nowTime]);
            }

            $suat = $ve->suatChieu;
            $phim = $suat?->phim;
            $qrShown = $ve->ma_qr ?? $clean;

            $this->orderRepo->appendCheckInLog([
                'ma_ve' => $qrShown,
                'phim_va_suat' => ($phim?->ten_phim ?? 'CGV Cinemas').' / '.($suat?->bat_dau?->format('H:i') ?? ''),
                'ghe' => $seatCode,
                'gio_soat' => $nowTime,
                'ket_qua' => 'Đã vào phòng',
                'cho_phep' => true,
            ]);

            return [
                'stage' => 'admitted',
                'ok' => true,
                'reason' => "Đã ghi nhận ghế {$seatCode} ({$qrShown}) vào phòng!",
                'result' => $this->formatCheckInTicketCard($ve->fresh(['ghe', 'suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'donHang']), "Đã ghi nhận ghế {$seatCode} lúc {$nowTime}."),
            ];
        });
    }

    /**
     * Giải mã & kiểm tra điều kiện vé theo mã QR: mã lạ, vé đã hoàn từng ghế / toàn đơn, sai suất, quét lặp, độ tuổi (VE03).
     *
     * @return array<string, mixed>
     */
    private function resolveTicketForGate(string $clean, ?string $expectedShowtimeId = null, bool $forUpdate = false): array
    {
        $ticketQuery = Ve::with(['ghe', 'suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'donHang'])
            ->whereRaw('UPPER(ma_qr) = ?', [$clean]);
        if ($forUpdate) {
            $ticketQuery->lockForUpdate();
        }
        $ve = $ticketQuery->first();

        if (! $ve) {
            // Kiểm tra trong sổ cái giaodich xem mã QR riêng lẻ này đã bị hoàn từng vé hay chưa
            $refundedLedger = $this->orderRepo->findRefundedTicketLedgerByQr($clean);
            if ($refundedLedger) {
                $refDon = $refundedLedger->donHang;
                $phim = $refDon?->suatChieu?->phim;
                $suat = $refDon?->suatChieu;
                $seatLabel = $refundedLedger->so_ghe ?: ($refDon?->ghe_tom_tat ?? '—');
                $msg = "Vé ghế {$seatLabel} ({$clean}) đã bị hoàn tiền, không có hiệu lực vào phòng.";

                return [
                    'ok' => false,
                    'reason' => $msg,
                    'logResult' => "Từ chối · Vé ghế {$seatLabel} đã hoàn",
                    'showLabel' => ($phim?->ten_phim ?? 'CGV Cinemas').' / '.($suat?->bat_dau?->format('H:i') ?? '—'),
                    'seatCode' => $seatLabel,
                    'result' => $this->formatCheckInCard($refDon, $msg, $clean),
                ];
            }

            $canceledOrder = $this->orderRepo->findCanceledOrderForScannedQr($clean);
            if ($canceledOrder) {
                $phim = $canceledOrder->suatChieu?->phim;
                $suat = $canceledOrder->suatChieu;
                $msg = 'Vé đã bị hủy hoặc đã hoàn tiền, không có hiệu lực vào phòng.';

                return [
                    'ok' => false,
                    'reason' => $msg,
                    'logResult' => 'Từ chối · Vé đã hủy / hoàn',
                    'showLabel' => ($phim?->ten_phim ?? 'CGV Cinemas').' / '.($suat?->bat_dau?->format('H:i') ?? '—'),
                    'seatCode' => $canceledOrder->ghe_tom_tat ?? '—',
                    'result' => $this->formatCheckInCard($canceledOrder, $msg, $clean),
                ];
            }

            $orderFallback = $this->orderRepo->findOrderByTicketOrOrderCode($clean);
            if ($orderFallback) {
                if (in_array($orderFallback->trang_thai, [DonHang::STATUS_REFUNDED, DonHang::STATUS_NEEDS_REFUND, DonHang::STATUS_CANCELLED, DonHang::STATUS_EXPIRED], true)) {
                    $msg = 'Vé đã bị hủy hoặc đã hoàn tiền, không có hiệu lực vào phòng.';

                    return [
                        'ok' => false,
                        'reason' => $msg,
                        'logResult' => 'Từ chối · Vé đã hủy / hoàn',
                        'showLabel' => ($orderFallback->suatChieu?->phim?->ten_phim ?? 'CGV').' / '.($orderFallback->suatChieu?->bat_dau?->format('H:i') ?? '—'),
                        'seatCode' => $orderFallback->ghe_tom_tat ?? '—',
                        'result' => $this->formatCheckInCard($orderFallback, $msg, $clean),
                    ];
                }

                $ve = $orderFallback->ves->firstWhere('trang_thai', 'Đã bán')
                    ?? $orderFallback->ves->firstWhere('trang_thai', 'Đã sử dụng');
            }
        }

        if (! $ve) {
            $msg = "Không tìm thấy mã vé {$clean} hợp lệ trong hệ thống.";

            return [
                'ok' => false,
                'reason' => $msg,
                'logResult' => 'Từ chối · Mã vé lạ',
                'showLabel' => 'Không xác định',
                'seatCode' => '—',
                'result' => $this->formatDeniedCard($clean, $msg),
            ];
        }

        $don = $ve->donHang;
        $suat = $ve->suatChieu;
        $phim = $suat?->phim;
        $seatCode = $ve->ghe ? $ve->ghe->hang_ghe.$ve->ghe->so_thu_tu : ($don?->ghe_tom_tat ?? '—');
        $showLabel = ($phim?->ten_phim ?? 'CGV Cinemas').' / '.($suat?->bat_dau?->format('H:i') ?? '—');

        if (! $don || in_array($don->trang_thai, [DonHang::STATUS_REFUNDED, DonHang::STATUS_NEEDS_REFUND, DonHang::STATUS_CANCELLED, DonHang::STATUS_EXPIRED], true) || $ve->trang_thai === 'Đã hủy') {
            $msg = 'Vé đã bị hủy hoặc đã hoàn tiền.';

            return [
                'ok' => false,
                'reason' => $msg,
                'logResult' => 'Từ chối · Vé đã hủy / hoàn',
                'showLabel' => $showLabel,
                'seatCode' => $seatCode,
                'result' => $this->formatCheckInTicketCard($ve, $msg),
            ];
        }

        // Cho phép soát vé đối với đơn Đã thanh toán hoặc Hoàn tiền một phần (các ghế còn lại vẫn hợp lệ!)
        if (! in_array($don->trang_thai, [DonHang::STATUS_PAID, DonHang::STATUS_PARTIAL_REFUND], true)) {
            $msg = "Đơn {$don->ma_don} chưa hoàn tất thanh toán ({$don->trang_thai}).";

            return [
                'ok' => false,
                'reason' => $msg,
                'logResult' => 'Từ chối · Chưa thanh toán',
                'showLabel' => $showLabel,
                'seatCode' => $seatCode,
                'result' => $this->formatCheckInTicketCard($ve, $msg),
            ];
        }

        if ($expectedShowtimeId && $expectedShowtimeId !== 'ALL' && $ve->ma_suat !== $expectedShowtimeId) {
            $msg = "Vé thuộc suất {$ve->ma_suat} ({$phim?->ten_phim} · {$suat?->bat_dau?->format('H:i d/m')}), sai suất đang kiểm soát ({$expectedShowtimeId}).";

            return [
                'ok' => false,
                'reason' => $msg,
                'logResult' => "Từ chối · Sai suất ({$ve->ma_suat})",
                'showLabel' => $showLabel,
                'seatCode' => $seatCode,
                'result' => $this->formatCheckInTicketCard($ve, $msg),
            ];
        }

        if ($ve->trang_thai === 'Đã sử dụng') {
            $usedTime = $ve->thoi_gian_checkin?->format('H:i d/m') ?? ($don->gio_checkin_cuoi ?: 'trước đó');
            $msg = "Vé ghế {$seatCode} ({$clean}) đã được quét vào phòng lúc {$usedTime} — từ chối quét lặp.";

            return [
                'ok' => false,
                'reason' => $msg,
                'logResult' => "Từ chối · Quét lặp ghế {$seatCode}",
                'showLabel' => $showLabel,
                'seatCode' => $seatCode,
                'result' => $this->formatCheckInTicketCard($ve, $msg),
            ];
        }

        if ($ve->trang_thai !== 'Đã bán') {
            $msg = "Ghế {$seatCode} hiện ở trạng thái {$ve->trang_thai}, không thể ghi nhận vào phòng.";

            return [
                'ok' => false,
                'reason' => $msg,
                'logResult' => "Từ chối · Trạng thái {$ve->trang_thai}",
                'showLabel' => $showLabel,
                'seatCode' => $seatCode,
                'result' => $this->formatCheckInTicketCard($ve, $msg),
            ];
        }

        $rating = $phim?->nhan_do_tuoi ?? 'T16';
        $birthYear = (int) ($don->nam_sinh_nguoi_giu ?? 2004);
        $minAge = CgvFormat::requiredMinAge($rating);
        $customerAge = Carbon::now('Asia/Ho_Chi_Minh')->year - $birthYear;
        if ($minAge > 0 && $customerAge < $minAge) {
            $msg = "Khách sinh năm {$birthYear} chưa đủ {$minAge} tuổi theo nhãn {$rating}.";

            return [
                'ok' => false,
                'reason' => $msg,
                'modal' => 'age-denied',
                'logResult' => "Từ chối · Chưa đủ {$minAge} tuổi",
                'showLabel' => $showLabel,
                'seatCode' => $seatCode,
                'result' => $this->formatCheckInTicketCard($ve, $msg),
            ];
        }

        return ['ok' => true, 'ticket' => $ve];
    }

    /**
     * Nhân viên cập nhật trạng thái xử lý & phản hồi yêu cầu hỗ trợ của khách (LS03).
     *
     * @return array<string, mixed>
     */
    public function updateSupportStatus(string $code, string $status, ?string $responseNote = null): array
    {
        $order = $this->orderRepo->findOrderByTicketOrOrderCode($code);
        if (! $order) {
            return [
                'ok' => false,
                'message' => 'Không tìm thấy đơn hàng hoặc mã theo dõi hỗ trợ «'.trim($code).'».',
            ];
        }

        $allowed = ['Đang chờ xử lý', 'Đang tiếp nhận', 'Cần hoàn tiền', 'Hoàn tiền một phần', 'Đã giải quyết', 'Đã hoàn tiền', 'Từ chối'];
        if (! in_array($status, $allowed, true)) {
            return [
                'ok' => false,
                'message' => 'Trạng thái hỗ trợ không hợp lệ.',
            ];
        }

        $trackingCode = $order->ma_yeu_cau ?: ('HT-'.strtoupper(substr(md5($order->ma_don.'|support'), 0, 6)));
        $cleanNote = trim((string) $responseNote);

        $order->update([
            'ma_yeu_cau' => $trackingCode,
            'trang_thai_ho_tro' => $status,
            'phan_hoi_ho_tro' => $cleanNote !== '' ? $cleanNote : $order->phan_hoi_ho_tro,
            'yeu_cau_ho_tro' => $order->yeu_cau_ho_tro ?: 'Yêu cầu hỗ trợ từ khách hàng',
            'thoi_gian_ho_tro' => $order->thoi_gian_ho_tro ?? now(),
        ]);

        return [
            'ok' => true,
            'order' => $order->fresh(),
            'message' => "Đã cập nhật yêu cầu {$trackingCode} (đơn {$order->ma_don}) sang «{$status}».",
        ];
    }

    public function recentSupportOrders(): Collection
    {
        return DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'khachHang', 'ves.ghe'])
            ->where(function ($q): void {
                $q->whereNotNull('ma_yeu_cau')
                    ->orWhereNotNull('yeu_cau_ho_tro')
                    ->orWhere('trang_thai', DonHang::STATUS_NEEDS_REFUND);
            })
            ->orderByDesc('thoi_gian_ho_tro')
            ->orderByDesc('updated_at')
            ->limit(15)
            ->get();
    }

    public function saveShiftHandover(array $data): BienBanBanGiaoCa
    {
        $systemRevenue = (int) $data['system_revenue'];
        $actual = (int) $data['actual_counted'];
        $diff = $actual - $systemRevenue;

        $nowVn = now('Asia/Ho_Chi_Minh');

        return $this->pricingRepo->upsertReconciliation([
            'ma_bb' => $data['ma_bb'] ?? 'BB-3011-C2',
            'ma_nv' => $data['ma_nv'] ?? 'NV01',
            'ngay_doi_soat' => $nowVn->toDateString(),
            'ca_lam_viec' => $data['ca_lam_viec'] ?? ('Ca tối · '.$nowVn->format('d/m/Y')),
            'doanh_thu_he_thong' => $systemRevenue,
            'tien_mat_thuc_te' => $actual,
            'chenh_lech' => $diff,
            'ghi_chu' => $data['ghi_chu'] ?? ($diff === 0 ? 'Không phát sinh chênh lệch' : 'Chờ giải trình'),
            'trang_thai' => $diff === 0 ? 'Chờ quản lý duyệt' : 'Cần kiểm tra',
        ]);
    }

    public function approveReconciliation(string $maBb, string $maNvDuyet = 'QL01', ?string $note = null): BienBanBanGiaoCa
    {
        $bb = BienBanBanGiaoCa::findOrFail($maBb);
        $bb->update([
            'ma_nv_duyet' => $maNvDuyet,
            'ghi_chu' => $note ?: $bb->ghi_chu,
            'trang_thai' => 'Đã phê duyệt',
        ]);

        return $bb;
    }

    /**
     * Số liệu ca làm việc trực tiếp từ đơn hàng / giao dịch theo nhóm vé, combo và hoàn (toàn đơn & từng vé) theo phương thức (VH03).
     *
     * @return array<string, mixed>
     */
    public function computeShiftMetrics(?string $shift = null): array
    {
        $orders = DonHang::with(['suatChieu.phim', 'ves', 'giaoDichs'])
            ->orderByDesc('thoi_gian_tao')
            ->get();

        $shiftKey = trim((string) $shift);
        $filterShift = match (true) {
            str_contains($shiftKey, 'Ca sáng') => 'Ca sáng',
            str_contains($shiftKey, 'Ca tối') => 'Ca tối',
            default => 'ALL',
        };

        $bucketOf = function (?string $method): string {
            $m = mb_strtolower((string) $method);
            if (str_contains($m, 'tiền mặt')) {
                return 'cash';
            }
            if (str_contains($m, 'thẻ pos') || str_contains($m, 'visa') || str_contains($m, 'mastercard') || str_contains($m, 'atm')) {
                return 'card';
            }

            return 'qr';
        };

        $ticketByMethod = ['cash' => 0, 'qr' => 0, 'card' => 0];
        $comboByMethod = ['cash' => 0, 'qr' => 0, 'card' => 0];
        $refundByMethod = ['cash' => 0, 'qr' => 0, 'card' => 0];
        $posTicketsCount = 0;
        $onlineTicketsCount = 0;
        $comboOrdersCount = 0;
        $refundCount = 0;
        $pendingLateRefundCount = 0;
        $pendingLateRefundTotal = 0;
        $shiftOrders = collect();

        foreach ($orders as $o) {
            $createdVn = ($o->thoi_gian_tao ?? $o->created_at)?->copy()->timezone('Asia/Ho_Chi_Minh');
            if ($filterShift !== 'ALL' && $createdVn) {
                $isMorning = $createdVn->hour < 14;
                if ($filterShift === 'Ca sáng' && ! $isMorning) {
                    continue;
                }
                if ($filterShift === 'Ca tối' && $isMorning) {
                    continue;
                }
            }

            if ($o->needsRefund()) {
                $pendingLateRefundCount++;
                $pendingLateRefundTotal += (int) ($o->so_tien_can_hoan ?: $o->tong_thanh_toan);
                $shiftOrders->push($o);
                continue;
            }

            $refundTxs = $o->giaoDichs
                ->filter(fn (GiaoDichThanhToan $tx) => in_array($tx->loai_giao_dich, [GiaoDich::TYPE_REFUND, GiaoDich::TYPE_PARTIAL_REFUND], true) && $tx->trang_thai === 'Thành công');

            // Đơn hoàn toàn bộ (trạng thái Hoàn tiền hoặc legacy Đã hủy có tiền hoàn)
            if ($o->isFullyRefunded()) {
                if ($refundTxs->isNotEmpty()) {
                    foreach ($refundTxs as $rtx) {
                        $bucket = $bucketOf($rtx->phuong_thuc ?: $o->phuong_thuc);
                        $refundByMethod[$bucket] += (int) $rtx->so_tien;
                    }
                } else {
                    $refundAmt = (int) ($o->so_tien_da_hoan ?: $o->tong_thanh_toan);
                    $bucket = $bucketOf($o->phuong_thuc);
                    $refundByMethod[$bucket] += $refundAmt;
                }
                $refundCount++;
                $shiftOrders->push($o);
                continue;
            }

            // Đơn hủy chưa thanh toán (releaseHoldOrder) không tính vào doanh thu hay hoàn tiền
            if (! in_array($o->trang_thai, [DonHang::STATUS_PAID, DonHang::STATUS_PARTIAL_REFUND], true)) {
                continue;
            }

            $bucket = $bucketOf($o->phuong_thuc);
            $paidTotal = (int) $o->tong_thanh_toan;
            $comboPart = min($paidTotal, (int) $o->tong_tien_combo);
            $ticketPart = max(0, $paidTotal - $comboPart);

            $ticketByMethod[$bucket] += $ticketPart;
            $comboByMethod[$bucket] += $comboPart;

            if ($o->isPartiallyRefunded()) {
                if ($refundTxs->isNotEmpty()) {
                    foreach ($refundTxs as $rtx) {
                        $rBucket = $bucketOf($rtx->phuong_thuc ?: $o->phuong_thuc);
                        $refundByMethod[$rBucket] += (int) $rtx->so_tien;
                    }
                } elseif ((int) $o->so_tien_da_hoan > 0) {
                    $refundByMethod[$bucket] += (int) $o->so_tien_da_hoan;
                }
                $refundCount++;
            }

            $activeSeatsCnt = $o->ves->whereIn('trang_thai', ['Đã bán', 'Đã sử dụng'])->count();
            $seatsCnt = $activeSeatsCnt > 0
                ? $activeSeatsCnt
                : ($o->ghe_tom_tat ? max(0, count(array_filter(explode(',', (string) $o->ghe_tom_tat))) - (int) $o->so_ve_da_hoan) : 0);

            if ($o->kenh_ban === 'Quầy') {
                $posTicketsCount += $seatsCnt;
            } else {
                $onlineTicketsCount += $seatsCnt;
            }
            if ($comboPart > 0) {
                $comboOrdersCount++;
            }
            $shiftOrders->push($o);
        }

        $ticketTotal = array_sum($ticketByMethod);
        $comboTotal = array_sum($comboByMethod);
        $refundTotal = array_sum($refundByMethod);
        $cashReceipts = $ticketByMethod['cash'] + $comboByMethod['cash'];
        $qrReceipts = $ticketByMethod['qr'] + $comboByMethod['qr'];
        $cardReceipts = $ticketByMethod['card'] + $comboByMethod['card'];

        $openingCashFloat = 2000000;
        $cashExpected = max(0, $openingCashFloat + $cashReceipts - $refundByMethod['cash']);
        $qrExpected = max(0, $qrReceipts - $refundByMethod['qr']);
        $cardExpected = max(0, $cardReceipts - $refundByMethod['card']);
        $systemRevenue = ($ticketTotal + $comboTotal) - $refundTotal;
        $isMorningShift = $filterShift === 'Ca sáng';
        $maBb = $isMorningShift ? 'BB-3011-C1' : 'BB-3011-C2';
        $savedReport = BienBanBanGiaoCa::find($maBb);

        return [
            'maBb' => $maBb,
            'isMorning' => $isMorningShift,
            'savedNote' => $savedReport?->ghi_chu ?? 'Không phát sinh chênh lệch',
            'openingCashFloat' => $openingCashFloat,
            'cashExpected' => $cashExpected,
            'qrExpected' => $qrExpected,
            'cardExpected' => $cardExpected,
            'systemRevenue' => $systemRevenue,
            'ticketTotal' => $ticketTotal,
            'comboTotal' => $comboTotal,
            'refundTotal' => $refundTotal,
            'ticketByMethod' => $ticketByMethod,
            'comboByMethod' => $comboByMethod,
            'refundByMethod' => $refundByMethod,
            'totalTicketsToday' => $posTicketsCount + $onlineTicketsCount,
            'posTicketsCount' => $posTicketsCount,
            'onlineTicketsCount' => $onlineTicketsCount,
            'comboOrdersCount' => $comboOrdersCount,
            'refundCount' => $refundCount,
            'pendingLateRefundCount' => $pendingLateRefundCount,
            'pendingLateRefundTotal' => $pendingLateRefundTotal,
            'extraCash' => $cashReceipts,
            'extraQr' => $qrReceipts,
            'extraRefund' => $refundTotal,
            'extraTickets' => $posTicketsCount,
            'extraFb' => $comboOrdersCount,
            'shiftOrders' => $shiftOrders->take(12),
            'thamSoHoanToiThieu' => ThamSo::intValue('GIO_HOAN_TOI_THIEU', 2),
        ];
    }

    private function formatCheckInCard(?DonHang $don, string $note, ?string $scannedCode = null): array
    {
        if (! $don) {
            return [
                'code' => $scannedCode ?? 'VE-88412',
                'movieTitle' => 'Lật Mặt 8',
                'ageRating' => 'C16',
                'time' => '19:45',
                'seats' => 'D4 · D5',
                'room' => '2 ghế VIP / Phòng 03 IMAX',
                'holder' => 'Nguyễn Minh Anh',
                'birthYear' => 2004,
                'note' => $note,
            ];
        }

        $phim = $don->suatChieu?->phim;
        $suat = $don->suatChieu;
        $phong = $suat?->phongChieu;
        $seatsFmt = str_replace(', ', ' · ', (string) $don->ghe_tom_tat);

        return [
            'code' => $scannedCode ?: ($don->ma_ve_hien_thi ?? $don->ma_don),
            'movieTitle' => $phim?->ten_phim ?? 'Lật Mặt 8',
            'ageRating' => $phim?->nhan_do_tuoi ?? 'C16',
            'time' => $suat?->bat_dau?->format('H:i') ?? '19:45',
            'seats' => $seatsFmt ?: 'D4 · D5',
            'room' => ($phong?->ten_phong ?? 'Phòng 03').' ('.($suat?->dinh_dang_chieu ?? 'IMAX').')',
            'holder' => $don->ten_nguoi_giu ?? 'Nguyễn Minh Anh',
            'birthYear' => (int) ($don->nam_sinh_nguoi_giu ?? 2004),
            'note' => $note,
        ];
    }

    private function formatCheckInTicketCard(Ve $ve, string $note): array
    {
        $don = $ve->donHang;
        $suat = $ve->suatChieu;
        $phim = $suat?->phim;
        $phong = $suat?->phongChieu;
        $seatCode = $ve->ghe ? $ve->ghe->hang_ghe.$ve->ghe->so_thu_tu : ($don?->ghe_tom_tat ?? '—');

        return [
            'code' => $ve->ma_qr ?? ($don?->ma_ve_hien_thi ?? $ve->ma_ve),
            'movieTitle' => $phim?->ten_phim ?? 'CGV Cinemas',
            'ageRating' => $phim?->nhan_do_tuoi ?? 'P',
            'time' => $suat?->bat_dau?->format('H:i') ?? '—',
            'seats' => $seatCode,
            'room' => ($phong?->ten_phong ?? 'Phòng chiếu').' ('.($suat?->dinh_dang_chieu ?? '2D').')',
            'holder' => $don?->ten_nguoi_giu ?? 'Khách CGV',
            'birthYear' => (int) ($don?->nam_sinh_nguoi_giu ?? 2000),
            'note' => $note,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDeniedCard(string $code, string $note): array
    {
        return [
            'code' => $code,
            'movieTitle' => 'Không hợp lệ',
            'ageRating' => '—',
            'time' => '—',
            'seats' => '—',
            'room' => '—',
            'holder' => '—',
            'birthYear' => 0,
            'note' => $note,
        ];
    }
}
