<?php

namespace App\Http\Controllers;

use App\Exceptions\SeatConflictException;
use App\Models\DonHang;
use App\Services\BookingService;
use App\Services\SandboxGatewayService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Tầng giao tiếp / điều phối (PL / Controller): Cổng thanh toán thử nghiệm (TT01-TT03).
 */
class GatewayController extends Controller
{
    public function __construct(
        private BookingService $bookingService,
        private SandboxGatewayService $gatewayService,
    ) {}

    private function ensureOwnedCustomerOrder(string $maDon): DonHang
    {
        $customerId = (string) session('auth_customer_id', '');
        $order = DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'chiTietCombos.combo', 'giaoDichs'])
            ->findOrFail($maDon);

        if ($order->ma_kh && $customerId !== '' && $order->ma_kh !== $customerId) {
            abort(403, 'Bạn không có quyền truy cập đơn hàng của tài khoản khác.');
        }

        return $order;
    }

    /**
     * Khởi tạo phiên thanh toán qua cổng thử nghiệm sandbox và chuyển hướng tới trang cổng (TT01).
     */
    public function startGateway(Request $request, string $showtimeId): RedirectResponse
    {
        $customerId = (string) session('auth_customer_id', '');
        $draft = session('booking_draft', []);
        $paymentMethod = (string) $request->input('payment_method', $draft['paymentMethod'] ?? 'VietQR / Ngân hàng (payOS)');
        $voucherCode = strtoupper(trim((string) $request->input('voucher_code', $draft['voucherCode'] ?? '')));
        $redeemPoints = $request->has('redeem_points')
            ? $request->boolean('redeem_points')
            : (bool) ($draft['redeemPoints'] ?? false);

        $holdOrderId = (string) (session('active_hold_order_id') ?: ($draft['holdOrderId'] ?? ''));
        $holdToken = (string) session('booking_hold_token', '');
        if ($holdToken === '') {
            $holdToken = Str::random(32);
            session(['booking_hold_token' => $holdToken]);
        }

        $seats = $request->filled('seats')
            ? array_filter(explode(',', (string) $request->input('seats')))
            : ($draft['selectedSeats'] ?? []);

        try {
            $activeHold = $holdOrderId !== ''
                ? $this->bookingService->findActiveHold($holdOrderId, $showtimeId, $customerId, $holdToken)
                : null;

            if (! $activeHold) {
                $res = $this->bookingService->holdOrUpdateOrder([
                    'ma_suat' => $showtimeId,
                    'ma_kh' => $customerId,
                    'hold_token' => $holdToken,
                    'hold_order_id' => $holdOrderId ?: null,
                    'seats' => $seats,
                    'combo_quantities' => $request->input('combo_quantities', $draft['comboQuantities'] ?? []),
                    'voucher_code' => $voucherCode,
                    'redeem_points' => $redeemPoints,
                    'payment_method' => $paymentMethod,
                ]);
                $activeHold = $res['order'];
            } else {
                // Cập nhật phương thức nếu người dùng vừa đổi ở checkout mà vẫn giữ 1 đơn duy nhất
                $res = $this->bookingService->holdOrUpdateOrder([
                    'ma_suat' => $showtimeId,
                    'ma_kh' => $customerId,
                    'hold_token' => $holdToken,
                    'hold_order_id' => $activeHold->ma_don,
                    'seats' => $seats ?: $activeHold->ves->map(fn ($v) => $v->ghe?->hang_ghe.$v->ghe?->so_thu_tu)->filter()->values()->all(),
                    'combo_quantities' => $request->input('combo_quantities', $draft['comboQuantities'] ?? []),
                    'voucher_code' => $voucherCode,
                    'redeem_points' => $redeemPoints,
                    'payment_method' => $paymentMethod,
                ]);
                $activeHold = $res['order'];
            }

            $draft['showtimeId'] = $showtimeId;
            $draft['holdOrderId'] = $activeHold->ma_don;
            $draft['paymentMethod'] = $paymentMethod;
            $draft['voucherCode'] = $voucherCode;
            $draft['redeemPoints'] = $redeemPoints;
            session([
                'active_hold_order_id' => $activeHold->ma_don,
                'booking_draft' => $draft,
            ]);

            $init = $this->gatewayService->initiateCheckout($activeHold, $paymentMethod);

            return redirect($init['gatewayUrl']);
        } catch (SeatConflictException $e) {
            return redirect()->route('booking.seats', $showtimeId)->with('toast_error', $e->getMessage());
        } catch (Throwable $e) {
            return redirect()->route('booking.seats', $showtimeId)->with('toast_error', $e->getMessage());
        }
    }

    public function showSandbox(string $maDon): View|RedirectResponse
    {
        $order = $this->ensureOwnedCustomerOrder($maDon);
        if ($order->trang_thai === 'Đã thanh toán') {
            return redirect()->route('gateway.result', $order->ma_don);
        }

        $this->bookingService->releaseExpiredHolds($order->ma_suat);
        $order->refresh();

        if (in_array($order->trang_thai, ['Hết hạn', 'Đã hủy'], true)) {
            return redirect()->route('booking.seats', $order->ma_suat ?? 'SC-101')
                ->with('toast_error', 'Đã hết thời gian giữ ghế. Vui lòng chọn lại ghế.');
        }

        $amount = (int) $order->tong_thanh_toan;
        $ref = $order->ma_tra_cuu_cong ?: ('CGVSB-'.substr($order->ma_don, -6));
        $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
        $remainingSeconds = $order->han_giu_cho ? max(0, $nowVn->diffInSeconds($order->han_giu_cho, false)) : 600;

        return view('customer.gateway-sandbox', [
            'order' => $order,
            'reference' => $ref,
            'amount' => $amount,
            'remainingSeconds' => $remainingSeconds,
            'holdExpiresAtIso' => $order->han_giu_cho?->copy()->timezone('Asia/Ho_Chi_Minh')->toIso8601String(),
            'sigPaid' => $this->gatewayService->buildSignature($order->ma_don, $amount, 'PAID', $ref),
            'sigPending' => $this->gatewayService->buildSignature($order->ma_don, $amount, 'PENDING_GATEWAY', $ref),
            'sigFailed' => $this->gatewayService->buildSignature($order->ma_don, $amount, 'FAILED', $ref),
            'navActive' => 'schedule',
        ]);
    }

    public function confirmSandbox(Request $request, string $maDon): RedirectResponse
    {
        $order = $this->ensureOwnedCustomerOrder($maDon);
        $status = (string) $request->input('status', 'PAID');
        $amount = (int) $request->input('amount', (int) $order->tong_thanh_toan);
        $reference = $request->input('reference', $order->ma_tra_cuu_cong);
        $signature = $request->input('signature');
        $reason = $request->input('reason');

        $res = $this->gatewayService->processGatewayCallback(
            $order->ma_don,
            $status,
            $amount,
            $reference ? (string) $reference : null,
            $signature ? (string) $signature : null,
            $reason ? (string) $reason : null,
            $signature !== null
        );

        if ($res['status'] === 'PAID' || ! empty($res['latePayment'])) {
            session()->forget(['booking_draft', 'active_hold_order_id', 'payos_pending_order']);
        }

        $toastKind = $res['ok'] ? 'toast_success' : (! empty($res['latePayment']) ? 'toast_warning' : 'toast_error');

        return redirect()->route('gateway.result', $order->ma_don)
            ->with($toastKind, $res['message']);
    }

    public function cancelSandbox(string $maDon): RedirectResponse
    {
        $order = $this->ensureOwnedCustomerOrder($maDon);
        if ($order->trang_thai === 'Đã thanh toán') {
            return redirect()->route('tickets.index', ['ticket' => $order->ma_don]);
        }

        $this->gatewayService->cancelAtGateway($order);

        return redirect()->route('booking.payment', $order->ma_suat ?? 'SC-101')
            ->with('toast_warning', 'Bạn đã hủy thanh toán tại cổng. Đơn '.$order->ma_don.' vẫn được giữ — bạn có thể đổi phương thức hoặc hủy giữ ghế.');
    }

    public function reconcileSandbox(Request $request, string $maDon): RedirectResponse
    {
        $order = $this->ensureOwnedCustomerOrder($maDon);
        $truth = (string) $request->input('gateway_truth', 'PAID');
        $res = $this->gatewayService->reconcilePendingOrder($order->ma_don, $truth);

        if ($res['status'] === 'PAID') {
            session()->forget(['booking_draft', 'active_hold_order_id', 'payos_pending_order']);
        }

        return redirect()->route('gateway.result', $order->ma_don)
            ->with($res['ok'] ? 'toast_success' : 'toast_warning', $res['message']);
    }

    public function showResult(string $maDon): View
    {
        $order = $this->ensureOwnedCustomerOrder($maDon);

        $resultState = match (true) {
            in_array($order->trang_thai, [DonHang::STATUS_PAID, DonHang::STATUS_PARTIAL_REFUND], true) => 'success',
            $order->needsRefund() || $order->trang_thai_cong === 'AUTO_REFUNDED' || $order->trang_thai_cong === 'LATE_PAID_NEED_REFUND' => 'late_refund',
            $order->trang_thai === DonHang::STATUS_PENDING_GATEWAY || $order->trang_thai_cong === 'PENDING_GATEWAY' => 'pending',
            default => 'failed',
        };

        return view('customer.payment-result', [
            'order' => $order,
            'resultState' => $resultState,
            'navActive' => 'schedule',
        ]);
    }

    /**
     * Webhook/callback máy chủ cổng thử nghiệm: xác minh mã đơn + số tiền + chữ ký, xử lý idempotent (TT02).
     */
    public function webhook(Request $request): JsonResponse
    {
        $orderId = (string) $request->input('order_id', '');
        $status = (string) $request->input('status', 'PAID');
        $amount = (int) $request->input('amount', 0);
        $reference = (string) $request->input('reference', '');
        $signature = (string) $request->input('signature', '');
        $reason = $request->input('reason');

        if ($orderId === '' || $signature === '') {
            return response()->json(['ok' => false, 'message' => 'Thiếu mã đơn hoặc chữ ký xác thực.'], 400);
        }

        $expectedSig = $this->gatewayService->buildSignature($orderId, $amount, strtoupper(trim($status)), $reference);
        if (! hash_equals($expectedSig, $signature)) {
            return response()->json(['ok' => false, 'message' => 'Chữ ký cổng thanh toán không hợp lệ.'], 400);
        }

        try {
            $res = $this->gatewayService->processGatewayCallback(
                $orderId,
                $status,
                $amount,
                $reference,
                $signature,
                $reason ? (string) $reason : null,
                true
            );

            return response()->json([
                'ok' => $res['ok'],
                'status' => $res['status'],
                'alreadyPaid' => $res['alreadyPaid'] ?? false,
                'latePayment' => $res['latePayment'] ?? false,
                'orderId' => $res['order']->ma_don,
                'orderStatus' => $res['order']->trang_thai,
                'message' => $res['message'],
            ], ($res['ok'] || ! empty($res['latePayment'])) ? 200 : 422);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
