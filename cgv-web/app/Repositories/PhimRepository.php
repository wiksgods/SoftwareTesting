<?php

namespace App\Repositories;

use App\Models\Phim;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tầng truy cập dữ liệu (DAL / DB): Quản lý danh mục phim.
 */
class PhimRepository
{
    public function allOrdered(): Collection
    {
        return Phim::orderBy('ma_phim')->get();
    }

    public function filter(?string $query, ?string $status, ?string $format): Collection
    {
        return Phim::query()
            ->orderBy('ma_phim')
            ->get()
            ->filter(function (Phim $mv) use ($query, $status, $format) {
                if ($status && $status !== 'Tất cả' && $mv->trang_thai !== $status) {
                    return false;
                }
                $okQ = true;
                if ($query) {
                    $needle = mb_strtolower(trim($query));
                    $hay = mb_strtolower($mv->ten_phim.' '.$mv->ma_phim.' '.($mv->dien_vien ?? '').' '.$mv->the_loai);
                    $okQ = str_contains($hay, $needle);
                }
                $okFmt = true;
                if ($format && $format !== 'ALL' && $format !== 'Tất cả định dạng') {
                    $fmts = implode(' ', $mv->dinh_dang_ho_tro ?? []);
                    $okFmt = str_contains($fmts, $format);
                }

                return $okQ && $okFmt;
            })
            ->values();
    }

    public function findOrFail(string $maPhim): Phim
    {
        return Phim::whereRaw('UPPER(ma_phim) = ?', [strtoupper(trim($maPhim))])->firstOrFail();
    }

    public function findOrFirst(string $maPhim): Phim
    {
        return Phim::whereRaw('UPPER(ma_phim) = ?', [strtoupper(trim($maPhim))])->first()
            ?? Phim::orderBy('ma_phim')->firstOrFail();
    }

    public function upsert(array $data): Phim
    {
        return Phim::updateOrCreate(['ma_phim' => $data['ma_phim']], $data);
    }

    public function deleteById(string $maPhim): bool
    {
        return (bool) Phim::where('ma_phim', $maPhim)->delete();
    }
}
