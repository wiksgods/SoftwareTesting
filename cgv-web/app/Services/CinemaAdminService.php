<?php

namespace App\Services;

use App\Models\DonHang;
use App\Models\KhachHang;
use App\Models\Phim;
use App\Models\PhongChieu;
use App\Models\RapChieu;
use App\Models\SuatChieu;
use App\Models\ThamSo;
use App\Models\TheHoiVien;
use App\Models\Ve;
use App\Repositories\BangGiaKhuyenMaiRepository;
use App\Repositories\KhachHangRepository;
use App\Repositories\PhimRepository;
use App\Repositories\PhongGheRepository;
use App\Repositories\SuatChieuRepository;
use App\Support\CgvFormat;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Tầng nghiệp vụ (BLL / BUS): PhimBUS, PhongBUS, LichChieuBUS, BangGiaBUS, HoiVienBUS, BaoCaoBUS.
 */
class CinemaAdminService
{
    public function __construct(
        private PhimRepository $phimRepo,
        private PhongGheRepository $roomRepo,
        private SuatChieuRepository $showtimeRepo,
        private BangGiaKhuyenMaiRepository $pricingRepo,
        private KhachHangRepository $customerRepo,
    ) {}

    /**
     * Kiểm tra xung đột lịch chiếu theo RB1 & tương thích định dạng thiết bị phòng (UC24, UC25, VH01).
     *
     * @return array{ok: bool, message: string, conflict: ?SuatChieu, start: Carbon, end: Carbon}
     */
    public function validateSchedule(string $maPhim, string $maPhong, string $ngayChieu, string $gioBatDau, ?string $excludeMaSuat = null): array
    {
        $movie = $this->phimRepo->findOrFail($maPhim);
        $room = $this->roomRepo->findRoomWithSeats($maPhong);

        $adMinutes = ThamSo::intValue('SO_PHUT_QUANG_CAO', 10);
        $cleanupMinutes = ThamSo::intValue('KHOANG_DON_PHONG', 15);

        $normalizedDate = CgvFormat::parseDate($ngayChieu);
        if (! $normalizedDate || ! preg_match('/^\d{1,2}:\d{2}$/', trim($gioBatDau))) {
            return [
                'ok' => false,
                'message' => 'Ngày hoặc giờ chiếu chưa đúng định dạng (VD: '.now('Asia/Ho_Chi_Minh')->format('d/m/Y').' và 19:45).',
                'conflict' => null,
                'start' => now('Asia/Ho_Chi_Minh'),
                'end' => now('Asia/Ho_Chi_Minh'),
            ];
        }

        try {
            $start = Carbon::parse($normalizedDate.' '.trim($gioBatDau), 'Asia/Ho_Chi_Minh');
        } catch (\Throwable) {
            return [
                'ok' => false,
                'message' => 'Giờ bắt đầu không hợp lệ.',
                'conflict' => null,
                'start' => now('Asia/Ho_Chi_Minh'),
                'end' => now('Asia/Ho_Chi_Minh'),
            ];
        }
        $end = $start->copy()->addMinutes((int) $movie->thoi_luong + $adMinutes);

        // Kiểm tra tương thích định dạng phòng (Bảng 2.18)
        $supported = implode(' ', $movie->dinh_dang_ho_tro ?? []);
        if (! str_contains($supported, $room->dinh_dang_phong)) {
            return [
                'ok' => false,
                'message' => "Phim {$movie->ten_phim} chưa hỗ trợ định dạng {$room->dinh_dang_phong} của {$room->ten_phong}.",
                'conflict' => null,
                'start' => $start,
                'end' => $end,
            ];
        }

        $conflict = $this->showtimeRepo->findConflictingShowtime($room->ma_phong, $start, $end, $cleanupMinutes, $excludeMaSuat);
        if ($conflict) {
            $cTitle = $conflict->phim?->ten_phim ?? 'suất khác';

            return [
                'ok' => false,
                'message' => "{$room->ma_phong} {$room->dinh_dang_phong} · Suất {$start->format('H:i')} – {$end->format('H:i')} trùng với {$cTitle} ({$conflict->bat_dau->format('H:i')} – {$conflict->ket_thuc->format('H:i')} + {$cleanupMinutes}p dọn phòng).",
                'conflict' => $conflict,
                'start' => $start,
                'end' => $end,
            ];
        }

        return [
            'ok' => true,
            'message' => "✓ Không trùng giờ · Đúng định dạng {$room->dinh_dang_phong}",
            'conflict' => null,
            'start' => $start,
            'end' => $end,
        ];
    }

