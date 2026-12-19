<?php

namespace App\Repositories;

use App\Models\Ghe;
use App\Models\SuatChieu;
use App\Models\Ve;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tầng truy cập dữ liệu (DAL / DB): Suất chiếu, lọc theo rạp/ngày/phim và trạng thái ghế theo suất.
 */
class SuatChieuRepository
{
    public function __construct(private BangGiaKhuyenMaiRepository $pricingRepo) {}

    public function allWithRelations(): Collection
    {
        $counts = Ve::selectRaw("ma_suat, SUM(CASE WHEN trang_thai = 'Trống' THEN 1 ELSE 0 END) as avail_cnt, COUNT(*) as total_cnt")
            ->groupBy('ma_suat')
            ->get()
            ->keyBy('ma_suat');

        $availTypesByShowtime = Ve::query()
            ->join('ghe', 've.ma_ghe', '=', 'ghe.ma_ghe')
            ->where('ve.trang_thai', 'Trống')
            ->selectRaw('ve.ma_suat, ghe.loai_ghe')
            ->groupBy('ve.ma_suat', 'ghe.loai_ghe')
            ->get()
            ->groupBy('ma_suat')
            ->map(fn ($rows) => $rows->pluck('loai_ghe')->values()->all());

        $pricingRules = $this->pricingRepo->allPricingRules();

        return SuatChieu::with(['phim', 'phongChieu.rapChieu'])
            ->orderBy('bat_dau')
            ->get()
            ->each(function (SuatChieu $st) use ($counts, $availTypesByShowtime, $pricingRules) {
                $row = $counts->get($st->ma_suat);
                $avail = (int) ($row->avail_cnt ?? 0);
                $total = (int) ($st->phongChieu?->so_ghe ?: ($row->total_cnt ?? 0));
                $seatTypes = $availTypesByShowtime->get($st->ma_suat, []);
                $minPrice = $this->pricingRepo->resolveLowestApplicablePrice($st, $seatTypes, $pricingRules);

                $st->setAttribute('available_seats', $avail);
                $st->setAttribute('total_seats', $total);
                $st->setAttribute('min_price', $minPrice);
            });
    }

    public function findDetailed(string $maSuat): SuatChieu
    {
        $st = SuatChieu::with(['phim', 'phongChieu.rapChieu', 'phongChieu.ghes'])
            ->findOrFail($maSuat);

        $avail = Ve::where('ma_suat', $st->ma_suat)->where('trang_thai', 'Trống')->count();
        $total = $st->phongChieu?->so_ghe ?: Ve::where('ma_suat', $st->ma_suat)->count();
        $availTypes = Ve::query()
            ->join('ghe', 've.ma_ghe', '=', 'ghe.ma_ghe')
            ->where('ve.ma_suat', $st->ma_suat)
            ->where('ve.trang_thai', 'Trống')
            ->distinct()
            ->pluck('ghe.loai_ghe')
            ->all();
        if (count($availTypes) === 0 && $st->phongChieu) {
            $availTypes = $st->phongChieu->ghes->pluck('loai_ghe')->unique()->values()->all();
        }
        $minPrice = $this->pricingRepo->resolveLowestApplicablePrice($st, $availTypes);

        $st->setAttribute('available_seats', $avail);
        $st->setAttribute('total_seats', $total);
        $st->setAttribute('min_price', $minPrice);

        return $st;
    }

