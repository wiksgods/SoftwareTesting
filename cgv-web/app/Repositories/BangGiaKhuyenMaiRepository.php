<?php

namespace App\Repositories;

use App\Models\BangGia;
use App\Models\BienBanBanGiaoCa;
use App\Models\ChiTietCombo;
use App\Models\Combo;
use App\Models\DonHang;
use App\Models\KhachHang;
use App\Models\SuatChieu;
use App\Models\ThamSo;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tầng truy cập dữ liệu (DAL / DB): Bảng giá, Combo, Voucher, Tham số & Biên bản đối soát ca.
 */
class BangGiaKhuyenMaiRepository
{
    public function allPricingRules(): Collection
    {
        return BangGia::orderBy('ma_bang_gia')->get();
    }

    public function filterPricingRules(?string $dayType = null, ?string $format = null, ?string $seatType = null): Collection
    {
        return BangGia::orderBy('ma_bang_gia')
            ->get()
            ->filter(function (BangGia $bg) use ($dayType, $format, $seatType) {
                if ($dayType && ! in_array($dayType, ['ALL', 'Tất cả ngày'], true) && $bg->loai_ngay !== $dayType) {
                    return false;
                }
                if ($format && ! in_array($format, ['ALL', 'Tất cả định dạng'], true) && $bg->dinh_dang !== $format) {
                    return false;
                }
                if ($seatType && ! in_array($seatType, ['ALL', 'Tất cả loại ghế', 'Loại ghế: Tất cả'], true) && $bg->loai_ghe !== $seatType) {
                    return false;
                }

                return true;
            })
            ->values();
    }

    public function findDuplicatePricingRule(
        string $loaiGhe,
        string $dinhDang,
        string $loaiNgay,
        string $khungGio,
        ?string $excludeMaBg = null
    ): ?BangGia {
        return BangGia::where('loai_ghe', $loaiGhe)
            ->where('dinh_dang', $dinhDang)
            ->where('loai_ngay', $loaiNgay)
            ->where('khung_gio', $khungGio)
            ->when($excludeMaBg, fn ($q) => $q->where('ma_bang_gia', '!=', $excludeMaBg))
            ->first();
    }

    public function deletePricingRule(string $maBangGia): bool
    {
        return (bool) BangGia::where('ma_bang_gia', $maBangGia)->delete();
    }