    public function publishShowtime(
        string $maPhim,
        string $maPhong,
        string $ngayChieu,
        string $gioBatDau,
        ?string $dinhDangChieu = null,
        string $trangThai = 'Mở bán'
    ): SuatChieu {
        $check = $this->validateSchedule($maPhim, $maPhong, $ngayChieu, $gioBatDau);
        if (! $check['ok']) {
            throw new RuntimeException($check['message']);
        }

        $room = $this->roomRepo->findRoomWithSeats($maPhong);
        $fmt = trim((string) $dinhDangChieu) !== ''
            ? trim((string) $dinhDangChieu)
            : ($room->dinh_dang_phong === '2D' ? '2D Phụ đề' : $room->dinh_dang_phong);
        $dayType = $check['start']->isWeekend() ? 'Cuối tuần' : 'Ngày thường';
        $timeSlot = $check['start']->hour < 17 ? 'Trước 17:00' : 'Sau 17:00';
        $basePrice = $this->pricingRepo->resolveSeatPrice(
            'VIP',
            $fmt,
            $dayType,
            $timeSlot,
            135000,
            null,
            $check['start']->format('Y-m-d')
        );
        $nextNum = SuatChieu::count() + 101;
        $code = 'SC-'.$nextNum;
        while (SuatChieu::find($code)) {
            $nextNum++;
            $code = 'SC-'.$nextNum;
        }

        return $this->showtimeRepo->createWithTickets([
            'ma_suat' => $code,
            'ma_phim' => $maPhim,
            'ma_phong' => $maPhong,
            'ma_bang_gia' => 'BG03',
            'ngay_chieu' => $check['start']->format('Y-m-d'),
            'bat_dau' => $check['start'],
            'ket_thuc' => $check['end'],
            'dinh_dang_chieu' => $fmt,
            'gia_co_ban' => $basePrice,
            'trang_thai' => $trangThai,
        ]);
    }

    public function updateShowtime(
        string $maSuat,
        string $maPhim,
        string $maPhong,
        string $ngayChieu,
        string $gioBatDau,
        ?string $dinhDangChieu = null,
        string $trangThai = 'Mở bán'
    ): SuatChieu {
        $check = $this->validateSchedule($maPhim, $maPhong, $ngayChieu, $gioBatDau, $maSuat);
        if (! $check['ok']) {
            throw new RuntimeException($check['message']);
        }

        $room = $this->roomRepo->findRoomWithSeats($maPhong);
        $fmt = trim((string) $dinhDangChieu) !== ''
            ? trim((string) $dinhDangChieu)
            : ($room->dinh_dang_phong === '2D' ? '2D Phụ đề' : $room->dinh_dang_phong);

        return $this->showtimeRepo->updateShowtime($maSuat, [
            'ma_phim' => $maPhim,
            'ma_phong' => $maPhong,
            'ngay_chieu' => $check['start']->format('Y-m-d'),
            'bat_dau' => $check['start'],
            'ket_thuc' => $check['end'],
            'dinh_dang_chieu' => $fmt,
            'trang_thai' => $trangThai,
        ]);
    }

    public function saveCinema(array $input): RapChieu
    {
        $maRap = trim((string) ($input['ma_rap'] ?? ''));
        if ($maRap === '') {
            $next = RapChieu::count() + 1;
            $maRap = 'RAP'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
            while (RapChieu::find($maRap)) {
                $next++;
                $maRap = 'RAP'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
            }
        }

        return $this->roomRepo->upsertCinema([
            'ma_rap' => $maRap,
            'ten_rap' => trim((string) $input['ten_rap']),
            'thanh_pho' => trim((string) ($input['thanh_pho'] ?? 'TP. Hồ Chí Minh')),
            'dia_chi' => trim((string) ($input['dia_chi'] ?? 'Đang cập nhật địa chỉ')),
            'so_dien_thoai' => trim((string) ($input['so_dien_thoai'] ?? '19006017')),
            'phu_thu_rap' => (int) ($input['phu_thu_rap'] ?? 0),
        ]);
    }

