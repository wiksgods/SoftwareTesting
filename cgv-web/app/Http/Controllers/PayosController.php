<?php

namespace App\Http\Controllers;

use App\Models\Ve;
use App\Repositories\BangGiaKhuyenMaiRepository;
use App\Repositories\DonHangVeRepository;
use App\Repositories\KhachHangRepository;
use App\Repositories\SuatChieuRepository;
use App\Services\BookingService;
use App\Services\PayosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Tầng giao tiếp / điều phối (PL / Controller): Cổng thanh toán VietQR payOS.
 */
class PayosController extends Controller
{
    public function __construct(
        private PayosService $payosService,
        private BookingService $bookingService,
        private SuatChieuRepository $showtimeRepo,
        private KhachHangRepository $customerRepo,
        private BangGiaKhuyenMaiRepository $pricingRepo,
        private DonHangVeRepository $orderRepo,
    ) {}

    public function createPaymentLink(Request $request): JsonResponse
    {
        try {
            $flow = (string) $request->input('flow', 'booking');

            if ($flow === 'concessions') {
                $combos = $this->pricingRepo->allCombos()->keyBy('ma_combo');
                $comboQuantities = $request->input('combo_quantities', []);
                $total = 0;
                $items = [];
                foreach ($comboQuantities as $id => $qty) {
                    $qty = max(0, (int) $qty);
                    if ($qty > 0 && isset($combos[$id])) {
                        $sub = (int) $combos[$id]->don_gia * $qty;
                        $total += $sub;
                        $items[] = [
                            'name' => $combos[$id]->ten_combo,
                            'quantity' => $qty,
                            'price' => (int) $combos[$id]->don_gia,
                        ];
                    }
                }
                if ($total <= 0) {
                    return response()->json(['ok' => false, 'message' => 'Vui lòng chọn ít nhất 1 combo trước khi tạo mã VietQR.'], 422);
                }

                $res = $this->payosService->createPaymentLink([
                    'amount' => $total,
                    'items' => $items,
                ]);
                if (! empty($res['ok']) && ! empty($res['data'])) {
                    $this->payosService->rememberPendingContext($res['data']['orderCode'], [
                        'flow' => 'concessions',
                        'combo_quantities' => $comboQuantities,
                        'payment_method' => (string) $request->input('payment_method', 'QR / Ví điện tử'),
                        'ma_nv' => session('auth_staff_id', 'NV01'),
                        'amount' => $total,
                        'payos' => collect($res['data'])->except('qrSvg')->all(),
                    ]);
                }

                return response()->json($res, ($res['ok'] ?? false) ? 200 : 422);
            }

            if ($flow === 'pos') {
                $showtimeId = (string) $request->input('ma_suat', 'SC-101');
                $showtime = $this->showtimeRepo->findDetailed($showtimeId);
                $seats = is_array($request->input('seats'))
                    ? $request->input('seats')
                    : array_filter(explode(',', (string) $request->input('seats', '')));
                $comboQuantities = $request->input('combo_quantities', []);
                $voucherCode = (string) $request->input('voucher_code', '');
                $memberPhone = $request->input('member_phone');
                $customer = $memberPhone ? $this->customerRepo->findByPhoneOrEmail($memberPhone) : null;

                $summary = $this->bookingService->calculateSummary(
                    $showtime,
                    $seats,
                    $comboQuantities,
                    $voucherCode,
                    false,
                    $customer
                );

                if (count($summary['seats']) === 0) {
                    return response()->json(['ok' => false, 'message' => 'Vui lòng chọn ít nhất 1 ghế trước khi tạo mã VietQR.'], 422);
                }

                $res = $this->payosService->createPaymentLink([
                    'amount' => $summary['totalPayable'],
                    'items' => [
                        [
                            'name' => 'Ve quầy '.$showtime->ma_suat.' ('.implode(',', $summary['seats']).')',
                            'quantity' => count($summary['seats']),
                            'price' => $summary['totalPayable'],
                        ],
                    ],
                ]);

                if (! empty($res['ok']) && ! empty($res['data'])) {
                    $this->payosService->rememberPendingContext($res['data']['orderCode'], [
                        'flow' => 'pos',
                        'ma_suat' => $showtime->ma_suat,
                        'ma_nv' => session('auth_staff_id', 'NV01'),
                        'member_phone' => $memberPhone,
                        'seats' => $summary['seats'],
                        'combo_quantities' => $comboQuantities,
                        'voucher_code' => $voucherCode,
                        'redeem_points' => false,
                        'payment_method' => (string) $request->input('payment_method', 'QR / Ví điện tử'),
                        'is_pos' => true,
                        'amount' => $summary['totalPayable'],
                        'payos' => collect($res['data'])->except('qrSvg')->all(),
                    ]);
                }

                return response()->json($res, ($res['ok'] ?? false) ? 200 : 422);
            }

            // Default: online booking checkout draft
            $draft = session('booking_draft', [
                'showtimeId' => (string) $request->input('showtime_id', 'SC-101'),
                'selectedSeats' => [],
                'comboQuantities' => [],
                'voucherCode' => '',
                'redeemPoints' => false,
                'paymentMethod' => 'VietQR / Ngân hàng (payOS)',
            ]);

            $showtimeId = (string) $request->input('showtime_id', $draft['showtimeId'] ?? 'SC-101');
            $showtime = $this->showtimeRepo->findDetailed($showtimeId);
            if ($reason = $showtime->bookingBlockReason()) {
                return response()->json(['ok' => false, 'closed' => true, 'message' => $reason], 422);
            }

            $customerId = session('auth_customer_id');
            $activeHold = $this->bookingService->findActiveHold(
                session('active_hold_order_id') ?: ($draft['holdOrderId'] ?? null),
                $showtime->ma_suat,
                $customerId,
                session('booking_hold_token') ?: null
            );
            if ($activeHold) {
                $draft['holdOrderId'] = $activeHold->ma_don;
                $draft['showtimeId'] = $showtime->ma_suat;
                session(['active_hold_order_id' => $activeHold->ma_don]);
                if (empty($draft['selectedSeats'])) {
                    $heldSeats = Ve::with('ghe')
                        ->where('ma_suat', $showtime->ma_suat)
                        ->where('ma_don', $activeHold->ma_don)
                        ->where('trang_thai', 'Đang giữ')
                        ->get()
                        ->map(fn ($v) => $v->ghe ? $v->ghe->hang_ghe.$v->ghe->so_thu_tu : null)
                        ->filter()
                        ->values()
                        ->all();
                    if (count($heldSeats) > 0) {
                        $draft['selectedSeats'] = $heldSeats;
                    }
                }
                session(['booking_draft' => $draft]);
            }

            $customer = $this->customerRepo->findCustomerWithCard($customerId);
            $summary = $this->bookingService->calculateSummary(
                $showtime,
                $draft['selectedSeats'] ?? [],
                $draft['comboQuantities'] ?? [],
                $draft['voucherCode'] ?? '',
                (bool) ($draft['redeemPoints'] ?? false),
                $customer
            );

            if (count($summary['seats']) === 0) {
                return response()->json(['ok' => false, 'message' => 'Vui lòng chọn ít nhất 1 ghế trước khi tạo mã VietQR.'], 422);
            }

            $res = $this->payosService->getOrCreateForBookingDraft(
                $showtime->ma_suat,
                $draft,
                $summary,
                $customerId ?: 'KH01',
                $request->boolean('force_new', true)
            );

            return response()->json($res, ($res['ok'] ?? false) ? 200 : 422);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function status(string $orderCode): JsonResponse
    {
        $existing = $this->orderRepo->findOrderByPaymentReference('PAYOS-'.$orderCode);
        if ($existing) {
            $context = $this->payosService->getPendingContext($orderCode);
            $flow = $context['flow'] ?? 'booking';

            if ($flow === 'booking') {
                session()->forget(['booking_draft', 'active_hold_order_id']);
            }
            if ((string) session('payos_pending_order.orderCode') === (string) $orderCode) {
                session()->forget('payos_pending_order');
            }

            if ($existing->needsRefund() || $existing->trang_thai_cong === 'AUTO_REFUNDED') {
                $msg = $existing->isFullyRefunded()
                    ? 'Thanh toán đến sau khi hết hạn giữ ghế. Hệ thống đã tự động hoàn tiền cho đơn '.$existing->ma_don.'.'
                    : 'Thanh toán đến sau khi hết hạn giữ ghế (ghế đã bị hủy). Đơn '.$existing->ma_don.' đã được ghi nhận Cần hoàn tiền.';
                session()->flash('toast_warning', $msg);

                return response()->json([
                    'ok' => true,
                    'paid' => true,
                    'latePayment' => true,
                    'status' => $existing->isFullyRefunded() ? 'AUTO_REFUNDED' : 'LATE_PAID_NEED_REFUND',
                    'orderId' => $existing->ma_don,
                    'message' => $msg,
                    'redirectUrl' => route('gateway.result', $existing->ma_don),
                ]);
            }

            session()->flash('toast_success', 'Thanh toán VietQR payOS thành công! Mã đơn '.$existing->ma_don.'.');
            if ($flow === 'concessions') {
                session()->flash('last_fb_order', $existing->ma_don);
            }
            if ($flow === 'booking') {
                session()->flash('active_modal', 'payment-success');
            }

            return response()->json([
                'ok' => true,
                'paid' => true,
                'status' => 'PAID',
                'orderId' => $existing->ma_don,
                'redirectUrl' => $this->redirectUrlForFlow($flow, $existing->ma_don, $existing->ma_suat),
            ]);
        }

        $res = $this->payosService->getPaymentStatus($orderCode);
        if (! ($res['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'paid' => false,
                'message' => $res['message'] ?? 'Không kiểm tra được payOS.',
            ]);
        }

        $status = strtoupper((string) ($res['data']['status'] ?? 'PENDING'));
        if ($status === 'PAID') {
            try {
                $context = $this->payosService->getPendingContext($orderCode);
                $flow = $context['flow'] ?? 'booking';
                $meta = $this->payosService->extractPaymentMeta($res['data'] ?? []);
                $don = $this->payosService->finalizePaidOrder($orderCode, $meta);

                if ($don && ($don->needsRefund() || $don->trang_thai_cong === 'AUTO_REFUNDED')) {
                    $msg = $don->isFullyRefunded()
                        ? 'Thanh toán đến sau khi hết hạn giữ ghế. Hệ thống đã tự động hoàn tiền cho đơn '.$don->ma_don.'.'
                        : 'Thanh toán đến sau khi hết hạn giữ ghế (ghế đã bị hủy). Đơn '.$don->ma_don.' đã được chuyển sang Cần hoàn tiền.';
                    session()->flash('toast_warning', $msg);

                    return response()->json([
                        'ok' => true,
                        'paid' => true,
                        'latePayment' => true,
                        'status' => $don->isFullyRefunded() ? 'AUTO_REFUNDED' : 'LATE_PAID_NEED_REFUND',
                        'orderId' => $don->ma_don,
                        'message' => $msg,
                        'redirectUrl' => route('gateway.result', $don->ma_don),
                    ]);
                }

                if ($don) {
                    session()->flash('toast_success', 'Thanh toán VietQR payOS thành công! Mã đơn '.$don->ma_don.'.');
                    if ($flow === 'concessions') {
                        session()->flash('last_fb_order', $don->ma_don);
                    }
                    if ($flow === 'booking') {
                        session()->flash('active_modal', 'payment-success');
                    }
                }

                return response()->json([
                    'ok' => true,
                    'paid' => true,
                    'status' => 'PAID',
                    'orderId' => $don?->ma_don,
                    'redirectUrl' => $this->redirectUrlForFlow($flow, $don?->ma_don, $don?->ma_suat),
                ]);
            } catch (Throwable $e) {
                return response()->json([
                    'ok' => false,
                    'paid' => false,
                    'status' => 'ERROR',
                    'message' => $e->getMessage(),
                ], 422);
            }
        }

        if (in_array($status, ['CANCELLED', 'EXPIRED'], true)) {
            if ((string) session('payos_pending_order.orderCode') === (string) $orderCode) {
                session()->forget('payos_pending_order');
            }

            return response()->json([
                'ok' => true,
                'paid' => false,
                'status' => $status,
                'message' => 'Mã VietQR đã hết hạn hoặc bị hủy. Vui lòng bấm "Tạo lại mã QR".',
            ]);
        }

        return response()->json([
            'ok' => true,
            'paid' => false,
            'status' => $status,
        ]);
    }

    public function handleReturn(Request $request): RedirectResponse
    {
        $orderCode = (string) $request->query('orderCode', '');
        if ($orderCode === '') {
            return redirect()->route('home')->with('toast_warning', 'Không tìm thấy mã đơn payOS.');
        }

        $context = $this->payosService->getPendingContext($orderCode);
        $flow = $context['flow'] ?? 'booking';

        $res = $this->payosService->getPaymentStatus($orderCode);
        $status = strtoupper((string) ($res['data']['status'] ?? $request->query('status', '')));

        if (($res['ok'] ?? false) && $status === 'PAID') {
            try {
                $meta = $this->payosService->extractPaymentMeta($res['data'] ?? []);
                $don = $this->payosService->finalizePaidOrder($orderCode, $meta);
                if ($flow === 'booking') {
                    session()->forget(['booking_draft', 'active_hold_order_id']);
                }
                if ((string) session('payos_pending_order.orderCode') === (string) $orderCode) {
                    session()->forget('payos_pending_order');
                }
                if ($don && ($don->needsRefund() || $don->trang_thai_cong === 'AUTO_REFUNDED')) {
                    $msg = $don->isFullyRefunded()
                        ? 'Thanh toán đến sau khi quá hạn giữ ghế. Hệ thống đã tự động hoàn tiền cho đơn '.$don->ma_don.'.'
                        : 'Thanh toán đến sau khi quá hạn giữ ghế — đơn '.$don->ma_don.' đã được chuyển sang trạng thái Cần hoàn tiền.';

                    return redirect()->route('gateway.result', $don->ma_don)
                        ->with('toast_warning', $msg);
                }
                $url = $this->redirectUrlForFlow($flow, $don?->ma_don, $don?->ma_suat);

                return redirect($url)
                    ->with('toast_success', 'Thanh toán VietQR payOS thành công! Mã đơn '.$don?->ma_don.'.')
                    ->with('active_modal', $flow === 'booking' ? 'payment-success' : null);
            } catch (Throwable $e) {
                return redirect()->route('home')->with('toast_error', $e->getMessage());
            }
        }

        $showtimeId = $context['ma_suat'] ?? 'SC-101';
        if ($flow === 'pos') {
            return redirect()->route('ops.pos', ['showtime' => $showtimeId])->with('toast_warning', 'Giao dịch payOS chưa hoàn tất.');
        }
        if ($flow === 'concessions') {
            return redirect()->route('ops.concessions')->with('toast_warning', 'Giao dịch payOS chưa hoàn tất.');
        }

        return redirect()->route('booking.payment', $showtimeId)->with('toast_warning', 'Giao dịch payOS chưa hoàn tất thanh toán.');
    }

    public function handleCancel(Request $request): RedirectResponse
    {
        $orderCode = (string) $request->query('orderCode', '');
        $context = $orderCode !== '' ? $this->payosService->getPendingContext($orderCode) : session('payos_pending_order');
        $flow = $context['flow'] ?? 'booking';
        $showtimeId = $context['ma_suat'] ?? 'SC-101';

        if ($flow === 'pos') {
            return redirect()->route('ops.pos', ['showtime' => $showtimeId])->with('toast_warning', 'Đã hủy phiên thanh toán VietQR.');
        }
        if ($flow === 'concessions') {
            return redirect()->route('ops.concessions')->with('toast_warning', 'Đã hủy phiên thanh toán VietQR.');
        }

        return redirect()->route('booking.payment', $showtimeId)->with('toast_warning', 'Bạn đã hủy thanh toán qua payOS.');
    }

    public function webhook(Request $request): JsonResponse
    {
        $payload = $request->all();
        if (! $this->payosService->verifyWebhookSignature($payload)) {
            return response()->json(['success' => false, 'error' => 1, 'message' => 'Invalid signature'], 400);
        }

        if ($this->payosService->isVerificationWebhook($payload)) {
            return response()->json([
                'success' => true,
                'error' => 0,
                'message' => 'Webhook verified',
            ]);
        }

        $orderCode = $payload['data']['orderCode'] ?? null;
        $code = (string) ($payload['code'] ?? '');
        if ($orderCode && ($code === '00' || ! empty($payload['success']))) {
            $orderCodeStr = (string) $orderCode;

            if (! $this->payosService->hasTrackedOrder($orderCodeStr)) {
                return response()->json([
                    'success' => true,
                    'error' => 0,
                    'ignored' => true,
                    'message' => 'Webhook acknowledged (no matching pending order)',
                ]);
            }

            try {
                $meta = $this->payosService->extractPaymentMeta($payload);
                $don = $this->payosService->finalizePaidOrder($orderCodeStr, $meta);
                $isLate = $don && ($don->needsRefund() || $don->trang_thai_cong === 'AUTO_REFUNDED');

                return response()->json([
                    'success' => true,
                    'error' => 0,
                    'latePayment' => $isLate,
                    'orderStatus' => $don?->trang_thai,
                    'message' => $isLate
                        ? 'Webhook processed (late payment flagged for refund)'
                        : 'Webhook processed',
                    'orderId' => $don?->ma_don,
                ]);
            } catch (Throwable $e) {
                return response()->json(['success' => false, 'error' => 1, 'message' => $e->getMessage()], 422);
            }
        }

        return response()->json(['success' => true, 'error' => 0, 'message' => 'Ignored']);
    }

    private function redirectUrlForFlow(string $flow, ?string $orderId, ?string $showtimeId): string
    {
        return match ($flow) {
            'pos' => route('ops.pos', ['showtime' => $showtimeId ?? 'SC-101']),
            'concessions' => route('ops.concessions'),
            default => route('tickets.index', $orderId ? ['ticket' => $orderId] : []),
        };
    }
}
