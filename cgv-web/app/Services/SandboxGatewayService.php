<?php

namespace App\Services;

use App\Exceptions\SeatConflictException;
use App\Models\DonHang;
use App\Models\GiaoDich;
use App\Models\GiaoDichThanhToan;
use App\Models\Ve;
use App\Repositories\DonHangVeRepository;
use App\Support\CgvFormat;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Tầng nghiệp vụ (BLL): Cổng thanh toán thử nghiệm (Sandbox Gateway) & đối soát idempotent (TT01-TT03, VE02).
 * Bao gồm xử lý thanh toán trễ quá giờ giữ chỗ / mất ghế -> chuyển sang trạng thái Cần hoàn tiền.
 */
class SandboxGatewayService
{
    public function __construct(
        private BookingService $bookingService,
        private DonHangVeRepository $orderRepo,
    ) {}

    public function buildSignature(string $orderId, int $amount, string $status, string $reference): string
    {
        $secret = (string) config('app.key', 'cgv-sandbox-secret');

        return hash_hmac('sha256', "{$orderId}|{$amount}|{$status}|{$reference}", $secret);
    }

    /**
     * Khởi tạo phiên chuyển tới cổng sandbox cho đơn chờ hiện tại (TT01).
     *
     * @return array{order: DonHang, reference: string, amount: int, signature: string, gatewayUrl: string}
     */
    public function initiateCheckout(DonHang $order, string $paymentMethod): array
    {
        $reference = $order->ma_tra_cuu_cong ?: ('CGVSB-'.substr($order->ma_don, -6).'-'.random_int(100, 999));
        $order->update([
            'phuong_thuc' => $paymentMethod,
            'ma_tra_cuu_cong' => $reference,
            'trang_thai_cong' => $order->trang_thai_cong === 'PAID' ? 'PAID' : 'REDIRECTED',
            'ly_do_cong' => null,
        ]);

        $amount = (int) $order->tong_thanh_toan;

        return [
            'order' => $order->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe']),
            'reference' => $reference,
            'amount' => $amount,
            'signature' => $this->buildSignature($order->ma_don, $amount, 'PAID', $reference),
            'gatewayUrl' => route('gateway.sandbox', $order->ma_don),
        ];
    }

    /**
     * Hủy thanh toán tại cổng và quay về đúng đơn đang giữ (TT01).
     */
    public function cancelAtGateway(DonHang $order): DonHang
    {
        if ($order->trang_thai !== DonHang::STATUS_PAID) {
            $order->update([
                'trang_thai_cong' => 'CANCELLED',
                'ly_do_cong' => 'Bạn đã hủy giao dịch tại cổng thanh toán. Đơn vẫn được giữ trong thời hạn, hãy chọn lại cách xử lý bên dưới.',
            ]);
        }

        return $order->fresh();
    }