    public function redeemPointsForVoucher(string $maKh, int $pointsCost = 500): array
    {
        return DB::transaction(function () use ($maKh, $pointsCost) {
            $kh = $this->customerRepo->findCustomerWithCard($maKh);
            $card = $kh->theHoiVien;
            if (! $card || $card->diem_tich_luy < $pointsCost) {
                return ['ok' => false, 'message' => "Điểm tích lũy chưa đủ {$pointsCost} điểm."];
            }

            $baseCost = max(50, ThamSo::intValue('REDEEM_POINTS_COST', 500));
            $baseDiscount = max(5000, ThamSo::intValue('REDEEM_DISCOUNT_AMOUNT', 50000));
            $card->decrement('diem_tich_luy', $pointsCost);
            $discountValue = $pointsCost >= ($baseCost * 2) ? ($baseDiscount * 2) : $baseDiscount;
            $label = $discountValue >= 1000 ? ((int) round($discountValue / 1000)).'K' : ((string) $discountValue);
            $code = "CGV-{$label}-".random_int(100, 899);

            $expiryDate = now('Asia/Ho_Chi_Minh')->addDays(90);

            $this->pricingRepo->upsertVoucher([
                'ma_voucher' => $code,
                'tieu_de' => "VOUCHER ĐỔI ĐIỂM {$label}",
                'badge' => 'ĐỔI ĐIỂM',
                'hang_yeu_cau' => \App\Models\Voucher::TIER_ALL,
                'hien_thi_giam' => number_format($discountValue, 0, ',', '.').' đ',
                'loai_giam' => 'fixed',
                'gia_tri_giam' => $discountValue,
                'don_toi_thieu' => $discountValue * 3,
                'han_su_dung' => $expiryDate->toDateString(),
                'so_luot_con_lai' => 1,
                'quy_tac' => ['Áp dụng cho mọi suất chiếu 2D, 3D, IMAX, 4DX.'],
                'trang_thai' => 'Còn hiệu lực',
                'da_luu' => true,
            ]);
            $this->pricingRepo->setSavedVoucherForCustomer($maKh, $code, true);

            $this->customerRepo->addPointActivity($card->ma_the, "Đổi voucher {$label}", -$pointsCost, $expiryDate->format('d/m/Y'));

            return ['ok' => true, 'message' => "Đổi {$pointsCost} điểm lấy Voucher {$code} thành công!", 'code' => $code];
        });
    }