    public function resolveSeatPrice(
        string $seatType,
        string $format,
        string $dayType = 'Cuối tuần',
        string $timeSlot = 'Sau 17:00',
        int $fallback = 135000,
        ?Collection $cachedRules = null,
        ?string $showDateYmd = null
    ): int {
        $shortFmt = str_contains($format, 'IMAX') ? 'IMAX' : (str_contains($format, '4DX') ? '4DX' : (str_contains($format, '3D') ? '3D' : '2D'));
        $targetDate = $showDateYmd ?: \Carbon\Carbon::today('Asia/Ho_Chi_Minh')->format('Y-m-d');

        $candidates = $cachedRules !== null
            ? $cachedRules->filter(fn (BangGia $bg) => $bg->loai_ghe === $seatType && $bg->dinh_dang === $shortFmt)
            : BangGia::where('loai_ghe', $seatType)->where('dinh_dang', $shortFmt)->get();

        $active = $candidates->filter(function (BangGia $bg) use ($targetDate): bool {
            if (($bg->trang_thai ?? 'Đang áp dụng') !== 'Đang áp dụng') {
                return false;
            }
            if ($bg->hieu_luc_tu && $targetDate < $bg->hieu_luc_tu->format('Y-m-d')) {
                return false;
            }
            if ($bg->hieu_luc_den && $targetDate > $bg->hieu_luc_den->format('Y-m-d')) {
                return false;
            }

            return true;
        });

        // Ưu tiên quy tắc có phạm vi ngày cụ thể trước, sau đó theo khớp loai_ngay + khung_gio (VH02)
        $ordered = $active->sortByDesc(function (BangGia $bg): int {
            $hasDateBound = ($bg->hieu_luc_tu || $bg->hieu_luc_den) ? 10 : 0;

            return $hasDateBound + ($bg->updated_at?->timestamp ?? 0);
        });

        $rule = $ordered->first(fn (BangGia $bg) => $bg->loai_ngay === $dayType && $bg->khung_gio === $timeSlot)
            ?? $ordered->first(fn (BangGia $bg) => $bg->loai_ngay === $dayType && $bg->khung_gio === 'Cả ngày')
            ?? $ordered->first(fn (BangGia $bg) => $bg->khung_gio === $timeSlot)
            ?? $ordered->first();

        return $rule ? (int) $rule->gia_co_ban : $fallback;
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function resolveScheduleRuleParams(SuatChieu $st): array
    {
        $startVn = $st->bat_dau->copy()->timezone('Asia/Ho_Chi_Minh');
        $dayType = $startVn->isWeekend() ? 'Cuối tuần' : 'Ngày thường';
        $timeSlot = $startVn->hour < 17 ? 'Trước 17:00' : 'Sau 17:00';

        return [$dayType, $timeSlot];
    }

    public function resolveSeatPriceForShowtime(string $seatType, SuatChieu $st, ?Collection $cachedRules = null): int
    {
        [$dayType, $timeSlot] = $this->resolveScheduleRuleParams($st);

        $base = $this->resolveSeatPrice(
            $seatType,
            (string) $st->dinh_dang_chieu,
            $dayType,
            $timeSlot,
            (int) $st->gia_co_ban,
            $cachedRules,
            $st->ngay_chieu?->format('Y-m-d')
        );

        $cinemaSurcharge = (int) ($st->phongChieu?->rapChieu?->phu_thu_rap ?? 0);

        return max(0, $base + $cinemaSurcharge);
    }

    /**
     * Tính mức giá vé thấp nhất đang áp dụng cho suất chiếu dựa trên loại ghế còn trống / phòng (RP02).
     *
     * @param  string[]  $availableSeatTypes
     */
    public function resolveLowestApplicablePrice(SuatChieu $st, array $availableSeatTypes = [], ?Collection $cachedRules = null): int
    {
        $types = count($availableSeatTypes) > 0
            ? array_values(array_unique($availableSeatTypes))
            : ['Thường', 'VIP', 'Sweetbox'];

        $prices = [];
        foreach ($types as $seatType) {
            $prices[] = $this->resolveSeatPriceForShowtime($seatType, $st, $cachedRules);
        }

        return count($prices) > 0 ? min($prices) : (int) $st->gia_co_ban;
    }

    public function upsertPricingRule(array $data): BangGia
    {
        return BangGia::updateOrCreate(['ma_bang_gia' => $data['ma_bang_gia']], $data);
    }

    public function allCombos(?string $search = null): Collection
    {
        return Combo::when($search, function ($q) use ($search) {
            $term = '%'.trim($search).'%';
            $q->where(fn ($sub) => $sub->where('ten_combo', 'like', $term)
                ->orWhere('ma_combo', 'like', $term)
                ->orWhere('mo_ta', 'like', $term));
        })->orderBy('ma_combo')->get();
    }

    public function upsertCombo(array $data): Combo
    {
        return Combo::updateOrCreate(['ma_combo' => $data['ma_combo']], $data);
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteCombo(string $maCombo): array
    {
        $combo = Combo::find($maCombo);
        if (! $combo) {
            return ['ok' => false, 'message' => 'Không tìm thấy combo cần xóa.'];
        }
        if (ChiTietCombo::where('ma_combo', $maCombo)->exists()) {
            $combo->update(['trang_thai' => 'Ngừng bán']);

            return ['ok' => true, 'message' => "Combo {$combo->ten_combo} đã có trong hóa đơn nên được chuyển sang Ngừng bán."];
        }
        $combo->delete();

        return ['ok' => true, 'message' => "Đã xóa combo {$combo->ten_combo}."];
    }

    public function filterVouchers(?string $search = null, ?string $tier = null, ?string $type = null, bool $onlyActive = false): Collection
    {
        return Voucher::orderBy('ma_voucher')
            ->get()
            ->filter(function (Voucher $v) use ($search, $tier, $type, $onlyActive) {
                if ($onlyActive && ($v->trang_thai !== 'Còn hiệu lực' || $v->isExpired())) {
                    return false;
                }
                $okQ = true;
                if ($search) {
                    $needle = mb_strtolower(trim($search));
                    $okQ = str_contains(mb_strtolower($v->ma_voucher.' '.$v->badge.' '.$v->tieu_de), $needle);
                }
                $okTier = true;
                if ($tier && $tier !== 'ALL') {
                    $upperTier = strtoupper($tier);
                    $reqCode = $v->requiredTierCode();
                    $okTier = match ($upperTier) {
                        'VIP' => $reqCode === Voucher::TIER_VIP,
                        'GOLD' => in_array($reqCode, [Voucher::TIER_GOLD, Voucher::TIER_VIP], true),
                        'ALL_MEMBERS' => $reqCode === Voucher::TIER_ALL,
                        default => $reqCode === $upperTier || str_contains(strtoupper($v->badge), $upperTier),
                    };
                }
                $okType = true;
                if ($type && $type !== 'ALL') {
                    $okType = $v->loai_giam === $type;
                }

                return $okQ && $okTier && $okType;
            })
            ->values();
    }

    /**
     * @return string[]
     */
    public function savedVoucherCodesForCustomer(string $maKh): array
    {
        return DB::table('khach_hang_voucher')
            ->where('ma_kh', $maKh)
            ->pluck('ma_voucher')
            ->all();
    }

    public function savedVouchersForCustomer(?KhachHang $customer): Collection
    {
        if (! $customer) {
            return Voucher::whereRaw('1 = 0')->get();
        }

        $savedCodes = $this->savedVoucherCodesForCustomer($customer->ma_kh);
        if (empty($savedCodes)) {
            return Voucher::whereRaw('1 = 0')->get();
        }

        $today = now('Asia/Ho_Chi_Minh')->toDateString();

        return Voucher::whereIn('ma_voucher', $savedCodes)
            ->where('trang_thai', 'Còn hiệu lực')
            ->whereDate('han_su_dung', '>=', $today)
            ->where('so_luot_con_lai', '>', 0)
            ->orderBy('ma_voucher')
            ->get()
            ->filter(fn (Voucher $v) => ! $v->isExpired() && $v->checkEligibility($customer)['ok'])
            ->values();
    }

    public function isVoucherSavedByCustomer(string $maKh, string $maVoucher): bool
    {
        return DB::table('khach_hang_voucher')
            ->where('ma_kh', $maKh)
            ->where('ma_voucher', $maVoucher)
            ->exists();
    }

    public function setSavedVoucherForCustomer(string $maKh, string $maVoucher, bool $saved = true): void
    {
        if (! $saved) {
            DB::table('khach_hang_voucher')
                ->where('ma_kh', $maKh)
                ->where('ma_voucher', $maVoucher)
                ->delete();

            return;
        }

        $now = now();
        DB::table('khach_hang_voucher')->updateOrInsert(
            ['ma_kh' => $maKh, 'ma_voucher' => $maVoucher],
            ['updated_at' => $now, 'created_at' => $now]
        );
    }

    public function toggleSavedVoucherForCustomer(string $maKh, string $maVoucher): bool
    {
        $alreadySaved = $this->isVoucherSavedByCustomer($maKh, $maVoucher);
        $next = ! $alreadySaved;
        $this->setSavedVoucherForCustomer($maKh, $maVoucher, $next);

        return $next;
    }

    public function findVoucher(string $code): ?Voucher
    {
        return Voucher::whereRaw('UPPER(ma_voucher) = ?', [strtoupper(trim($code))])->first();
    }

    public function upsertVoucher(array $data): Voucher
    {
        return Voucher::updateOrCreate(['ma_voucher' => $data['ma_voucher']], $data);
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteVoucher(string $maVoucher): array
    {
        $voucher = $this->findVoucher($maVoucher);
        if (! $voucher) {
            return ['ok' => false, 'message' => 'Không tìm thấy voucher cần xóa.'];
        }
        if (DonHang::where('ma_voucher', $voucher->ma_voucher)->exists()) {
            $voucher->update(['trang_thai' => 'Ngừng áp dụng']);

            return ['ok' => true, 'message' => "Voucher {$voucher->ma_voucher} đã từng được sử dụng nên được chuyển sang Ngừng áp dụng."];
        }
        $voucher->delete();

        return ['ok' => true, 'message' => "Đã xóa voucher {$voucher->ma_voucher}."];
    }

    public function allParameters(): Collection
    {
        return ThamSo::orderBy('ma_tham_so')->get();
    }

    public function allReconciliations(): Collection
    {
        return BienBanBanGiaoCa::with('nhanVienLap')->latest('ngay_doi_soat')->get();
    }

    public function upsertReconciliation(array $data): BienBanBanGiaoCa
    {
        return BienBanBanGiaoCa::updateOrCreate(['ma_bb' => $data['ma_bb']], $data);
    }
}