    /**
     * Xác thực kết quả từ cổng sandbox theo mã đơn & đúng số tiền, phát vé idempotent và gửi email (TT02, TT03, VE02).
     * Nếu thanh toán PAID đến trễ sau khi quá hạn giữ chỗ hoặc ghế đã bị người khác mua -> ghi nhận Thanh toán trễ & gắn trạng thái Cần hoàn tiền.
     *
     * @return array{ok: bool, status: string, message: string, order: DonHang, alreadyPaid?: bool, latePayment?: bool}
     */
    public function processGatewayCallback(
        string $orderId,
        string $status,
        int $gatewayAmount,
        ?string $reference = null,
        ?string $signature = null,
        ?string $reason = null,
        bool $verifySignature = true
    ): array {
        $normStatus = strtoupper(trim($status));
        $now = Carbon::now('Asia/Ho_Chi_Minh');

        $result = DB::transaction(function () use ($orderId, $normStatus, $gatewayAmount, $reference, $signature, $reason, $verifySignature, $now) {
            /** @var DonHang $order */
            $order = DonHang::with(['chiTietCombos', 'suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe'])
                ->lockForUpdate()
                ->findOrFail($orderId);

            $ref = $reference ?: ($order->ma_tra_cuu_cong ?: 'CGVSB-'.substr($order->ma_don, -6));
            $expectedAmount = (int) $order->tong_thanh_toan;

            // Idempotent: nếu đơn đã hoàn tất trước đó (do trình duyệt đóng hoặc webhook gửi lại), trả về ngay 1 bộ vé (TT02)
            $alreadyPaid = in_array($order->trang_thai, [DonHang::STATUS_PAID, DonHang::STATUS_PARTIAL_REFUND], true)
                || GiaoDichThanhToan::where('ma_don', $order->ma_don)
                    ->where('loai_giao_dich', 'Thanh toán')
                    ->where('trang_thai', 'Thành công')
                    ->exists();

            if ($alreadyPaid && $normStatus === 'PAID') {
                return [
                    'ok' => true,
                    'alreadyPaid' => true,
                    'latePayment' => false,
                    'status' => 'PAID',
                    'message' => 'Đơn đã được thanh toán và xuất vé thành công trước đó.',
                    'order' => $order->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets']),
                ];
            }

            // Idempotent nếu đã ghi nhận thanh toán trễ / hoàn tiền trước đó
            if (($order->needsRefund() || $order->isFullyRefunded()) && $normStatus === 'PAID') {
                return [
                    'ok' => false,
                    'alreadyPaid' => true,
                    'latePayment' => true,
                    'status' => $order->isFullyRefunded() ? 'AUTO_REFUNDED' : 'LATE_PAYMENT_REFUND_REQUIRED',
                    'message' => $order->isFullyRefunded()
                        ? "Đơn {$order->ma_don} đã được hoàn tiền trước đó."
                        : "Đơn {$order->ma_don} đã ghi nhận thanh toán trễ và đang chờ hoàn tiền.",
                    'order' => $order->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets']),
                ];
            }

            // Kiểm tra chữ ký trước mọi nhánh xử lý để chặn callback giả mạo
            if ($verifySignature && $signature !== null) {
                $expectedSig = $this->buildSignature($order->ma_don, $gatewayAmount, $normStatus, $ref);
                if (! hash_equals($expectedSig, $signature)) {
                    return [
                        'ok' => false,
                        'alreadyPaid' => false,
                        'latePayment' => false,
                        'status' => 'FAILED',
                        'message' => 'Chữ ký xác thực từ cổng thanh toán không hợp lệ.',
                        'order' => $order,
                    ];
                }
            }

            // Kiểm tra khớp số tiền (trừ trường hợp nhận tiền trễ cũng phải đúng số tiền đơn)
            if ($gatewayAmount !== $expectedAmount) {
                $msg = 'Số tiền cổng thanh toán ('.CgvFormat::vnd($gatewayAmount).') không khớp với tổng đơn hàng ('.CgvFormat::vnd($expectedAmount).').';
                $order->update([
                    'trang_thai_cong' => 'FAILED',
                    'ly_do_cong' => $msg,
                ]);
                $this->orderRepo->recordPaymentTransaction([
                    'ma_giao_dich' => 'GD-FAIL-'.random_int(10000, 99999),
                    'ma_don' => $order->ma_don,
                    'loai_giao_dich' => 'Thanh toán',
                    'phuong_thuc' => $order->phuong_thuc ?? 'Cổng thử nghiệm',
                    'so_tien' => $gatewayAmount,
                    'thoi_gian' => $now,
                    'ma_tham_chieu' => $ref.'-ERR-'.random_int(10, 99),
                    'ly_do' => $msg,
                    'trang_thai' => 'Thất bại',
                ]);

                return [
                    'ok' => false,
                    'alreadyPaid' => false,
                    'latePayment' => false,
                    'status' => 'FAILED',
                    'message' => $msg,
                    'order' => $order->fresh(),
                ];
            }

            // Xử lý case thanh toán đến TRỄ sau khi hết giờ giữ ghế / đơn đã hủy chỗ
            $isHoldExpiredOrCanceled = in_array($order->trang_thai, [DonHang::STATUS_EXPIRED, DonHang::STATUS_CANCELLED], true)
                || ($order->trang_thai === DonHang::STATUS_PENDING && $order->han_giu_cho && $order->han_giu_cho->lte($now));

            if ($isHoldExpiredOrCanceled) {
                if ($normStatus === 'PAID') {
                    return $this->markSandboxLatePaymentNeedsRefund(
                        $order,
                        $gatewayAmount,
                        $ref,
                        $now,
                        'Cổng thanh toán báo đã thu tiền sau khi hết thời gian giữ ghế (ghế đã được mở bán lại). Đơn được chuyển sang trạng thái Cần hoàn tiền.'
                    );
                }

                return [
                    'ok' => false,
                    'alreadyPaid' => false,
                    'latePayment' => false,
                    'status' => 'FAILED',
                    'message' => "Đơn {$order->ma_don} đã ở trạng thái {$order->trang_thai}, không thể xác nhận thanh toán.",
                    'order' => $order,
                ];
            }

            if ($normStatus === 'PENDING_GATEWAY') {
                // Đã trừ tiền hoặc chờ kết quả cổng -> duy trì ghế & bảo lưu trạng thái chờ đối soát (TT03)
                $extendedDeadline = $order->han_giu_cho && $order->han_giu_cho->gt($now->copy()->addMinutes(30))
                    ? $order->han_giu_cho
                    : $now->copy()->addMinutes(30);

                $msg = $reason ?: 'Đã ghi nhận giao dịch từ ngân hàng/ví, đang chờ cổng thanh toán trả kết quả cuối. Ghế của bạn vẫn được giữ.';
                $order->update([
                    'ma_tra_cuu_cong' => $ref,
                    'trang_thai' => DonHang::STATUS_PENDING_GATEWAY,
                    'trang_thai_cong' => 'PENDING_GATEWAY',
                    'ly_do_cong' => $msg,
                    'han_giu_cho' => $extendedDeadline,
                ]);
                Ve::where('ma_don', $order->ma_don)
                    ->where('trang_thai', 'Đang giữ')
                    ->update(['thoi_gian_giu_cho' => $extendedDeadline]);

                if (! GiaoDichThanhToan::where('ma_don', $order->ma_don)->where('trang_thai', 'Chờ xác nhận')->exists()) {
                    $this->orderRepo->recordPaymentTransaction([
                        'ma_giao_dich' => 'GD-WAIT-'.random_int(10000, 99999),
                        'ma_don' => $order->ma_don,
                        'loai_giao_dich' => 'Thanh toán',
                        'phuong_thuc' => $order->phuong_thuc ?? 'Cổng thử nghiệm',
                        'so_tien' => $expectedAmount,
                        'thoi_gian' => $now,
                        'ma_tham_chieu' => $ref.'-WAIT',
                        'ly_do' => $msg,
                        'trang_thai' => 'Chờ xác nhận',
                    ]);
                }

                return [
                    'ok' => true,
                    'alreadyPaid' => false,
                    'latePayment' => false,
                    'status' => 'PENDING_GATEWAY',
                    'message' => $msg,
                    'order' => $order->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe']),
                ];
            }

            if ($normStatus === 'FAILED') {
                $msg = $reason ?: 'Giao dịch bị ngân hàng hoặc cổng thử nghiệm từ chối.';
                $order->update([
                    'ma_tra_cuu_cong' => $ref,
                    'trang_thai' => DonHang::STATUS_PENDING,
                    'trang_thai_cong' => 'FAILED',
                    'ly_do_cong' => $msg,
                ]);
                $this->orderRepo->recordPaymentTransaction([
                    'ma_giao_dich' => 'GD-FAIL-'.random_int(10000, 99999),
                    'ma_don' => $order->ma_don,
                    'loai_giao_dich' => 'Thanh toán',
                    'phuong_thuc' => $order->phuong_thuc ?? 'Cổng thử nghiệm',
                    'so_tien' => $expectedAmount,
                    'thoi_gian' => $now,
                    'ma_tham_chieu' => $ref.'-FAIL-'.random_int(10, 99),
                    'ly_do' => $msg,
                    'trang_thai' => 'Thất bại',
                ]);

                return [
                    'ok' => false,
                    'alreadyPaid' => false,
                    'latePayment' => false,
                    'status' => 'FAILED',
                    'message' => $msg,
                    'order' => $order->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe']),
                ];
            }

            // PAID: Chốt đơn & phát vé QR từng ghế nguyên tử (TT02, VE01)
            $seatCodes = $order->ves
                ->filter(fn (Ve $v) => in_array($v->trang_thai, ['Đang giữ', 'Đã bán'], true))
                ->map(fn (Ve $v) => $v->ghe ? $v->ghe->hang_ghe.$v->ghe->so_thu_tu : null)
                ->filter()
                ->values()
                ->all();
            if (count($seatCodes) === 0 && $order->ghe_tom_tat) {
                $seatCodes = array_values(array_filter(array_map('trim', explode(',', $order->ghe_tom_tat))));
            }

            $combos = [];
            foreach ($order->chiTietCombos as $line) {
                $combos[$line->ma_combo] = (int) $line->so_luong;
            }

            $order->update([
                'ma_tra_cuu_cong' => $ref,
                'trang_thai_cong' => 'PAID',
                'ly_do_cong' => null,
            ]);

            try {
                $completed = $this->bookingService->completeOrder([
                    'ma_suat' => $order->ma_suat,
                    'ma_kh' => $order->ma_kh,
                    'hold_order_id' => $order->ma_don,
                    'seats' => $seatCodes,
                    'combo_quantities' => $combos,
                    'voucher_code' => $order->ma_voucher ?? '',
                    'payment_method' => $order->phuong_thuc ?? 'Cổng thử nghiệm',
                    'payment_reference' => $ref,
                    'skip_email' => true,
                    'is_pos' => false,
                ]);
            } catch (SeatConflictException|RuntimeException $e) {
                return $this->markSandboxLatePaymentNeedsRefund(
                    $order,
                    $gatewayAmount,
                    $ref,
                    $now,
                    'Đã nhận tiền từ cổng nhưng không thể xuất vé ('.$e->getMessage().'). Đơn được chuyển sang trạng thái Cần hoàn tiền.'
                );
            }

            // Dọn bản ghi 'Chờ xác nhận' nếu có từ bước trước khi đối soát thành công
            GiaoDichThanhToan::where('ma_don', $completed->ma_don)
                ->where('trang_thai', 'Chờ xác nhận')
                ->update(['trang_thai' => 'Đã đối soát']);
            GiaoDich::where('ma_don', $completed->ma_don)
                ->where('trang_thai', 'Chờ xác nhận')
                ->update(['trang_thai' => 'Đã đối soát']);

            return [
                'ok' => true,
                'alreadyPaid' => false,
                'latePayment' => false,
                'status' => 'PAID',
                'message' => "Thanh toán thành công! Đã xuất vé điện tử {$completed->ma_ve_hien_thi}.",
                'order' => $completed,
            ];
        }, 3);

        // Gửi email xác nhận ngoài transaction để lỗi thư không làm hỏng đơn/vé (VE02)
        if ($result['status'] === 'PAID' && empty($result['alreadyPaid']) && $result['order'] instanceof DonHang) {
            try {
                $this->bookingService->sendConfirmationEmail($result['order']);
                $result['order'] = $result['order']->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets']);
            } catch (Throwable) {
                // BookingService::sendConfirmationEmail đã ghi nhận email_gui_trang_thai = Gửi lỗi
            }
        }

        return $result;
    }