    public function saveMovie(array $input): Phim
    {
        $maPhim = $input['ma_phim'] ?: $this->nextMovieCode();
        $existing = Phim::find($maPhim);
        $release = CgvFormat::parseDate($input['ngay_khoi_chieu'] ?? null, $existing?->ngay_khoi_chieu?->format('Y-m-d') ?? '2026-12-01')
            ?? '2026-12-01';

        $statusRaw = (string) ($input['trang_thai'] ?? $existing?->getRawTrangThai() ?? 'Đang chiếu');
        $status = str_contains($statusRaw, 'Sắp')
            ? 'Sắp chiếu'
            : (str_contains($statusRaw, 'Ngừng') ? 'Ngừng chiếu' : 'Đang chiếu');

        $excludedFromAuto = array_key_exists('loai_bo_tu_phan_loai', $input)
            ? filter_var($input['loai_bo_tu_phan_loai'], FILTER_VALIDATE_BOOL)
            : (bool) ($existing?->loai_bo_tu_phan_loai ?? false);
        if ($status === 'Ngừng chiếu') {
            $excludedFromAuto = true;
        }
        if (Phim::isAutoClassifyEnabled() && ! $excludedFromAuto) {
            $today = Carbon::today('Asia/Ho_Chi_Minh');
            $releaseDay = Carbon::parse($release, 'Asia/Ho_Chi_Minh')->startOfDay();
            $status = $releaseDay->gt($today) ? 'Sắp chiếu' : 'Đang chiếu';
        }

        $trailerUrl = array_key_exists('trailer_url', $input)
            ? (trim((string) ($input['trailer_url'] ?? '')) ?: null)
            : $existing?->trailer_url;
        if ($trailerUrl && CgvFormat::trailerEmbed($trailerUrl)['kind'] !== 'video') {
            $trailerUrl = null;
        }

        $requestedMode = (string) ($input['hero_media_mode'] ?? $existing?->hero_media_mode ?? 'image');
        $heroMediaMode = ($requestedMode === 'video' && $trailerUrl) ? 'video' : 'image';

        $rawFormats = $input['dinh_dang_ho_tro'] ?? null;
        if (is_string($rawFormats)) {
            $formats = array_values(array_filter(array_map('trim', explode(',', $rawFormats))));
        } elseif (is_array($rawFormats)) {
            $formats = array_values(array_filter(array_map('trim', $rawFormats)));
        } else {
            $formats = $existing?->dinh_dang_ho_tro ?? ['2D Phụ đề', '3D', 'IMAX', '4DX'];
        }
        if (empty($formats)) {
            $formats = ['2D Phụ đề', 'IMAX'];
        }

        $tagline = array_key_exists('tagline', $input)
            ? (trim((string) $input['tagline']) ?: ($existing?->tagline ?? 'Trải nghiệm điện ảnh đỉnh cao tại CGV.'))
            : ($existing?->tagline ?? 'Trải nghiệm điện ảnh đỉnh cao tại CGV.');
        $tomTat = array_key_exists('tom_tat', $input)
            ? (trim((string) $input['tom_tat']) ?: ($existing?->tom_tat ?? 'Tác phẩm mới cập nhật trong hệ thống CGV Cinemas.'))
            : ($existing?->tom_tat ?? 'Tác phẩm mới cập nhật trong hệ thống CGV Cinemas.');
        $daoDien = array_key_exists('dao_dien', $input)
            ? (trim((string) $input['dao_dien']) ?: 'Đang cập nhật')
            : ($existing?->dao_dien ?? 'Đang cập nhật');
        $dienVien = array_key_exists('dien_vien', $input)
            ? (trim((string) $input['dien_vien']) ?: 'Đang cập nhật')
            : ($existing?->dien_vien ?? 'Đang cập nhật');
        $poster = ! empty($input['poster']) ? trim((string) $input['poster']) : ($existing?->poster ?? '/images/lat-mat-8-poster.jpg');
        $hero = ! empty($input['hero']) ? trim((string) $input['hero']) : ($existing?->hero ?? '/images/lat-mat-8-hero.jpg');

        return $this->phimRepo->upsert([
            'ma_phim' => $maPhim,
            'ten_phim' => $input['ten_phim'],
            'tagline' => $tagline,
            'tom_tat' => $tomTat,
            'the_loai' => $input['the_loai'],
            'thoi_luong' => max(1, (int) preg_replace('/\D/', '', (string) $input['thoi_luong'])),
            'nhan_do_tuoi' => $input['nhan_do_tuoi'],
            'ngon_ngu' => trim((string) ($input['ngon_ngu'] ?? '')) ?: ($existing?->ngon_ngu ?? 'Phụ đề Tiếng Việt'),
            'ngay_khoi_chieu' => $release,
            'dao_dien' => $daoDien,
            'dien_vien' => $dienVien,
            'dinh_dang_ho_tro' => $formats,
            'poster' => $poster,
            'hero' => $hero,
            'trailer_duration' => $existing?->trailer_duration ?? '02:00',
            'trailer_url' => $trailerUrl,
            'hero_media_mode' => $heroMediaMode,
            'trang_thai' => $status,
            'loai_bo_tu_phan_loai' => $excludedFromAuto,
        ]);
    }

    public function syncMovieAutoStatuses(): int
    {
        $updated = 0;
        foreach (Phim::orderBy('ma_phim')->get() as $mv) {
            if ($mv->isExcludedFromAutoClassify()) {
                continue;
            }
            $computed = $mv->computeStatusByReleaseDate();
            if ($mv->getRawTrangThai() !== $computed) {
                $mv->update(['trang_thai' => $computed]);
                $updated++;
            }
        }

        return $updated;
    }

    public function nextCinemaCode(): string
    {
        $next = RapChieu::count() + 1;
        $code = 'RAP'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
        while (RapChieu::find($code)) {
            $next++;
            $code = 'RAP'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
        }

        return $code;
    }

    public function nextMemberCode(): string
    {
        $next = KhachHang::count() + 1;
        $code = 'KH'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
        while (KhachHang::find($code)) {
            $next++;
            $code = 'KH'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
        }

        return $code;
    }