    /**
     * Lọc danh sách suất chiếu theo rạp, ngày (Y-m-d), phim và định dạng (PH04, PH05).
     */
    public function filterShowtimes(
        ?string $cinemaName = null,
        ?string $date = null,
        ?string $movieId = null,
        ?string $format = 'ALL'
    ): Collection {
        $normalizedDate = $this->normalizeDateYmd($date);

        return $this->allWithRelations()
            ->filter(function (SuatChieu $st) use ($cinemaName, $normalizedDate, $movieId, $format) {
                if ($movieId && $st->ma_phim !== $movieId) {
                    return false;
                }
                if ($cinemaName && $cinemaName !== 'ALL') {
                    $rapName = $st->phongChieu?->rapChieu?->ten_rap;
                    if ($rapName !== $cinemaName) {
                        return false;
                    }
                }
                if ($normalizedDate && $st->ngay_chieu->format('Y-m-d') !== $normalizedDate) {
                    return false;
                }
                if ($format && $format !== 'ALL') {
                    $stFmt = $st->dinh_dang_chieu;
                    if ($stFmt !== $format && ! str_contains($stFmt, $format)) {
                        return false;
                    }
                }

                return true;
            })
            ->values();
    }

    /**
     * Danh sách các ngày chiếu tính từ "Hôm nay" theo múi giờ Việt Nam (NG01, PH04).
     *
     * @return array<int, array{key: string, weekday: string, short: string, isToday: bool, label: string, inputDate: string}>
     */
    public function discoveryDateOptions(int $days = 7): array
    {
        $today = Carbon::today('Asia/Ho_Chi_Minh');
        $options = [];
        $weekdays = [
            0 => 'CN',
            1 => 'Th 2',
            2 => 'Th 3',
            3 => 'Th 4',
            4 => 'Th 5',
            5 => 'Th 6',
            6 => 'Th 7',
        ];

        for ($i = 0; $i < $days; $i++) {
            $d = $today->copy()->addDays($i);
            $short = $d->format('d/m');
            $weekday = $weekdays[$d->dayOfWeek] ?? '';
            $isToday = $i === 0;
            $label = $isToday
                ? "{$short} · Hôm nay ({$weekday})"
                : "{$weekday} · {$short}";

            $options[] = [
                'key' => $d->format('Y-m-d'),
                'weekday' => $weekday,
                'short' => $short,
                'isToday' => $isToday,
                'label' => $label,
                'inputDate' => $d->format('d/m/Y'),
            ];
        }

        return $options;
    }

    /**
     * Tìm ngày gần nhất còn suất mở bán của phim tại rạp (NG03).
     */
    public function findNearestOpenDateForMovieAtCinema(
        string $movieId,
        string $cinemaName,
        ?string $afterOrNearDateYmd = null,
        string $formatFilter = 'ALL'
    ): ?array {
        $todayYmd = Carbon::today('Asia/Ho_Chi_Minh')->format('Y-m-d');
        $openShows = $this->allWithRelations()
            ->where('ma_phim', $movieId)
            ->filter(function (SuatChieu $st) use ($cinemaName, $todayYmd, $formatFilter) {
                if (! $st->isBookable()) {
                    return false;
                }
                if ($st->ngay_chieu->format('Y-m-d') < $todayYmd) {
                    return false;
                }
                if ($cinemaName !== 'ALL' && $st->phongChieu?->rapChieu?->ten_rap !== $cinemaName) {
                    return false;
                }
                if ($formatFilter !== 'ALL' && $st->dinh_dang_chieu !== $formatFilter && ! str_contains($st->dinh_dang_chieu, $formatFilter)) {
                    return false;
                }

                return true;
            })
            ->values();

        if ($openShows->isEmpty()) {
            return null;
        }

        $targetDate = $afterOrNearDateYmd && $afterOrNearDateYmd >= $todayYmd ? $afterOrNearDateYmd : $todayYmd;
        $differentDates = $openShows
            ->map(fn (SuatChieu $st) => $st->ngay_chieu->format('Y-m-d'))
            ->unique()
            ->filter(fn (string $d) => $d !== $targetDate)
            ->sortBy(fn (string $d) => abs(Carbon::parse($d)->diffInDays(Carbon::parse($targetDate))))
            ->values();

        $nearest = $differentDates->first();
        if (! $nearest) {
            return null;
        }

        return [
            'key' => $nearest,
            'formatted' => Carbon::parse($nearest, 'Asia/Ho_Chi_Minh')->format('d/m/Y'),
        ];
    }

