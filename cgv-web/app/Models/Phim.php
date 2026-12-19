<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Phim và phân loại độ tuổi theo Luật Điện ảnh.
 */
class Phim extends Model
{
    protected $table = 'phim';

    protected $primaryKey = 'ma_phim';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_phim',
        'ten_phim',
        'tagline',
        'tom_tat',
        'the_loai',
        'thoi_luong',
        'nhan_do_tuoi',
        'ngon_ngu',
        'ngay_khoi_chieu',
        'dao_dien',
        'dien_vien',
        'dinh_dang_ho_tro',
        'poster',
        'hero',
        'trailer_duration',
        'trailer_url',
        'hero_media_mode',
        'trang_thai',
        'loai_bo_tu_phan_loai',
    ];

    public function hasTrailer(): bool
    {
        return trim((string) $this->trailer_url) !== '';
    }

    protected $casts = [
        'dinh_dang_ho_tro' => 'array',
        'ngay_khoi_chieu' => 'date',
        'loai_bo_tu_phan_loai' => 'boolean',
    ];

    public static function isAutoClassifyEnabled(): bool
    {
        try {
            if (! Schema::hasTable('tham_so')) {
                return false;
            }

            return ThamSo::boolValue('AUTO_CLASSIFY_MOVIES', false);
        } catch (Throwable) {
            return false;
        }
    }

    public function getRawTrangThai(): string
    {
        return (string) ($this->attributes['trang_thai'] ?? 'Đang chiếu');
    }

    public function computeStatusByReleaseDate(): string
    {
        $release = $this->ngay_khoi_chieu;
        if (! $release) {
            return 'Đang chiếu';
        }

        $today = Carbon::today('Asia/Ho_Chi_Minh');

        return $release->copy()->startOfDay()->gt($today) ? 'Sắp chiếu' : 'Đang chiếu';
    }

    public function isExcludedFromAutoClassify(): bool
    {
        return (bool) ($this->loai_bo_tu_phan_loai ?? false)
            || $this->getRawTrangThai() === 'Ngừng chiếu';
    }

    public function getTrangThaiAttribute(?string $value): string
    {
        $raw = (string) ($value ?? 'Đang chiếu');
        if ($raw === 'Ngừng chiếu' || (bool) ($this->attributes['loai_bo_tu_phan_loai'] ?? false)) {
            return $raw;
        }

        if (static::isAutoClassifyEnabled()) {
            return $this->computeStatusByReleaseDate();
        }

        return $raw;
    }

    public function suatChieus(): HasMany
    {
        return $this->hasMany(SuatChieu::class, 'ma_phim', 'ma_phim');
    }
}