    /**
     * Ngưỡng điểm tương ứng cho Gold Member và VIP (suy từ THAM_SO, không ràng buộc điều kiện chi tiêu).
     *
     * @return array{goldPoints: int, vipPoints: int, vndPerPoint: int}
     */
    public function pointTierThresholds(): array
    {
        $vndPerPoint = max(1, ThamSo::intValue('LOYALTY_VND_PER_POINT', 10000));
        $goldPoints = max(1, (int) ceil(ThamSo::intValue('NGUONG_GOLD', 4000000) / $vndPerPoint));
        $vipPoints = max($goldPoints + 1, (int) ceil(ThamSo::intValue('NGUONG_VIP', 10000000) / $vndPerPoint));

        return [
            'goldPoints' => $goldPoints,
            'vipPoints' => $vipPoints,
            'vndPerPoint' => $vndPerPoint,
        ];
    }

    public function resolveTierByPoints(int $points): string
    {
        $t = $this->pointTierThresholds();
        if ($points >= $t['vipPoints']) {
            return 'VIP';
        }
        if ($points >= $t['goldPoints']) {
            return 'Gold Member';
        }

        return 'Member';
    }

    /**
     * Xét hạng thẻ hội viên theo điểm tích lũy (không cần điều kiện chi tiêu hay khóa U22).
     *
     * @return array{ok: bool, tier: string, message: string}
     */
    public function recalculateMemberTier(string $maKh, ?int $overridePoints = null): array
    {
        $kh = $this->customerRepo->findCustomerWithCard($maKh);
        $card = $kh?->theHoiVien;
        if (! $card) {
            return ['ok' => false, 'tier' => 'Member', 'message' => 'Hội viên chưa có thẻ tích điểm.'];
        }

        $points = $overridePoints !== null ? max(0, $overridePoints) : max(0, (int) $card->diem_tich_luy);
        $vipMin = ThamSo::intValue('NGUONG_VIP', 10000000);
        $newTier = $this->resolveTierByPoints($points);

        $card->update([
            'diem_tich_luy' => $points,
            'hang_the' => $newTier,
            'nguong_vip' => $vipMin,
        ]);

        return [
            'ok' => true,
            'tier' => $newTier,
            'message' => "Đã xét hạng thẻ {$kh->ho_ten}: {$newTier} (".number_format($points, 0, ',', '.').' điểm).',
        ];
    }

    public function nextMovieCode(): string
    {
        $next = Phim::count() + 1;
        $code = 'PH'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
        while (Phim::find($code)) {
            $next++;
            $code = 'PH'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
        }

        return $code;
    }

