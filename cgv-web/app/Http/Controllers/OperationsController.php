<?php

namespace App\Http\Controllers;

use App\Models\DonHang;
use App\Repositories\BangGiaKhuyenMaiRepository;
use App\Repositories\DonHangVeRepository;
use App\Repositories\KhachHangRepository;
use App\Repositories\PhimRepository;
use App\Repositories\PhongGheRepository;
use App\Repositories\SuatChieuRepository;
use App\Services\BookingService;
use App\Services\InventoryService;
use App\Services\OperationsService;
use App\Services\PayosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Tầng giao tiếp / điều phối (PL / Controller): Vận hành tại rạp (02 VẬN HÀNH).
 */
class OperationsController extends Controller
{
    public function __construct(
        private PhimRepository $phimRepo,
        private SuatChieuRepository $showtimeRepo,
        private DonHangVeRepository $orderRepo,
        private KhachHangRepository $customerRepo,
        private BangGiaKhuyenMaiRepository $pricingRepo,
        private PhongGheRepository $roomRepo,
        private BookingService $bookingService,
        private OperationsService $opsService,
        private InventoryService $inventoryService,
        private PayosService $payosService,
    ) {}

    public function overview(): View
    {
        $metrics = $this->opsService->computeShiftMetrics();
        $activeCinemaId = (string) session('auth_cinema_id', \App\Models\ThamSo::strValue('ACTIVE_CINEMA_ID', 'RAP01'));
        $cinemas = $this->roomRepo->allCinemas();
        $activeCinema = $cinemas->firstWhere('ma_rap', $activeCinemaId)
            ?? $cinemas->firstWhere('ten_rap', (string) session('selected_cinema', ''))
            ?? $cinemas->first();
        $cinemaId = $activeCinema?->ma_rap ?? 'RAP01';
        $todayYmd = now('Asia/Ho_Chi_Minh')->toDateString();

        $cinemaRooms = $this->roomRepo->allRooms()->where('ma_rap', $cinemaId)->values();
        $allCinemaShows = $this->showtimeRepo->allWithRelations()
            ->filter(fn ($st) => $st->phongChieu?->ma_rap === $cinemaId)
            ->values();
        $todayShows = $allCinemaShows
            ->filter(fn ($st) => $st->ngay_chieu?->format('Y-m-d') === $todayYmd)
            ->values();

        $checkedInCount = (int) \App\Models\Ve::where('trang_thai', 'Đã sử dụng')
            ->whereHas('suatChieu.phongChieu', fn ($q) => $q->where('ma_rap', $cinemaId))
            ->count();
        $soldInCinemaCount = (int) \App\Models\Ve::whereIn('trang_thai', ['Đã bán', 'Đã sử dụng'])
            ->whereHas('suatChieu.phongChieu', fn ($q) => $q->where('ma_rap', $cinemaId))
            ->count();
        $checkedPercent = $soldInCinemaCount > 0 ? round(($checkedInCount / $soldInCinemaCount) * 100, 1) : 0.0;

        $liveRooms = $cinemaRooms->map(function ($room) use ($allCinemaShows, $todayYmd) {
            $roomShows = $allCinemaShows->where('ma_phong', $room->ma_phong)->values();
            $st = $roomShows->first(fn ($s) => $s->ngay_chieu?->format('Y-m-d') === $todayYmd && $s->isBookable())
                ?? $roomShows->first(fn ($s) => $s->isBookable())
                ?? $roomShows->sortByDesc('bat_dau')->first();

            $roomMaintenance = $room->trang_thai !== 'Hoạt động';
            if ($roomMaintenance || ! $st) {
                return [
                    'room' => "{$room->ma_phong} · {$room->dinh_dang_phong}",
                    'movie' => $roomMaintenance ? 'Đang bảo trì phòng' : 'Chưa xếp suất chiếu',
                    'time' => '—',
                    'sold' => "0 / {$room->so_ghe} · 0,0%",
                    'checked' => '0 / 0',
                    'status' => $roomMaintenance ? ($room->trang_thai ?: 'Bảo trì') : 'Trống lịch',
                    'ok' => ! $roomMaintenance,
                    'action' => $roomMaintenance ? 'Cấu hình phòng' : 'Xếp lịch chiếu',
                    'route' => $roomMaintenance ? 'admin.rooms' : 'admin.movies',
                ];
            }

            $totalSeats = max(1, (int) ($st->total_seats ?: $room->so_ghe));
            $soldSeats = (int) ($st->ves->whereIn('trang_thai', ['Đã bán', 'Đã sử dụng'])->count());
            $checkedSeats = (int) ($st->ves->where('trang_thai', 'Đã sử dụng')->count());
            $pctStr = str_replace('.', ',', number_format(min(100, ($soldSeats / $totalSeats) * 100), 1));
            $statusLabel = $st->isPast()
                ? 'Đã chiếu / Kết thúc'
                : ($st->isClosed()
                    ? 'Ngừng mở bán'
                    : ($st->isSoldOut() ? 'Đã hết ghế' : 'Đang mở bán'));

            return [
                'room' => "{$room->ma_phong} · {$st->baseFormatLabel()}",
                'movie' => ($st->phim?->ten_phim ?? 'Suất chiếu').' · '.($st->phim?->nhan_do_tuoi ?? 'P'),
                'time' => $st->bat_dau->format('H:i').' – '.$st->ket_thuc->format('H:i').' ('.$st->ngay_chieu->format('d/m').')',
                'sold' => "{$soldSeats} / {$totalSeats} · {$pctStr}%",
                'checked' => "{$checkedSeats} / {$soldSeats}",
                'status' => $statusLabel,
                'ok' => $st->isBookable(),
                'action' => 'Soát QR · POS',
                'route' => $st->isBookable() ? 'ops.pos' : 'ops.checkin',
            ];
        })->values();

        return view('ops.overview', [
            'metrics' => $metrics,
            'cinemaName' => $activeCinema?->ten_rap ?? 'CGV Cinemas',
            'todayDmy' => now('Asia/Ho_Chi_Minh')->format('d/m/Y'),
            'roomsCount' => $cinemaRooms->count(),
            'todayShowtimesCount' => $todayShows->count(),
            'activeShowsCount' => $allCinemaShows->filter->isBookable()->count(),
            'checkedInCount' => $checkedInCount,
            'soldInCinemaCount' => $soldInCinemaCount,
            'checkedPercent' => $checkedPercent,
            'liveRooms' => $liveRooms,
            'staffName' => session('auth_staff_name', 'Phạm Tuấn'),
            'staffSub' => session('auth_staff_sub', 'Quản lý rạp'),
        ]);
    }