    /**
     * Ghi nhận thanh toán trễ (quá hạn giữ ghế / ghế đã bán cho người khác) cho cổng Sandbox -> Cần hoàn tiền.
     *
     * @return array{ok: bool, alreadyPaid: bool, latePayment: bool, status: string, message: string, order: DonHang}
     */
    private function markSandboxLatePaymentNeedsRefund(
        DonHang $order,
        int $paidAmount,
        string $reference,
        Carbon $now,
        string $reason
    ): array {
        $trackingCode = $order->ma_yeu_cau ?: ('HT-LATE-'.strtoupper(substr(md5($order->ma_don.'|late'), 0, 6)));

        $order->update([
            'ma_tra_cuu_cong' => $reference,
            'trang_thai' => DonHang::STATUS_NEEDS_REFUND,
            'trang_thai_cong' => 'LATE_PAID_NEED_REFUND',
            'ly_do_cong' => mb_substr($reason, 0, 255),
            'ly_do_hoan_tien' => mb_substr($reason, 0, 255),
            'so_tien_can_hoan' => $paidAmount,
            'han_giu_cho' => null,
            'ma_yeu_cau' => $trackingCode,
            'yeu_cau_ho_tro' => 'Thanh toán trễ sau khi quá hạn giữ ghế — cần hoàn tiền '.CgvFormat::vnd($paidAmount),
            'trang_thai_ho_tro' => 'Cần hoàn tiền',
            'thoi_gian_ho_tro' => $order->thoi_gian_ho_tro ?? $now,
        ]);

        $txRef = $reference.'-LATE';
        if (! GiaoDichThanhToan::where('ma_tham_chieu', $txRef)->exists()) {
            $this->orderRepo->recordPaymentTransaction([
                'ma_giao_dich' => 'LP-'.$now->format('Ymd').'-'.random_int(1000, 9999),
                'ma_don' => $order->ma_don,
                'so_ghe' => $order->ghe_tom_tat,
                'pham_vi_hoan' => GiaoDich::SCOPE_LATE_PAYMENT,
                'loai_giao_dich' => GiaoDich::TYPE_LATE_PAYMENT,
                'phuong_thuc' => $order->phuong_thuc ?? 'Cổng thử nghiệm',
                'so_tien' => $paidAmount,
                'thoi_gian' => $now,
                'ma_tham_chieu' => $txRef,
                'ly_do' => mb_substr($reason, 0, 255),
                'trang_thai' => 'Thành công',
            ]);
        }

        return [
            'ok' => false,
            'alreadyPaid' => false,
            'latePayment' => true,
            'status' => 'LATE_PAYMENT_REFUND_REQUIRED',
            'message' => $reason,
            'order' => $order->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets']),
        ];
    }

