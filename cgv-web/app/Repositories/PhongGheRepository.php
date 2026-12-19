<?php

namespace App\Repositories;

use App\Models\Ghe;
use App\Models\PhongChieu;
use App\Models\RapChieu;
use App\Models\Ve;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tầng truy cập dữ liệu (DAL / DB): Cụm rạp, phòng chiếu và sơ đồ ghế.
 */
class PhongGheRepository
{
    public function allCinemas(): Collection
    {
        return RapChieu::withCount('phongChieus')->orderBy('ma_rap')->get();
    }

    public function upsertCinema(array $data): RapChieu
    {
        return RapChieu::updateOrCreate(['ma_rap' => $data['ma_rap']], $data);
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteCinema(string $maRap): array
    {
        if (RapChieu::count() <= 1) {
            return ['ok' => false, 'message' => 'Cần giữ lại ít nhất 1 cụm rạp trong hệ thống.'];
        }
        $cinema = RapChieu::find($maRap);
        if (! $cinema) {
            return ['ok' => false, 'message' => 'Không tìm thấy cụm rạp cần xóa.'];
        }
        if ($cinema->phongChieus()->exists()) {
            return ['ok' => false, 'message' => "Không thể xóa {$cinema->ten_rap} vì vẫn còn phòng chiếu trực thuộc."];
        }
        $cinema->delete();

        return ['ok' => true, 'message' => "Đã xóa cụm rạp {$cinema->ten_rap}."];
    }

    public function allRooms(?string $search = null, ?string $maRap = null): Collection
    {
        return PhongChieu::with(['ghes', 'rapChieu'])
            ->when($maRap && ! in_array($maRap, ['ALL', ''], true), fn ($q) => $q->where('ma_rap', $maRap))
            ->when($search, function ($q) use ($search) {
                $term = '%'.trim($search).'%';
                $q->where(fn ($sub) => $sub->where('ma_phong', 'like', $term)
                    ->orWhere('ten_phong', 'like', $term)
                    ->orWhere('dinh_dang_phong', 'like', $term));
            })
            ->orderBy('ma_phong')
            ->get();
    }

    public function findRoomWithSeats(string $maPhong): PhongChieu
    {
        return PhongChieu::with('ghes')->findOrFail($maPhong);
    }

    public function updateRoom(string $maPhong, array $attributes): PhongChieu
    {
        $room = PhongChieu::findOrFail($maPhong);
        $room->fill($attributes);
        $room->save();

        return $room->fresh('ghes');
    }

    public function createRoom(array $attributes): PhongChieu
    {
        $room = PhongChieu::create($attributes);
        $letters = 'ABCDEFGHIJ';
        $rows = [];
        for ($r = 0; $r < $room->so_hang; $r++) {
            $rowChar = $letters[$r];
            $loaiGhe = ($r === 2 || $r === 3) ? 'VIP' : ($r === 4 ? 'Sweetbox' : 'Thường');
            for ($c = 1; $c <= $room->so_cot; $c++) {
                $rows[] = [
                    'ma_ghe' => $room->ma_phong.'-'.$rowChar.$c,
                    'ma_phong' => $room->ma_phong,
                    'hang_ghe' => $rowChar,
                    'so_thu_tu' => $c,
                    'loai_ghe' => $loaiGhe,
                    'trang_thai' => 'Hoạt động',
                ];
            }
        }
        Ghe::insert($rows);

        return $room->fresh('ghes');
    }

    public function updateSeat(string $maPhong, string $hang, int $stt, string $loaiGhe, string $trangThai): Ghe
    {
        $seat = Ghe::where('ma_phong', $maPhong)
            ->where('hang_ghe', $hang)
            ->where('so_thu_tu', $stt)
            ->firstOrFail();

        $seat->update([
            'loai_ghe' => $loaiGhe,
            'trang_thai' => $trangThai,
        ]);

        return $seat;
    }

    public function deleteRoom(string $maPhong): bool
    {
        return (bool) PhongChieu::where('ma_phong', $maPhong)->delete();
    }

    /**
     * Thay đổi kích thước lưới ghế của phòng chiếu, bảo toàn ghế đang có nếu không có vé đã bán trên vùng bị cắt.
     *
     * @return array{ok: bool, message: string, room: ?PhongChieu}
     */
    public function resizeRoomGrid(string $maPhong, int $soHang, int $soCot): array
    {
        $soHang = max(4, min(10, $soHang));
        $soCot = max(6, min(16, $soCot));
        $room = PhongChieu::with(['ghes', 'suatChieus'])->findOrFail($maPhong);

        $letters = str_split(substr('ABCDEFGHIJ', 0, $soHang));
        $desiredCodes = [];
        foreach ($letters as $r) {
            for ($c = 1; $c <= $soCot; $c++) {
                $desiredCodes[] = $r.$c;
            }
        }

        $removedSeatIds = $room->ghes
            ->filter(fn (Ghe $g) => ! in_array($g->hang_ghe.$g->so_thu_tu, $desiredCodes, true))
            ->pluck('ma_ghe')
            ->all();

        if (! empty($removedSeatIds)) {
            $soldBlocked = Ve::whereIn('ma_ghe', $removedSeatIds)
                ->whereIn('trang_thai', ['Đã bán', 'Đã sử dụng', 'Đang giữ'])
                ->exists();
            if ($soldBlocked) {
                return [
                    'ok' => false,
                    'message' => 'Không thể thu nhỏ lưới vì có ghế thuộc vùng cắt đang có vé đã bán/giữ chỗ.',
                    'room' => $room,
                ];
            }
        }

        DB::transaction(function () use ($room, $letters, $soHang, $soCot, $removedSeatIds) {
            if (! empty($removedSeatIds)) {
                Ve::whereIn('ma_ghe', $removedSeatIds)->delete();
                Ghe::whereIn('ma_ghe', $removedSeatIds)->delete();
            }

            $existingByCode = $room->ghes->keyBy(fn (Ghe $g) => $g->hang_ghe.$g->so_thu_tu);
            $newSeats = [];
            foreach ($letters as $idx => $rowChar) {
                $defaultType = ($idx === 2 || $idx === 3) ? 'VIP' : ($idx === 4 ? 'Sweetbox' : 'Thường');
                for ($c = 1; $c <= $soCot; $c++) {
                    $code = $rowChar.$c;
                    if (! isset($existingByCode[$code])) {
                        $newSeats[] = Ghe::create([
                            'ma_ghe' => $room->ma_phong.'-'.$code,
                            'ma_phong' => $room->ma_phong,
                            'hang_ghe' => $rowChar,
                            'so_thu_tu' => $c,
                            'loai_ghe' => $defaultType,
                            'trang_thai' => 'Hoạt động',
                        ]);
                    }
                }
            }

            if (! empty($newSeats) && $room->suatChieus->isNotEmpty()) {
                $ticketRows = [];
                foreach ($room->suatChieus as $st) {
                    foreach ($newSeats as $seat) {
                        $code = $seat->hang_ghe.$seat->so_thu_tu;
                        $ticketRows[] = [
                            'ma_ve' => $st->ma_suat.'-'.$code,
                            'ma_suat' => $st->ma_suat,
                            'ma_ghe' => $seat->ma_ghe,
                            'ma_bang_gia' => $st->ma_bang_gia,
                            'ma_don' => null,
                            'ma_nv_soat' => null,
                            'trang_thai' => 'Trống',
                            'gia_ban' => $st->gia_co_ban,
                            'ma_qr' => null,
                        ];
                    }
                }
                foreach (array_chunk($ticketRows, 60) as $chunk) {
                    Ve::insertOrIgnore($chunk);
                }
            }

            $room->update([
                'so_hang' => $soHang,
                'so_cot' => $soCot,
                'so_ghe' => $soHang * $soCot,
            ]);
        });

        $updated = $room->fresh('ghes');

        return [
            'ok' => true,
            'message' => "Đã cập nhật sơ đồ {$updated->ten_phong} thành {$soHang} hàng × {$soCot} cột ({$updated->so_ghe} ghế).",
            'room' => $updated,
        ];
    }
}
