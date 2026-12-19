<?php

namespace App\Repositories;

use App\Models\ChiTietCombo;
use App\Models\DonHang;
use App\Models\GiaoDich;
use App\Models\GiaoDichThanhToan;
use App\Models\NhatKySoatVe;
use App\Models\Ve;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tầng truy cập dữ liệu (DAL / DB): Vé, Đơn hàng, Chi tiết combo, Giao dịch (giaodich + giao_dich_thanh_toan) & Soát vé.
 */
class DonHangVeRepository
{
    public function ticketsForShowtime(string $maSuat): Collection
    {
        return Ve::with('ghe')->where('ma_suat', $maSuat)->get();
    }

    public function ordersForMemberOrAll(?string $maKh = null, ?string $query = null, ?string $status = null): Collection
    {
        return DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'chiTietCombos.combo', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets'])
            ->when($maKh, fn ($q) => $q->where('ma_kh', $maKh))
            ->orderByDesc('thoi_gian_tao')
            ->get()
            ->filter(function (DonHang $don) use ($query, $status) {
                $displayStatus = $this->resolveTicketDisplayStatus($don);
                $don->setAttribute('display_status', $displayStatus);

                $okQ = true;
                if ($query) {
                    $needle = mb_strtolower(trim($query));
                    $title = $don->suatChieu?->phim?->ten_phim ?? 'Đơn F&B';
                    $cinemaName = $don->suatChieu?->phongChieu?->rapChieu?->ten_rap ?? '';
                    $hay = mb_strtolower(
                        $don->ma_don.' '
                        .($don->ma_ve_hien_thi ?? '').' '
                        .($don->ma_tra_cuu_cong ?? '').' '
                        .($don->ma_yeu_cau ?? '').' '
                        .($don->yeu_cau_ho_tro ?? '').' '
                        .($don->ghe_tom_tat ?? '').' '
                        .($don->ghe_da_hoan ?? '').' '
                        .$cinemaName.' '
                        .$title
                    );
                    $okQ = str_contains($hay, $needle);
                }
                $okSt = true;
                if ($status && $status !== 'ALL') {
                    $okSt = match ($status) {
                        'UPCOMING' => in_array($displayStatus, ['Sắp chiếu', 'Hoàn tiền một phần'], true),
                        'PENDING' => in_array($displayStatus, ['Chờ thanh toán', 'Chờ xác nhận cổng', 'Cần hoàn tiền'], true),
                        'HISTORY' => in_array($displayStatus, ['Đã sử dụng', 'Hoàn tiền', 'Đã hoàn vé', 'Đã hủy', 'Hết hạn', 'Cần hoàn tiền'], true),
                        'Hoàn tiền', 'Đã hoàn vé' => in_array($displayStatus, ['Hoàn tiền', 'Đã hoàn vé', 'Hoàn tiền một phần'], true),
                        'Hoàn tiền một phần' => $displayStatus === 'Hoàn tiền một phần',
                        'Cần hoàn tiền' => $displayStatus === 'Cần hoàn tiền',
                        'Đã hủy' => in_array($displayStatus, ['Hoàn tiền', 'Đã hoàn vé', 'Đã hủy'], true),
                        default => $displayStatus === $status || $don->trang_thai === $status,
                    };
                }

                return $okQ && $okSt;
            })
            ->values();
    }