    public function normalizeDateYmd(?string $date): ?string
    {
        $clean = trim((string) $date);
        if ($clean === '' || strtoupper($clean) === 'ALL') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
            return $clean;
        }
        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $clean)) {
            return Carbon::createFromFormat('d/m/Y', $clean, 'Asia/Ho_Chi_Minh')->format('Y-m-d');
        }
        if (preg_match('/^\d{2}\/\d{2}$/', $clean)) {
            $today = Carbon::today('Asia/Ho_Chi_Minh');

            return Carbon::createFromFormat('d/m/Y', $clean.'/'.$today->year, 'Asia/Ho_Chi_Minh')->format('Y-m-d');
        }

        return null;
    }

    /**
     * Kiểm tra xung đột lịch chiếu theo RB1 (tính cả suất vắt qua nửa đêm và khoảng nghỉ Δ phút).
     */
    public function findConflictingShowtime(
        string $maPhong,
        Carbon $start,
        Carbon $end,
        int $cleanupMinutes,
        ?string $excludeMaSuat = null
    ): ?SuatChieu {
        $candidates = SuatChieu::with('phim')
            ->where('ma_phong', $maPhong)
            ->when($excludeMaSuat, fn ($q) => $q->where('ma_suat', '!=', $excludeMaSuat))
            ->get();

        foreach ($candidates as $existing) {
            $exStart = $existing->bat_dau;
            $exEndWithClean = $existing->ket_thuc->copy()->addMinutes($cleanupMinutes);
            $newEndWithClean = $end->copy()->addMinutes($cleanupMinutes);

            if ($start->lt($exEndWithClean) && $exStart->lt($newEndWithClean)) {
                return $existing;
            }
        }

        return null;
    }

    public function createWithTickets(array $showtimeData): SuatChieu
    {
        return DB::transaction(function () use ($showtimeData) {
            $suat = SuatChieu::create($showtimeData);
            $seats = Ghe::where('ma_phong', $suat->ma_phong)->get();
            $tickets = [];
            foreach ($seats as $seat) {
                $code = $seat->hang_ghe.$seat->so_thu_tu;
                $tickets[] = [
                    'ma_ve' => $suat->ma_suat.'-'.$code,
                    'ma_suat' => $suat->ma_suat,
                    'ma_ghe' => $seat->ma_ghe,
                    'ma_bang_gia' => $suat->ma_bang_gia,
                    'ma_don' => null,
                    'ma_nv_soat' => null,
                    'trang_thai' => $seat->trang_thai === 'Bảo trì' ? 'Đã hủy' : 'Trống',
                    'gia_ban' => $suat->gia_co_ban,
                    'ma_qr' => null,
                ];
            }
            foreach (array_chunk($tickets, 60) as $chunk) {
                Ve::insert($chunk);
            }

            return $suat;
        });
    }

    public function updateShowtime(string $maSuat, array $attributes): SuatChieu
    {
        $suat = SuatChieu::findOrFail($maSuat);
        $suat->fill($attributes);
        $suat->save();

        return $suat->fresh(['phim', 'phongChieu.rapChieu']);
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteShowtime(string $maSuat): array
    {
        $suat = SuatChieu::find($maSuat);
        if (! $suat) {
            return ['ok' => false, 'message' => 'Không tìm thấy suất chiếu cần xóa.'];
        }
        $hasSold = Ve::where('ma_suat', $maSuat)
            ->whereIn('trang_thai', ['Đã bán', 'Đã sử dụng', 'Đang giữ'])
            ->exists();
        if ($hasSold) {
            return ['ok' => false, 'message' => "Không thể xóa suất {$maSuat} vì đã có vé bán ra."];
        }
        DB::transaction(function () use ($maSuat, $suat) {
            Ve::where('ma_suat', $maSuat)->delete();
            $suat->delete();
        });

        return ['ok' => true, 'message' => "Đã xóa suất chiếu {$maSuat}."];
    }
}