    /**
     * Đối soát đơn đang chờ xác nhận cổng trước khi quyết định xuất vé hoặc cho nhả ghế (TT03).
     *
     * @return array{ok: bool, status: string, message: string, order: DonHang}
     */
    public function reconcilePendingOrder(string $orderId, string $gatewayTruth = 'PAID'): array
    {
        $order = DonHang::findOrFail($orderId);
        $truth = strtoupper(trim($gatewayTruth));

        if ($order->trang_thai === DonHang::STATUS_PAID) {
            return [
                'ok' => true,
                'status' => 'PAID',
                'message' => 'Đơn đã được đối soát thành công và xuất vé.',
                'order' => $order->fresh(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets']),
            ];
        }

        if ($truth === 'PAID') {
            $ref = $order->ma_tra_cuu_cong ?: 'CGVSB-RECON-'.random_int(100, 999);
            $sig = $this->buildSignature($order->ma_don, (int) $order->tong_thanh_toan, 'PAID', $ref);

            return $this->processGatewayCallback(
                $order->ma_don,
                'PAID',
                (int) $order->tong_thanh_toan,
                $ref,
                $sig,
                null,
                true
            );
        }

        // Ngân hàng xác nhận chưa trừ tiền / thất bại -> chuyển về FAILED để cho phép nhả ghế hoặc thanh toán lại
        return $this->processGatewayCallback(
            $order->ma_don,
            'FAILED',
            (int) $order->tong_thanh_toan,
            $order->ma_tra_cuu_cong,
            null,
            'Đối soát cổng xác nhận chưa thu tiền thành công. Bạn có thể thử thanh toán lại hoặc trả ghế.',
            false
        );
    }
}