    public function pos(Request $request): View
    {
        $search = (string) $request->input('q', '');
        $selectedDate = (string) $request->input('date', 'ALL');
        $cinemaFilter = (string) $request->input('cinema', 'ALL');
        $allShowtimes = $this->showtimeRepo->allWithRelations();

        $dateOptions = $allShowtimes
            ->map(fn ($st) => $st->ngay_chieu?->format('Y-m-d'))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $featuredShowtimes = $allShowtimes
            ->filter(function ($st) use ($search, $selectedDate, $cinemaFilter): bool {
                if (! $st->isBookable() && $st->ma_suat !== 'SC-101') {
                    return false;
                }
                if ($selectedDate !== '' && strtoupper($selectedDate) !== 'ALL') {
                    $normDate = $this->showtimeRepo->normalizeDateYmd($selectedDate);
                    if ($normDate && $st->ngay_chieu->format('Y-m-d') !== $normDate) {
                        return false;
                    }
                }
                if ($cinemaFilter !== 'ALL' && $st->phongChieu?->ma_rap !== $cinemaFilter && $st->phongChieu?->rapChieu?->ten_rap !== $cinemaFilter) {
                    return false;
                }
                if (trim($search) !== '') {
                    $needle = mb_strtolower(trim($search));
                    $hay = mb_strtolower(($st->phim?->ten_phim ?? '').' '.$st->ma_suat.' '.($st->phongChieu?->rapChieu?->ten_rap ?? ''));
                    if (! str_contains($hay, $needle)) {
                        return false;
                    }
                }

                return true;
            })
            ->values();

        $requestedShowtimeId = (string) $request->input('showtime', '');
        $activeShowtime = $this->showtimeRepo->findDetailed(
            $requestedShowtimeId !== ''
                ? $requestedShowtimeId
                : ($featuredShowtimes->firstWhere('ma_suat', 'SC-101')?->ma_suat ?? $featuredShowtimes->first()?->ma_suat ?? 'SC-101')
        );
        if (! $featuredShowtimes->contains('ma_suat', $activeShowtime->ma_suat)) {
            $featuredShowtimes->prepend($activeShowtime);
        }

        $this->bookingService->releaseExpiredHolds($activeShowtime->ma_suat);
        $tickets = $this->orderRepo->ticketsForShowtime($activeShowtime->ma_suat);

        $seatInventory = [];
        $seatPriceByType = [];
        foreach (['Thường', 'VIP', 'Sweetbox'] as $stType) {
            $seatPriceByType[$stType] = $this->pricingRepo->resolveSeatPriceForShowtime($stType, $activeShowtime);
        }
        foreach ($tickets as $ve) {
            if ($ve->ghe) {
                $code = $ve->ghe->hang_ghe.$ve->ghe->so_thu_tu;
                $seatType = $ve->ghe->loai_ghe;
                $seatInventory[$code] = [
                    'type' => $seatType,
                    'status' => $ve->trang_thai,
                    'roomMaintenance' => $ve->ghe->trang_thai === 'Bảo trì',
                    'price' => $seatPriceByType[$seatType] ?? (int) $activeShowtime->gia_co_ban,
                ];
            }
        }

        $combos = $this->pricingRepo->allCombos()->where('trang_thai', 'Đang bán')->values();
        $vouchers = $this->pricingRepo->filterVouchers(null, null, null, true);
        $members = $this->customerRepo->filterMembers(null, null);
        $lastPosOrderId = session('last_pos_order');
        $lastPosOrder = $lastPosOrderId
            ? DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'chiTietCombos.combo', 'nhanVien'])->find($lastPosOrderId)
            : null;
        $lastPosFbReceipt = $lastPosOrder && $lastPosOrder->chiTietCombos->isNotEmpty()
            ? $this->buildFbReceiptPayload($lastPosOrder)
            : null;

        return view('ops.pos', [
            'featuredShowtimes' => $featuredShowtimes->take(12),
            'activeShowtime' => $activeShowtime,
            'seatInventory' => $seatInventory,
            'seatPriceByType' => $seatPriceByType,
            'combos' => $combos,
            'vouchers' => $vouchers,
            'members' => $members,
            'cinemas' => $this->roomRepo->allCinemas(),
            'dateOptions' => $dateOptions,
            'cinemaFilter' => $cinemaFilter,
            'search' => $search,
            'selectedDate' => $selectedDate,
            'lastPosOrder' => $lastPosOrder,
            'lastPosFbReceipt' => $lastPosFbReceipt,
            'staffName' => session('auth_staff_name', 'Trần Hùng'),
            'staffSub' => session('auth_staff_sub', 'Ca tối · 14:00 – 22:00'),
        ]);
    }

    public function posQuote(Request $request): JsonResponse
    {
        try {
            $showtimeId = (string) $request->input('ma_suat', 'SC-101');
            $showtime = $this->showtimeRepo->findDetailed($showtimeId);
            $seats = is_array($request->input('seats'))
                ? $request->input('seats')
                : array_filter(explode(',', (string) $request->input('seats', '')));
            $comboQty = $request->input('combo_quantities', []);
            $voucherCode = (string) $request->input('voucher_code', '');
            $phone = trim((string) $request->input('member_phone', ''));
            $customer = $phone !== '' ? $this->customerRepo->findByPhoneOrEmail($phone) : null;

            $summary = $this->bookingService->calculateSummary(
                $showtime,
                $seats,
                is_array($comboQty) ? $comboQty : [],
                $voucherCode,
                false,
                $customer
            );

            return response()->json([
                'ok' => true,
                'summary' => [
                    'seats' => $summary['seats'],
                    'seatBreakdown' => $summary['seatBreakdown'],
                    'ticketSubtotal' => $summary['ticketSubtotal'],
                    'comboSubtotal' => $summary['comboSubtotal'],
                    'comboLines' => $summary['comboLines'],
                    'discount' => $summary['discount'],
                    'totalPayable' => $summary['totalPayable'],
                    'voucherError' => $summary['voucherError'],
                    'voucherMessage' => $summary['voucherMessage'],
                ],
            ]);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function submitPos(Request $request): RedirectResponse
    {
        try {
            $seats = array_filter(explode(',', (string) $request->input('seats', '')));
            $don = $this->bookingService->completeOrder([
                'ma_suat' => $request->input('ma_suat', 'SC-101'),
                'ma_nv' => session('auth_staff_id', 'NV01'),
                'member_phone' => $request->input('member_phone'),
                'seats' => $seats,
                'combo_quantities' => $request->input('combo_quantities', []),
                'voucher_code' => $request->input('voucher_code', ''),
                'payment_method' => $request->input('payment_method', 'Tiền mặt tại quầy'),
                'is_pos' => true,
            ]);

            return redirect()->route('ops.pos', ['showtime' => $don->ma_suat])
                ->with('last_pos_order', $don->ma_don)
                ->with('toast_success', "Đã xuất vé {$don->ma_ve_hien_thi} ({$don->ghe_tom_tat}) · ".\App\Support\CgvFormat::vnd($don->tong_thanh_toan));
        } catch (Throwable $e) {
            return back()->with('toast_error', $e->getMessage());
        }
    }

    public function concessions(Request $request): View
    {
        $search = (string) $request->input('q', '');
        $combos = $this->pricingRepo->allCombos($search)->where('trang_thai', 'Đang bán')->values();
        $lastFbOrderId = session('last_fb_order');
        $lastFbOrderModel = $lastFbOrderId
            ? DonHang::with(['chiTietCombos.combo', 'nhanVien', 'suatChieu.phim', 'suatChieu.phongChieu.rapChieu'])->find($lastFbOrderId)
            : null;
        $lastFbReceipt = $lastFbOrderModel ? $this->buildFbReceiptPayload($lastFbOrderModel) : null;

        return view('ops.concessions', [
            'combos' => $combos,
            'search' => $search,
            'lastFbOrder' => $lastFbOrderId,
            'lastFbOrderModel' => $lastFbOrderModel,
            'lastFbReceipt' => $lastFbReceipt,
            'inventory' => $this->inventoryService->summary(),
            'staffName' => session('auth_staff_name', 'Trần Hùng'),
            'staffSub' => session('auth_staff_sub', 'Ca tối · 14:00 – 22:00'),
        ]);
    }

    /**
     * Tạo payload phiếu in nhiệt F&B (khổ K80) từ đơn hàng đã thanh toán.
     *
     * @return array<string, mixed>
     */
    private function buildFbReceiptPayload(DonHang $order): array
    {
        $activeCinemaId = \App\Models\ThamSo::allAsMap()['ACTIVE_CINEMA_ID'] ?? 'RAP01';
        $cinemaName = $order->suatChieu?->phongChieu?->rapChieu?->ten_rap
            ?? $this->roomRepo->allCinemas()->firstWhere('ma_rap', $activeCinemaId)?->ten_rap
            ?? session('selected_cinema', 'CGV Hùng Vương Plaza');

        $pickupCode = $order->ma_fb_hien_thi ?: $order->ma_don;
        $items = $order->chiTietCombos->map(fn ($line) => [
            'name' => $line->combo?->ten_combo ?? $line->ma_combo,
            'qty' => (int) $line->so_luong,
            'unitPrice' => (int) $line->don_gia,
            'subtotal' => (int) $line->thanh_tien,
        ])->values()->all();

        $movieLine = null;
        if ($order->suatChieu) {
            $movieLine = trim(implode(' · ', array_filter([
                $order->suatChieu->phim?->ten_phim,
                $order->suatChieu->bat_dau?->format('H:i d/m'),
                $order->ghe_tom_tat ? 'Ghế '.$order->ghe_tom_tat : null,
            ])));
        }

        return [
            'paid' => $order->trang_thai === 'Đã thanh toán',
            'orderId' => $order->ma_don,
            'pickupCode' => $pickupCode,
            'cinemaName' => $cinemaName,
            'staffName' => $order->nhanVien?->ho_ten ?? session('auth_staff_name', 'Nhân viên quầy'),
            'createdAt' => ($order->thoi_gian_tao ?? now('Asia/Ho_Chi_Minh'))->copy()->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i'),
            'paymentMethod' => $order->phuong_thuc ?: 'Tiền mặt tại quầy F&B',
            'movieLine' => $movieLine,
            'items' => $items,
            'total' => (int) $order->tong_tien_combo,
            'qrSvg' => \App\Support\CgvFormat::qrSvg("CGV-FB|{$pickupCode}|{$order->ma_don}", 112, 1),
        ];
    }

    public function saveInventoryRecipe(Request $request): RedirectResponse
    {
        try {
            $this->inventoryService->saveRecipe(
                (string) $request->input('ma_combo'),
                (string) $request->input('ma_nl'),
                (int) $request->input('so_luong_can', 0)
            );

            return redirect()->route('ops.concessions')
                ->with('toast_success', 'Đã cập nhật định lượng nguyên liệu cho combo.');
        } catch (Throwable $e) {
            return back()->with('toast_error', $e->getMessage());
        }
    }

    public function stockInInventory(Request $request): RedirectResponse
    {
        try {
            $phieu = $this->inventoryService->recordStockIn(
                (string) $request->input('ma_nl'),
                (int) $request->input('so_luong', 0),
                session('auth_staff_id', 'NV01'),
                $request->input('ghi_chu')
            );

            return redirect()->route('ops.concessions')
                ->with('toast_success', "Đã nhập kho +{$phieu->so_luong} ({$phieu->ma_nl}).");
        } catch (Throwable $e) {
            return back()->with('toast_error', $e->getMessage());
        }
    }

    public function auditInventory(Request $request): RedirectResponse
    {
        try {
            $audit = $this->inventoryService->submitShiftAudit(
                (string) $request->input('ma_nl'),
                (int) $request->input('ton_thuc_te', 0),
                session('auth_staff_id', 'NV01'),
                (string) $request->input('ca_lam_viec', 'Ca tối'),
                $request->input('ghi_chu')
            );
            $diffLabel = $audit->chenh_lech === 0
                ? 'Khớp sổ (chênh lệch 0)'
                : 'Chênh lệch '.($audit->chenh_lech > 0 ? '+'.$audit->chenh_lech : $audit->chenh_lech);

            return redirect()->route('ops.concessions')
                ->with($audit->chenh_lech === 0 ? 'toast_success' : 'toast_warning', "Đã lập kiểm kê {$audit->ma_kiem_ke}: Tồn sổ {$audit->ton_so_cuoi_ca}, Thực tế {$audit->ton_thuc_te} ({$diffLabel}).");
        } catch (Throwable $e) {
            return back()->with('toast_error', $e->getMessage());
        }
    }

    public function submitConcessions(Request $request): RedirectResponse
    {
        $action = (string) $request->input('action', 'create');
        if ($action === 'check_pickup' || $action === 'deliver_pickup') {
            $pickupCode = trim((string) $request->input('pickup_code', '')) ?: '#FB019';
            $order = $this->orderRepo->findOrderByTicketOrOrderCode($pickupCode);
            if (! $order || (int) $order->tong_tien_combo <= 0) {
                return back()->with('toast_error', "Không tìm thấy phiếu F&B hợp lệ cho mã {$pickupCode}.");
            }
            $label = $order->ma_fb_hien_thi ?: $order->ma_don;
            if ($action === 'check_pickup') {
                return back()->with('toast_info', "Phiếu {$label} · {$order->combo_tom_tat} · Trạng thái: {$order->trang_thai}");
            }

            return back()->with('toast_success', "Đã xác nhận giao bắp cho phiếu {$label}!");
        }

        try {
            $don = $this->bookingService->createConcessionOrder(
                $request->input('combo_quantities', []),
                (string) $request->input('payment_method', 'Tiền mặt tại quầy F&B'),
                session('auth_staff_id', 'NV01')
            );

            return back()
                ->with('last_fb_order', $don->ma_don)
                ->with('toast_success', "Đã lập hóa đơn {$don->ma_don} (".\App\Support\CgvFormat::vnd($don->tong_thanh_toan).')');
        } catch (Throwable $e) {
            return back()->with('toast_error', $e->getMessage());
        }
    }

    public function refund(Request $request): View
    {
        $query = $request->input('q', 'VE-88412');
        $ticket = $this->orderRepo->findOrderByTicketOrOrderCode($query);
        if (! $ticket && ! $request->filled('q')) {
            $ticket = $this->orderRepo->findOrderByTicketOrOrderCode('VE-88412');
        }

        // Tự động đồng bộ & chuẩn hóa mã BIN + gợi ý tài khoản ngân hàng khách vừa chuyển / đã nhớ
        $rememberedAccounts = collect();
        $prefillBank = ['bin' => '', 'account' => '', 'name' => '', 'source' => null];
        if ($ticket) {
            // Nếu đơn trả qua payOS mà chưa lưu đủ STK/BIN đối ứng, tự truy vấn payOS 1 lần để lấy counterAccount*
            if (
                str_starts_with((string) $ticket->ma_tra_cuu_cong, 'PAYOS-')
                && (empty($ticket->tai_khoan_hoan_so) || empty($ticket->tai_khoan_hoan_bin))
                && ! app()->runningUnitTests()
            ) {
                $payosCode = substr((string) $ticket->ma_tra_cuu_cong, 6);
                $statusRes = $this->payosService->getPaymentStatus($payosCode, 4);
                if (! empty($statusRes['ok']) && ! empty($statusRes['data'])) {
                    $meta = $this->payosService->extractPaymentMeta($statusRes['data']);
                    $normBin = PayosService::normalizeToNapasBin($meta['counter_bank_id'] ?? null, $meta['counter_bank_name'] ?? null);
                    $upd = [];
                    if ($normBin) {
                        $upd['tai_khoan_hoan_bin'] = $normBin;
                    }
                    if (! empty($meta['counter_account_number'])) {
                        $upd['tai_khoan_hoan_so'] = $meta['counter_account_number'];
                    }
                    if (! empty($meta['counter_account_name'])) {
                        $upd['tai_khoan_hoan_ten'] = $meta['counter_account_name'];
                    }
                    if (count($upd) > 0) {
                        $ticket->update($upd);
                        PayosService::rememberCustomerRefundBank($ticket->ma_kh, $normBin, $meta['counter_account_number'] ?? null, $meta['counter_account_name'] ?? null);
                    }
                }
            }

            // Chuẩn hóa mã CITAD 8 số cũ (VD: 01201001 -> 970415 VietinBank) sang BIN NAPAS 6 số
            $orderBin = PayosService::normalizeToNapasBin($ticket->tai_khoan_hoan_bin) ?: (string) ($ticket->tai_khoan_hoan_bin ?? '');
            if ($orderBin !== '' && $orderBin !== (string) $ticket->tai_khoan_hoan_bin && strlen($orderBin) === 6) {
                $ticket->update(['tai_khoan_hoan_bin' => $orderBin]);
                PayosService::rememberCustomerRefundBank($ticket->ma_kh, $orderBin, $ticket->tai_khoan_hoan_so, $ticket->tai_khoan_hoan_ten);
            }

            $custBank = $ticket->khachHang;
            $custBin = $custBank ? (PayosService::normalizeToNapasBin($custBank->tai_khoan_hoan_bin) ?: (string) ($custBank->tai_khoan_hoan_bin ?? '')) : '';

            // Tập hợp danh sách tài khoản ngân hàng đã chuyển gần đây của chính khách hàng này
            if ($ticket->ma_kh) {
                $recentTxs = \App\Models\GiaoDich::whereHas('donHang', fn ($q) => $q->where('ma_kh', $ticket->ma_kh))
                    ->whereNotNull('so_tai_khoan_nhan')
                    ->where('so_tai_khoan_nhan', '!=', '')
                    ->orderByDesc('thoi_gian')
                    ->limit(10)
                    ->get();

                $seenAcc = [];
                foreach ($recentTxs as $rtx) {
                    $accNo = trim((string) $rtx->so_tai_khoan_nhan);
                    $rBin = PayosService::normalizeToNapasBin($rtx->ma_ngan_hang_nhan, $rtx->ten_ngan_hang_nhan) ?: (string) ($rtx->ma_ngan_hang_nhan ?? '');
                    $key = $rBin.'|'.$accNo;
                    if ($accNo !== '' && ! isset($seenAcc[$key])) {
                        $seenAcc[$key] = true;
                        $rememberedAccounts->push([
                            'bin' => $rBin,
                            'bank_name' => $rBin !== '' ? PayosService::bankNameFromBin($rBin) : ($rtx->ten_ngan_hang_nhan ?: 'Ngân hàng'),
                            'account' => $accNo,
                            'name' => trim((string) ($rtx->ten_chu_tai_khoan ?? '')),
                            'order_id' => $rtx->ma_don,
                        ]);
                    }
                }
            }

            if ($custBank && ! empty($custBank->tai_khoan_hoan_so)) {
                $existsInList = $rememberedAccounts->contains(fn ($it) => $it['account'] === $custBank->tai_khoan_hoan_so);
                if (! $existsInList) {
                    $rememberedAccounts->prepend([
                        'bin' => $custBin,
                        'bank_name' => $custBin !== '' ? PayosService::bankNameFromBin($custBin) : 'Ngân hàng đã lưu',
                        'account' => (string) $custBank->tai_khoan_hoan_so,
                        'name' => (string) ($custBank->tai_khoan_hoan_ten ?? ''),
                        'order_id' => null,
                    ]);
                }
            }

            $prefillBin = $orderBin !== '' ? $orderBin : ($custBin !== '' ? $custBin : (string) ($rememberedAccounts->first()['bin'] ?? ''));
            $prefillAcc = trim((string) ($ticket->tai_khoan_hoan_so ?: ($custBank?->tai_khoan_hoan_so ?? ($rememberedAccounts->first()['account'] ?? ''))));
            $prefillName = trim((string) ($ticket->tai_khoan_hoan_ten ?: ($custBank?->tai_khoan_hoan_ten ?? ($rememberedAccounts->first()['name'] ?? ''))));

            $prefillBank = [
                'bin' => $prefillBin,
                'account' => $prefillAcc,
                'name' => $prefillName,
                'source' => ! empty($ticket->tai_khoan_hoan_so)
                    ? 'Tài khoản khách vừa chuyển cho đơn này'
                    : ($prefillAcc !== '' ? 'Tài khoản đã nhớ từ giao dịch trước của khách' : null),
            ];
        }

        $perms = session('auth_permissions', []);
        $status = $ticket ? $this->orderRepo->resolveTicketDisplayStatus($ticket) : 'Không tìm thấy';
        $eval = $this->opsService->evaluateRefundEligibility(
            $ticket,
            is_array($perms) ? $perms : [],
            null,
            ['for_display' => true]
        );
        $supportOrders = $this->opsService->recentSupportOrders();
        $lateRefundQueue = $this->opsService->latePaymentRefundQueue();

        return view('ops.refund', [
            'query' => $query,
            'ticket' => $ticket,
            'ticketStatus' => $status,
            'eligible' => $eval['eligible'],
            'ineligibleReason' => $eval['reason'],
            'refundAmount' => $eval['refundAmount'],
            'minRefundHours' => $eval['minHours'],
            'refundEval' => $eval,
            'breakdown' => $eval['breakdown'],
            'lateRefundQueue' => $lateRefundQueue,
            'payoutStatus' => $this->payosService->payoutConfigStatus(),
            'bankBins' => PayosService::supportedBankBins(),
            'prefillBank' => $prefillBank,
            'rememberedAccounts' => $rememberedAccounts,
            'supportOrders' => $supportOrders,
            'staffName' => session('auth_staff_name', 'Trần Hùng'),
            'staffSub' => session('auth_staff_sub', 'Ca tối · 14:00 – 22:00'),
        ]);
    }

    public function updateSupportStatus(Request $request): RedirectResponse
    {
        $code = trim((string) $request->input('code', ''));
        $status = trim((string) $request->input('trang_thai_ho_tro', ''));
        $responseNote = trim((string) $request->input('phan_hoi_ho_tro', ''));

        $res = $this->opsService->updateSupportStatus($code, $status, $responseNote);

        return redirect()->route('ops.refund', ['q' => $res['ok'] ? $res['order']->ma_don : $code])
            ->with($res['ok'] ? 'toast_success' : 'toast_error', $res['message']);
    }

    public function submitRefund(Request $request): RedirectResponse
    {
        $code = (string) $request->input('ticket_code', 'VE-88412');
        $reason = (string) $request->input('reason', '');
        $method = (string) $request->input('refund_method', 'Tiền mặt tại quầy');
        $perms = session('auth_permissions', []);

        $rawVeIds = $request->input('ve_ids');
        $veIds = is_array($rawVeIds) ? $rawVeIds : (is_string($rawVeIds) && trim($rawVeIds) !== '' ? explode(',', $rawVeIds) : null);

        $options = [
            've_ids' => $veIds,
            'refund_scope' => (string) $request->input('refund_scope', ''),
            'include_combo' => $request->boolean('include_combo', false),
            'staff_id' => session('auth_staff_id', 'NV01'),
            'bank_bin' => $request->input('bank_bin'),
            'bank_account' => $request->input('bank_account'),
            'bank_account_name' => $request->input('bank_account_name'),
            'use_payos_payout' => $request->boolean('use_payos_payout', false),
        ];

        $res = $this->opsService->refundTicket($code, $reason, $method, is_array($perms) ? $perms : [], $options);

        return redirect()->route('ops.refund', ['q' => $res['order']?->ma_don ?? $code])
            ->with($res['ok'] ? 'toast_success' : 'toast_error', $res['message']);
    }

    public function shift(Request $request): View
    {
        $shiftSelect = (string) $request->input('shift', 'Tất cả ca hôm nay');
        $metrics = $this->opsService->computeShiftMetrics($shiftSelect);

        return view('ops.shift', [
            'metrics' => $metrics,
            'shiftSelect' => $shiftSelect,
            'shiftOrders' => $metrics['shiftOrders'] ?? \App\Models\DonHang::with('suatChieu.phim')->latest('thoi_gian_tao')->take(6)->get(),
            'staffName' => session('auth_staff_name', 'Trần Hùng'),
            'staffSub' => session('auth_staff_sub', 'Ca tối · 14:00 – 22:00'),
        ]);
    }

    public function submitShift(Request $request): RedirectResponse
    {
        $shiftSelect = (string) $request->input('shift_select', 'Tất cả ca hôm nay');
        $metrics = $this->opsService->computeShiftMetrics($shiftSelect);
        $actualCounted = $request->filled('actual_counted_direct')
            ? max(0, (int) $request->input('actual_counted_direct'))
            : (max(0, (int) $request->input('n500', 0)) * 500000
                + max(0, (int) $request->input('n200', 0)) * 200000
                + max(0, (int) $request->input('n100', 0)) * 100000
                + max(0, (int) $request->input('n100_50', 0)) * 50000
                + max(0, (int) $request->input('n20', 0)) * 20000
                + max(0, (int) $request->input('n10', 0)) * 10000
                + max(0, (int) $request->input('n5', 0)) * 5000
                + max(0, (int) $request->input('n2', 0)) * 2000
                + max(0, (int) $request->input('n1', 0)) * 1000
                + max(0, (int) $request->input('n_odd', 0)));
        $maBb = $metrics['maBb'] ?? (str_contains($shiftSelect, 'sáng') ? 'BB-3011-C1' : 'BB-3011-C2');

        $this->opsService->saveShiftHandover([
            'ma_bb' => $maBb,
            'ma_nv' => session('auth_staff_id', 'NV01'),
            'ca_lam_viec' => $shiftSelect,
            'system_revenue' => $metrics['cashExpected'],
            'actual_counted' => $actualCounted,
            'ghi_chu' => $request->input('diff_explanation', 'Đối chiếu tiền mặt cuối ca'),
        ]);

        $manager = $request->input('receiver_manager', 'Lê Thị Mai');

        return redirect()->route('ops.shift', ['shift' => $shiftSelect])
            ->with('toast_success', "Đã chốt ca {$maBb} và gửi kế toán ({$manager})");
    }

    public function checkin(Request $request): View
    {
        if ($request->boolean('reset')) {
            session()->forget('checkin_state');
        }

        $statusFilter = $request->input('status', 'Tất cả lượt soát');
        $roomsList = $this->roomRepo->allRooms();
        $defaultRoomLabel = $roomsList->first()
            ? "{$roomsList->first()->ten_phong} ({$roomsList->first()->dinh_dang_phong})"
            : 'Phòng 03 (IMAX)';
        $roomFilter = $request->input('room', $defaultRoomLabel);
        $expectedShowtimeId = (string) $request->input('showtime_id', 'ALL');
        $logs = $this->orderRepo->recentCheckInLogs($statusFilter);
        $showtimesList = $this->showtimeRepo->allWithRelations();

        $state = session('checkin_state', [
            'stage' => 'idle',
            'result' => null,
        ]);

        if ($request->filled('stage') && ! empty($state['result'])) {
            $state['stage'] = $request->input('stage');
            session(['checkin_state' => $state]);
        }

        return view('ops.checkin', [
            'scanStage' => $state['stage'],
            'lastResult' => $state['result'],
            'logs' => $logs,
            'roomsList' => $roomsList,
            'showtimesList' => $showtimesList,
            'expectedShowtimeId' => $expectedShowtimeId,
            'roomFilter' => $roomFilter,
            'statusFilter' => $statusFilter,
            'cinemaName' => session('selected_cinema', 'CGV Hùng Vương Plaza'),
            'todayDmy' => now('Asia/Ho_Chi_Minh')->format('d/m/Y'),
            'staffName' => session('auth_staff_name', 'Lê Hoàng'),
            'staffSub' => session('auth_staff_sub', 'Nhân viên soát vé'),
        ]);
    }

    public function submitCheckin(Request $request): RedirectResponse
    {
        $action = (string) $request->input('action', 'inspect');
        $code = (string) $request->input('scan_code', 'VE-88412');
        $expectedShowtimeId = $request->input('showtime_id');
        $expectedShowtimeId = ($expectedShowtimeId && $expectedShowtimeId !== 'ALL') ? (string) $expectedShowtimeId : null;

        if ($action === 'admit') {
            $res = $this->opsService->admitTicket($code, session('auth_staff_id', 'NV02'), $expectedShowtimeId);
            session(['checkin_state' => ['stage' => $res['stage'], 'result' => $res['result'] ?? []]]);

            return back()->with($res['ok'] ? 'toast_success' : 'toast_error', $res['reason']);
        }

        if ($action === 'reject') {
            $current = session('checkin_state', []);
            $result = $current['result'] ?? [
                'code' => $code,
                'movieTitle' => 'Lật Mặt 8',
                'ageRating' => 'T16',
                'time' => '19:45',
                'seats' => 'D4 · D5',
                'room' => 'Phòng 03 IMAX',
                'holder' => 'Khách hàng',
                'birthYear' => 2012,
            ];
            $result['note'] = 'Đã từ chối vào phòng · Vui lòng hướng dẫn khách tại quầy hỗ trợ.';
            session(['checkin_state' => ['stage' => 'denied', 'result' => $result]]);

            return back()->with('active_modal', 'age-denied');
        }

        $res = $this->opsService->inspectTicket($code, $expectedShowtimeId);
        session(['checkin_state' => ['stage' => $res['stage'], 'result' => $res['result']]]);

        $redirect = back()->with($res['ok'] ? 'toast_info' : 'toast_error', $res['reason']);
        if (! empty($res['modal'])) {
            $redirect->with('active_modal', $res['modal']);
        }

        return $redirect;
    }
}