    public function findOrderByTicketOrOrderCode(string $code): ?DonHang
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return null;
        }

        $relations = ['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'chiTietCombos.combo', 'khachHang.theHoiVien', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets'];

        $order = DonHang::with($relations)
            ->whereRaw('UPPER(ma_don) = ?', [$clean])
            ->orWhereRaw('UPPER(ma_ve_hien_thi) = ?', [$clean])
            ->orWhereRaw('UPPER(ma_fb_hien_thi) = ?', [$clean])
            ->orWhereRaw('UPPER(ma_yeu_cau) = ?', [$clean])
            ->orWhereRaw('UPPER(ma_tra_cuu_cong) = ?', [$clean])
            ->first();

        if ($order) {
            return $order;
        }

        // Hỗ trợ tra cứu theo QR riêng từng ghế (VE-xxxxx-D4)
        $ve = Ve::whereRaw('UPPER(ma_qr) = ?', [$clean])->first();
        if ($ve && $ve->ma_don) {
            return DonHang::with($relations)->find($ve->ma_don);
        }

        // Hỗ trợ tra cứu theo mã QR cũ hoặc mã giao dịch đã lưu trong bảng giaodich (kể cả vé đã hoàn)
        $ledger = GiaoDich::whereRaw('UPPER(ma_qr_ve) = ?', [$clean])
            ->orWhereRaw('UPPER(ma_giao_dich) = ?', [$clean])
            ->orWhereRaw('UPPER(ma_tham_chieu) = ?', [$clean])
            ->orWhere('payos_order_code', $clean)
            ->latest('thoi_gian')
            ->first();

        if ($ledger && $ledger->ma_don) {
            return DonHang::with($relations)->find($ledger->ma_don);
        }

        return null;
    }

    public function findTicketByQrCode(string $code): ?Ve
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return null;
        }

        return Ve::with(['ghe', 'suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'donHang.khachHang'])
            ->whereRaw('UPPER(ma_qr) = ?', [$clean])
            ->first();
    }

    public function findRefundedTicketLedgerByQr(string $code): ?GiaoDich
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return null;
        }

        return GiaoDich::with(['donHang.suatChieu.phim', 'donHang.suatChieu.phongChieu.rapChieu'])
            ->whereRaw('UPPER(ma_qr_ve) = ?', [$clean])
            ->whereIn('loai_giao_dich', [GiaoDich::TYPE_REFUND, GiaoDich::TYPE_PARTIAL_REFUND])
            ->where('trang_thai', 'Thành công')
            ->latest('thoi_gian')
            ->first();
    }

    public function findCanceledOrderForScannedQr(string $code): ?DonHang
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            return null;
        }

        $baseCode = preg_match('/^(VE-\d+)-[A-Z]\d+$/', $clean, $m) ? $m[1] : $clean;

        return DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu'])
            ->whereIn('trang_thai', [DonHang::STATUS_REFUNDED, DonHang::STATUS_NEEDS_REFUND, DonHang::STATUS_CANCELLED, DonHang::STATUS_EXPIRED])
            ->where(function ($q) use ($clean, $baseCode) {
                $q->whereRaw('UPPER(ma_don) = ?', [$clean])
                    ->orWhereRaw('UPPER(ma_ve_hien_thi) = ?', [$clean])
                    ->orWhereRaw('UPPER(ma_ve_hien_thi) = ?', [$baseCode]);
            })
            ->latest('updated_at')
            ->first();
    }

    public function resolveTicketDisplayStatus(DonHang $don): string
    {
        if ($don->trang_thai === DonHang::STATUS_NEEDS_REFUND) {
            return 'Cần hoàn tiền';
        }
        if ($don->trang_thai === DonHang::STATUS_REFUNDED) {
            return 'Hoàn tiền';
        }
        if ($don->trang_thai === DonHang::STATUS_CANCELLED) {
            return (int) $don->so_tien_da_hoan > 0 ? 'Hoàn tiền' : 'Đã hủy';
        }
        if ($don->trang_thai === DonHang::STATUS_EXPIRED) {
            return 'Hết hạn';
        }
        if ($don->trang_thai === DonHang::STATUS_PENDING_GATEWAY) {
            return 'Chờ xác nhận cổng';
        }
        if ($don->trang_thai === DonHang::STATUS_PENDING) {
            return 'Chờ thanh toán';
        }

        $ves = $don->relationLoaded('ves') ? $don->ves : $don->ves()->get();
        if ($don->trang_thai === DonHang::STATUS_PARTIAL_REFUND) {
            if ($ves->isNotEmpty()) {
                $activeSeats = $ves->whereNotIn('trang_thai', ['Đã hủy', 'Trống']);
                $hasRemaining = $activeSeats->where('trang_thai', 'Đã bán')->isNotEmpty();
                $hasUsed = $activeSeats->where('trang_thai', 'Đã sử dụng')->isNotEmpty();
                if ($hasUsed && ! $hasRemaining) {
                    return 'Đã sử dụng';
                }
            }

            return 'Hoàn tiền một phần';
        }

        if ($ves->isNotEmpty()) {
            $activeSeats = $ves->whereNotIn('trang_thai', ['Đã hủy']);
            $hasRemaining = $activeSeats->where('trang_thai', 'Đã bán')->isNotEmpty();
            $hasUsed = $activeSeats->where('trang_thai', 'Đã sử dụng')->isNotEmpty();

            if ($hasUsed && ! $hasRemaining) {
                return 'Đã sử dụng';
            }
            if ($hasRemaining) {
                return 'Sắp chiếu';
            }
        }

        if ($don->gio_checkin_cuoi) {
            return 'Đã sử dụng';
        }

        return 'Sắp chiếu';
    }

    public function recentCheckInLogs(?string $statusFilter = null): Collection
    {
        return NhatKySoatVe::latest('id')
            ->get()
            ->filter(function (NhatKySoatVe $log) use ($statusFilter) {
                if ($statusFilter === 'Đã vào phòng') {
                    return $log->cho_phep;
                }
                if ($statusFilter === 'Từ chối') {
                    return ! $log->cho_phep;
                }

                return true;
            })
            ->values();
    }

    public function createOrderRecord(array $orderData, array $comboLines = []): DonHang
    {
        $don = DonHang::create($orderData);
        foreach ($comboLines as $line) {
            ChiTietCombo::create([
                'ma_don' => $don->ma_don,
                'ma_combo' => $line['ma_combo'],
                'so_luong' => $line['so_luong'],
                'don_gia' => $line['don_gia'],
                'thanh_tien' => $line['thanh_tien'],
            ]);
        }

        return $don;
    }

    /**
     * Ghi chứng từ giao dịch vào cả giao_dich_thanh_toan (tương thích báo cáo cũ) và bảng giaodich chi tiết.
     *
     * @param  array<string, mixed>  $txData
     */
    public function recordPaymentTransaction(array $txData, bool $mirrorToLedger = true): GiaoDichThanhToan
    {
        $summaryData = $txData;
        $summaryData['ma_giao_dich'] = mb_substr((string) ($txData['ma_giao_dich'] ?? ('GD-'.now()->format('Ymd').'-'.random_int(1000, 9999))), 0, 30);
        $summaryData['loai_giao_dich'] = mb_substr((string) ($txData['loai_giao_dich'] ?? 'Thanh toán'), 0, 20);
        $summaryData['phuong_thuc'] = mb_substr((string) ($txData['phuong_thuc'] ?? 'Khác'), 0, 40);
        $summaryData['trang_thai'] = mb_substr((string) ($txData['trang_thai'] ?? 'Thành công'), 0, 25);
        if (isset($txData['ma_tham_chieu']) && $txData['ma_tham_chieu'] !== null) {
            $summaryData['ma_tham_chieu'] = mb_substr((string) $txData['ma_tham_chieu'], 0, 60);
        }
        if (isset($txData['so_ghe']) && $txData['so_ghe'] !== null) {
            $summaryData['so_ghe'] = mb_substr((string) $txData['so_ghe'], 0, 30);
        }

        $record = GiaoDichThanhToan::create($summaryData);

        if ($mirrorToLedger) {
            $this->recordLedgerEntry([
                'ma_giao_dich' => $record->ma_giao_dich,
                'ma_don' => $record->ma_don,
                'ma_ve' => $record->ma_ve,
                'ma_ghe' => $txData['ma_ghe'] ?? null,
                'so_ghe' => $txData['so_ghe'] ?? null,
                'ma_qr_ve' => $txData['ma_qr_cu'] ?? ($txData['ma_qr_ve'] ?? null),
                'pham_vi' => $txData['pham_vi_hoan'] ?? ($txData['pham_vi'] ?? GiaoDich::SCOPE_ORDER),
                'loai_giao_dich' => $txData['loai_giao_dich'] ?? GiaoDich::TYPE_PAYMENT,
                'phuong_thuc' => $txData['phuong_thuc'] ?? $record->phuong_thuc,
                'so_tien' => $record->so_tien,
                'gia_ve_goc' => $txData['gia_ve_goc'] ?? 0,
                'ma_tham_chieu' => $txData['ma_tham_chieu'] ?? $record->ma_tham_chieu,
                'ma_giao_dich_goc' => $txData['ma_giao_dich_goc'] ?? null,
                'payos_order_code' => $txData['payos_order_code'] ?? null,
                'payos_payout_id' => $txData['payos_payout_id'] ?? null,
                'so_tai_khoan_nhan' => $txData['so_tai_khoan_nhan'] ?? null,
                'ma_ngan_hang_nhan' => $txData['ma_ngan_hang_nhan'] ?? null,
                'ten_ngan_hang_nhan' => $txData['ten_ngan_hang_nhan'] ?? null,
                'ten_chu_tai_khoan' => $txData['ten_chu_tai_khoan'] ?? null,
                'ma_nv_thuc_hien' => $txData['ma_nv_thuc_hien'] ?? null,
                'ma_ql_duyet' => $txData['ma_ql_duyet'] ?? null,
                'ly_do' => $record->ly_do,
                'phan_hoi_cong' => $txData['phan_hoi_cong'] ?? null,
                'trang_thai' => $txData['trang_thai'] ?? $record->trang_thai,
                'thoi_gian' => $record->thoi_gian ?? now(),
            ]);
        }

        return $record;
    }

    /**
     * Ghi 1 dòng sổ cái chi tiết vào bảng giaodich (dùng cho từng vé hoặc toàn đơn).
     *
     * @param  array<string, mixed>  $data
     */
    public function recordLedgerEntry(array $data): GiaoDich
    {
        $id = mb_substr((string) ($data['ma_giao_dich'] ?? ('GDX-'.now()->format('YmdHis').'-'.random_int(100, 999))), 0, 40);
        if (GiaoDich::where('ma_giao_dich', $id)->exists()) {
            $id = mb_substr($id.'-'.random_int(10, 99), 0, 40);
        }

        return GiaoDich::create([
            'ma_giao_dich' => $id,
            'ma_don' => $data['ma_don'],
            'ma_ve' => $data['ma_ve'] ?? null,
            'ma_ghe' => $data['ma_ghe'] ?? null,
            'so_ghe' => isset($data['so_ghe']) ? mb_substr((string) $data['so_ghe'], 0, 15) : null,
            'ma_qr_ve' => $data['ma_qr_ve'] ?? null,
            'pham_vi' => $data['pham_vi'] ?? GiaoDich::SCOPE_ORDER,
            'loai_giao_dich' => mb_substr((string) ($data['loai_giao_dich'] ?? GiaoDich::TYPE_PAYMENT), 0, 30),
            'phuong_thuc' => mb_substr((string) ($data['phuong_thuc'] ?? 'Khác'), 0, 60),
            'so_tien' => (int) ($data['so_tien'] ?? 0),
            'gia_ve_goc' => (int) ($data['gia_ve_goc'] ?? 0),
            'ma_tham_chieu' => isset($data['ma_tham_chieu']) ? mb_substr((string) $data['ma_tham_chieu'], 0, 80) : null,
            'ma_giao_dich_goc' => $data['ma_giao_dich_goc'] ?? null,
            'payos_order_code' => isset($data['payos_order_code']) ? mb_substr((string) $data['payos_order_code'], 0, 32) : null,
            'payos_payout_id' => isset($data['payos_payout_id']) ? mb_substr((string) $data['payos_payout_id'], 0, 64) : null,
            'so_tai_khoan_nhan' => isset($data['so_tai_khoan_nhan']) ? mb_substr((string) $data['so_tai_khoan_nhan'], 0, 40) : null,
            'ma_ngan_hang_nhan' => isset($data['ma_ngan_hang_nhan']) ? mb_substr((string) $data['ma_ngan_hang_nhan'], 0, 20) : null,
            'ten_ngan_hang_nhan' => isset($data['ten_ngan_hang_nhan']) ? mb_substr((string) $data['ten_ngan_hang_nhan'], 0, 80) : null,
            'ten_chu_tai_khoan' => isset($data['ten_chu_tai_khoan']) ? mb_substr((string) $data['ten_chu_tai_khoan'], 0, 100) : null,
            'ma_nv_thuc_hien' => $data['ma_nv_thuc_hien'] ?? null,
            'ma_ql_duyet' => $data['ma_ql_duyet'] ?? null,
            'ly_do' => isset($data['ly_do']) ? mb_substr((string) $data['ly_do'], 0, 255) : null,
            'phan_hoi_cong' => $data['phan_hoi_cong'] ?? null,
            'trang_thai' => mb_substr((string) ($data['trang_thai'] ?? 'Thành công'), 0, 30),
            'thoi_gian' => $data['thoi_gian'] ?? now(),
        ]);
    }

    public function paymentHistoryForCustomer(string $maKh, ?string $query = null): Collection
    {
        $needle = mb_strtolower(trim((string) $query));

        return GiaoDichThanhToan::with(['donHang.suatChieu.phim', 'donHang.suatChieu.phongChieu.rapChieu'])
            ->whereHas('donHang', fn ($q) => $q->where('ma_kh', $maKh))
            ->orderByDesc('thoi_gian')
            ->orderByDesc('ma_giao_dich')
            ->get()
            ->when($needle !== '', function (Collection $items) use ($needle) {
                return $items->filter(function (GiaoDichThanhToan $tx) use ($needle) {
                    $order = $tx->donHang;
                    $title = $order?->suatChieu?->phim?->ten_phim ?? 'Đơn F&B';
                    $cinema = $order?->suatChieu?->phongChieu?->rapChieu?->ten_rap ?? '';
                    $hay = mb_strtolower(implode(' ', [
                        $tx->ma_giao_dich,
                        $tx->ma_don,
                        $tx->so_ghe ?? '',
                        $tx->ma_tham_chieu ?? '',
                        $tx->phuong_thuc,
                        $tx->loai_giao_dich,
                        $tx->trang_thai,
                        $tx->ly_do ?? '',
                        $title,
                        $cinema,
                    ]));

                    return str_contains($hay, $needle);
                })->values();
            });
    }

    public function findOrderByPaymentReference(string $reference): ?DonHang
    {
        $maDon = GiaoDichThanhToan::where('ma_tham_chieu', $reference)->value('ma_don')
            ?? GiaoDich::where('ma_tham_chieu', $reference)->value('ma_don');

        return $maDon
            ? DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets'])->find($maDon)
            : null;
    }

    public function findOrderByGatewayCode(string $gatewayCode): ?DonHang
    {
        return DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'ves.ghe', 'giaoDichs', 'giaoDichChiTiets'])
            ->where('ma_tra_cuu_cong', $gatewayCode)
            ->latest('thoi_gian_tao')
            ->first();
    }

    public function appendCheckInLog(array $logData): NhatKySoatVe
    {
        return NhatKySoatVe::create($logData);
    }
}