    public function nextRoomCode(): string
    {
        $next = PhongChieu::count() + 1;
        $code = 'P'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
        while (PhongChieu::find($code)) {
            $next++;
            $code = 'P'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
        }

        return $code;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteRoom(string $maPhong): array
    {
        if (PhongChieu::count() <= 1) {
            return ['ok' => false, 'message' => 'Cần giữ lại ít nhất 1 phòng chiếu trong rạp.'];
        }
        $room = PhongChieu::find($maPhong);
        if (! $room) {
            return ['ok' => false, 'message' => 'Không tìm thấy phòng chiếu cần xóa.'];
        }
        if (SuatChieu::where('ma_phong', $maPhong)->exists()) {
            return ['ok' => false, 'message' => "Không thể xóa {$room->ten_phong} vì vẫn còn suất chiếu đang mở."];
        }

        $this->roomRepo->deleteRoom($maPhong);

        return ['ok' => true, 'message' => "Đã xóa {$room->ten_phong} ({$room->ma_phong})."];
    }

    public function paintSeat(string $maPhong, string $seatCode, string $brush): void
    {
        $clean = strtoupper(trim($seatCode));
        $hang = substr($clean, 0, 1);
        $room = PhongChieu::findOrFail($maPhong);

        // Nếu chỉ truyền ký tự hàng (VD: "C"), áp dụng cọ cho toàn bộ hàng đó
        if (strlen($clean) === 1) {
            $seats = $room->ghes()->where('hang_ghe', $hang)->get();
            foreach ($seats as $seat) {
                $this->applyBrushToSeat($maPhong, $hang, (int) $seat->so_thu_tu, $seat->loai_ghe, $seat->trang_thai, $brush);
            }

            return;
        }

        $stt = (int) substr($clean, 1);
        $seat = $room->ghes()->where('hang_ghe', $hang)->where('so_thu_tu', $stt)->firstOrFail();
        $this->applyBrushToSeat($maPhong, $hang, $stt, $seat->loai_ghe, $seat->trang_thai, $brush);
    }

    private function applyBrushToSeat(
        string $maPhong,
        string $hang,
        int $stt,
        string $currentType,
        string $currentStatus,
        string $brush
    ): void {
        if ($brush === 'maintenance') {
            $nextStatus = $currentStatus === 'Bảo trì' ? 'Hoạt động' : 'Bảo trì';
            $this->roomRepo->updateSeat($maPhong, $hang, $stt, $currentType, $nextStatus);

            return;
        }

        $loai = match ($brush) {
            'vip' => 'VIP',
            'sweetbox' => 'Sweetbox',
            default => 'Thường',
        };
        $this->roomRepo->updateSeat($maPhong, $hang, $stt, $loai, 'Hoạt động');
    }

    /**
     * Số liệu báo cáo, lọc theo rạp/ngày/ca/kênh bán và tra mã đơn chờ từ DB thực (VH04).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildReportAnalytics(array $filters = []): array
    {
        $cinemaFilter = trim((string) ($filters['cinema'] ?? 'ALL'));
        $shiftFilter = trim((string) ($filters['shift'] ?? 'Tất cả các ca'));
        $channelFilter = trim((string) ($filters['channel'] ?? 'ALL'));
        $dateFrom = $this->showtimeRepo->normalizeDateYmd($filters['date_from'] ?? ($filters['date'] ?? null));
        $dateTo = $this->showtimeRepo->normalizeDateYmd($filters['date_to'] ?? ($filters['date'] ?? null));
        $pendingQuery = mb_strtolower(trim((string) ($filters['pending_q'] ?? '')));

        $orders = DonHang::with(['suatChieu.phim', 'suatChieu.phongChieu.rapChieu', 'nhanVien.rapChieu', 'ves', 'giaoDichs', 'giaoDichChiTiets'])
            ->orderByDesc('thoi_gian_tao')
            ->get();

        $orderRepo = app(\App\Repositories\DonHangVeRepository::class);
        foreach ($orders as $ord) {
            $ord->setAttribute('display_status', $orderRepo->resolveTicketDisplayStatus($ord));
        }

        $matchesOrder = function (DonHang $don) use ($cinemaFilter, $shiftFilter, $channelFilter, $dateFrom, $dateTo): bool {
            $rapObj = $don->suatChieu?->phongChieu?->rapChieu ?? $don->nhanVien?->rapChieu;
            $rapName = $rapObj?->ten_rap ?? 'CGV Hùng Vương Plaza';
            $rapCode = $rapObj?->ma_rap ?? 'RAP01';

            if ($cinemaFilter !== '' && strtoupper($cinemaFilter) !== 'ALL' && $cinemaFilter !== 'Tất cả rạp') {
                if ($rapName !== $cinemaFilter && $rapCode !== $cinemaFilter) {
                    return false;
                }
            }

            if ($channelFilter !== '' && strtoupper($channelFilter) !== 'ALL' && $channelFilter !== 'Tất cả kênh') {
                if ($don->kenh_ban !== $channelFilter) {
                    return false;
                }
            }

            $createdVn = ($don->thoi_gian_tao ?? $don->created_at)?->copy()->timezone('Asia/Ho_Chi_Minh');
            if ($createdVn) {
                $dYmd = $createdVn->format('Y-m-d');
                if ($dateFrom && $dYmd < $dateFrom) {
                    return false;
                }
                if ($dateTo && $dYmd > $dateTo) {
                    return false;
                }

                if ($shiftFilter === 'Ca sáng' && $createdVn->hour >= 14) {
                    return false;
                }
                if ($shiftFilter === 'Ca tối' && $createdVn->hour < 14) {
                    return false;
                }
            }

            return true;
        };

        $filteredOrders = $orders->filter($matchesOrder)->values();
        $settledOrders = $filteredOrders->filter(function (DonHang $d): bool {
            if (in_array($d->trang_thai, [
                DonHang::STATUS_PAID,
                DonHang::STATUS_PARTIAL_REFUND,
                DonHang::STATUS_REFUNDED,
                DonHang::STATUS_NEEDS_REFUND,
            ], true)) {
                return true;
            }

            // Legacy Đã hủy chỉ tính vào đối soát nếu thực sự có hoàn tiền (không tính đơn giữ ghế chưa thanh toán bị hủy)
            return $d->trang_thai === DonHang::STATUS_CANCELLED && (int) $d->so_tien_da_hoan > 0;
        })->values();

        $pendingOrders = $orders->filter(function (DonHang $d) use ($cinemaFilter, $pendingQuery): bool {
            if (! in_array($d->trang_thai, [DonHang::STATUS_PENDING, DonHang::STATUS_PENDING_GATEWAY, DonHang::STATUS_NEEDS_REFUND], true)) {
                return false;
            }
            $rapObj = $d->suatChieu?->phongChieu?->rapChieu;
            if ($pendingQuery !== '') {
                $hay = mb_strtolower(
                    $d->ma_don.' '.($d->ma_tra_cuu_cong ?? '').' '.($d->ten_nguoi_giu ?? '').' '.($d->email_nhan_ve ?? '').' '.($d->ma_ve_hien_thi ?? '').' '.($d->ma_yeu_cau ?? '')
                );
                if (! str_contains($hay, $pendingQuery)) {
                    return false;
                }
            } elseif ($cinemaFilter !== '' && strtoupper($cinemaFilter) !== 'ALL' && $cinemaFilter !== 'Tất cả rạp') {
                if ($rapObj && $rapObj->ten_rap !== $cinemaFilter && $rapObj->ma_rap !== $cinemaFilter) {
                    return false;
                }
            }

            return true;
        })->values();

        $grossRevenue = 0;
        $ticketRevenue = 0;
        $comboRevenue = 0;
        $discountTotal = 0;
        $refundTotal = 0;
        $refundCount = 0;
        $fullRefundCount = 0;
        $partialRefundCount = 0;
        $pendingRefundCount = 0;
        $pendingRefundTotal = 0;
        $onlineRevenue = 0;
        $onlineCount = 0;
        $posRevenue = 0;
        $posCount = 0;
        $ticketsSold = 0;
        $movieTotals = [];

        foreach ($settledOrders as $o) {
            if ($o->needsRefund()) {
                $pendingRefundCount++;
                $pendingRefundTotal += (int) ($o->so_tien_can_hoan ?: $o->tong_thanh_toan);
                continue;
            }

            if ($o->isFullyRefunded()) {
                $refundedAmt = (int) ($o->so_tien_da_hoan ?: $o->tong_thanh_toan);
                $refundTotal += $refundedAmt;
                $refundCount++;
                $fullRefundCount++;
                continue;
            }

            $paidAmt = (int) $o->tong_thanh_toan;
            $partialRefAmt = $o->isPartiallyRefunded() ? (int) $o->so_tien_da_hoan : 0;
            $effectiveAmt = max(0, $paidAmt - $partialRefAmt);

            $grossRevenue += $paidAmt;
            $ticketRevenue += (int) $o->tong_tien_ve;
            $comboRevenue += (int) $o->tong_tien_combo;
            $discountTotal += (int) $o->tien_giam_gia;

            if ($partialRefAmt > 0) {
                $refundTotal += $partialRefAmt;
                $refundCount++;
                $partialRefundCount++;
            }

            $activeSeats = $o->ves->whereIn('trang_thai', ['Đã bán', 'Đã sử dụng'])->count();
            $seatCount = $activeSeats > 0
                ? $activeSeats
                : ($o->ghe_tom_tat ? max(0, count(array_filter(explode(',', (string) $o->ghe_tom_tat))) - (int) $o->so_ve_da_hoan) : 0);
            $ticketsSold += $seatCount;

            if ($o->kenh_ban === 'Quầy') {
                $posRevenue += $effectiveAmt;
                $posCount++;
            } else {
                $onlineRevenue += $effectiveAmt;
                $onlineCount++;
            }

            $mvName = $o->suatChieu?->phim?->ten_phim ?? ($o->tong_tien_ve > 0 ? 'Vé lẻ' : 'Bắp nước F&B');
            $movieTotals[$mvName] = ($movieTotals[$mvName] ?? 0) + $effectiveAmt;
        }

        $netRevenue = max(0, $grossRevenue - $refundTotal);

        // Lấp đầy theo phòng lọc theo rạp
        $showtimes = SuatChieu::with(['phongChieu.rapChieu', 'ves'])
            ->get()
            ->filter(function (SuatChieu $st) use ($cinemaFilter, $dateFrom, $dateTo): bool {
                $rap = $st->phongChieu?->rapChieu;
                if ($cinemaFilter !== '' && strtoupper($cinemaFilter) !== 'ALL' && $cinemaFilter !== 'Tất cả rạp') {
                    if ($rap?->ten_rap !== $cinemaFilter && $rap?->ma_rap !== $cinemaFilter) {
                        return false;
                    }
                }
                if ($dateFrom && $st->ngay_chieu->format('Y-m-d') < $dateFrom) {
                    return false;
                }
                if ($dateTo && $st->ngay_chieu->format('Y-m-d') > $dateTo) {
                    return false;
                }

                return true;
            });

        $byRoom = $showtimes->groupBy('ma_phong');
        $roomOccupancy = [];
        $totalSeatsAvailAll = 0;
        $totalSeatsSoldAll = 0;
        foreach ($byRoom as $roomCode => $roomShows) {
            $firstRoom = $roomShows->first()->phongChieu;
            $roomShowsCount = $roomShows->count();
            $roomCap = 0;
            $roomSold = 0;
            $roomRev = 0;
            foreach ($roomShows as $st) {
                $roomCap += $st->ves->count() ?: (int) ($firstRoom?->so_ghe ?? 0);
                $soldSt = $st->ves->whereIn('trang_thai', ['Đã bán', 'Đã sử dụng']);
                $roomSold += $soldSt->count();
                $roomRev += (int) $soldSt->sum('gia_ban');
            }
            $totalSeatsAvailAll += $roomCap;
            $totalSeatsSoldAll += $roomSold;
            $pct = $roomCap > 0 ? round(($roomSold / $roomCap) * 100, 1) : 0.0;
            $roomOccupancy[] = [
                'name' => $roomCode.' · '.($firstRoom?->dinh_dang_phong ?? '2D'),
                'shows' => $roomShowsCount.' suất',
                'sold' => number_format($roomSold, 0, ',', '.'),
                'percent' => $pct,
                'revenue' => \App\Support\CgvFormat::vnd($roomRev),
                'detail' => "{$roomSold} vé / {$roomShowsCount} suất ({$firstRoom?->rapChieu?->ten_rap})",
                'highlight' => $pct >= 20.0,
            ];
        }
        usort($roomOccupancy, fn ($a, $b) => $b['percent'] <=> $a['percent']);
        $avgOccupancy = $totalSeatsAvailAll > 0 ? round(($totalSeatsSoldAll / $totalSeatsAvailAll) * 100, 1) : 0.0;

        $colors = ['bg-[#D92D43]', 'bg-[#1F2436]', 'bg-[#262B3D]', 'bg-[#A9B2C6]'];
        arsort($movieTotals);
        $chartBars = [];
        $cIdx = 0;
        foreach (array_slice($movieTotals, 0, 4, true) as $label => $amt) {
            $chartBars[] = [
                'label' => $label,
                'value' => round($amt / 1000, 1),
                'rawVnd' => $amt,
                'color' => $colors[$cIdx % 4],
            ];
            $cIdx++;
        }
        if (count($chartBars) === 0) {
            $chartBars = [
                ['label' => 'Chưa có giao dịch', 'value' => 0, 'rawVnd' => 0, 'color' => 'bg-[#A9B2C6]'],
            ];
        }

        return [
            'kpis' => [
                'grossRevenue' => $grossRevenue,
                'ticketRevenue' => $ticketRevenue,
                'comboRevenue' => $comboRevenue,
                'discountTotal' => $discountTotal,
                'refundTotal' => $refundTotal,
                'refundCount' => $refundCount,
                'fullRefundCount' => $fullRefundCount,
                'partialRefundCount' => $partialRefundCount,
                'pendingRefundCount' => $pendingRefundCount,
                'pendingRefundTotal' => $pendingRefundTotal,
                'netRevenue' => $netRevenue,
                'ticketsSold' => $ticketsSold,
                'onlineRevenue' => $onlineRevenue,
                'onlineCount' => $onlineCount,
                'posRevenue' => $posRevenue,
                'posCount' => $posCount,
                'showtimeCount' => $showtimes->count(),
                'avgOccupancy' => $avgOccupancy,
            ],
            'liveBreakdown' => [
                'ticketRevenue' => CgvFormat::vnd($ticketRevenue),
                'fbRevenue' => CgvFormat::vnd($comboRevenue),
                'orderCount' => $settledOrders->whereIn('trang_thai', [DonHang::STATUS_PAID, DonHang::STATUS_PARTIAL_REFUND])->count(),
                'showtimesCount' => $showtimes->count(),
            ],
            'transactions' => $settledOrders,
            'pendingOrders' => $pendingOrders,
            'chartBars' => $chartBars,
            'roomOccupancy' => array_slice($roomOccupancy, 0, 6),
        ];
    }
}
