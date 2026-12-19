<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Suất chiếu phim tại phòng chiếu cụ thể.
 */
class SuatChieu extends Model
{
    protected $table = 'suat_chieu';

    protected $primaryKey = 'ma_suat';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_suat',
        'ma_phim',
        'ma_phong',
        'ma_bang_gia',
        'ngay_chieu',
        'bat_dau',
        'ket_thuc',
        'dinh_dang_chieu',
        'gia_co_ban',
        'trang_thai',
    ];

    protected $casts = [
        'ngay_chieu' => 'date',
        'bat_dau' => 'datetime',
        'ket_thuc' => 'datetime',
    ];

    public function phim(): BelongsTo
    {
        return $this->belongsTo(Phim::class, 'ma_phim', 'ma_phim');
    }

    public function phongChieu(): BelongsTo
    {
        return $this->belongsTo(PhongChieu::class, 'ma_phong', 'ma_phong');
    }

    public function ves(): HasMany
    {
        return $this->hasMany(Ve::class, 'ma_suat', 'ma_suat');
    }

    public function isPast(): bool
    {
        return $this->bat_dau->lessThanOrEqualTo(Carbon::now('Asia/Ho_Chi_Minh'));
    }

    public function isClosed(): bool
    {
        return $this->trang_thai !== 'Mở bán';
    }

    public function availableSeatsCount(): int
    {
        if (array_key_exists('available_seats', $this->attributes)) {
            return (int) $this->attributes['available_seats'];
        }

        return $this->ves()->where('trang_thai', 'Trống')->count();
    }

    public function isSoldOut(): bool
    {
        return $this->availableSeatsCount() <= 0;
    }

    public function isBookable(): bool
    {
        return ! $this->isPast() && ! $this->isClosed() && ! $this->isSoldOut();
    }

    public function bookingBlockReason(): ?string
    {
        if ($this->isPast()) {
            return "Suất chiếu {$this->bat_dau->format('H:i d/m/Y')} đã qua giờ chiếu và ngừng nhận đặt vé.";
        }
        if ($this->isClosed()) {
            return "Suất chiếu {$this->ma_suat} hiện đã ngừng mở bán.";
        }
        if ($this->isSoldOut()) {
            return "Suất chiếu {$this->ma_suat} đã hết ghế trống.";
        }

        return null;
    }

    /**
     * Nhãn định dạng chuẩn hóa để nhóm theo 2D / 3D / IMAX / 4DX (RP02).
     */
    public function baseFormatLabel(): string
    {
        $fmt = strtoupper((string) $this->dinh_dang_chieu);
        if (str_contains($fmt, 'IMAX')) {
            return 'IMAX';
        }
        if (str_contains($fmt, '4DX')) {
            return '4DX';
        }
        if (str_contains($fmt, '3D')) {
            return '3D';
        }

        return '2D';
    }

    /**
     * Trích xuất thông tin Phụ đề / Lồng tiếng nếu có từ suất chiếu hoặc ngôn ngữ phim (RP02).
     */
    public function audioLabel(): ?string
    {
        $fmt = mb_strtolower((string) $this->dinh_dang_chieu);
        $hasSub = str_contains($fmt, 'phụ đề');
        $hasDub = str_contains($fmt, 'lồng tiếng');

        if (! $hasSub && ! $hasDub) {
            $lang = mb_strtolower((string) ($this->phim?->ngon_ngu ?? ''));
            $hasSub = str_contains($lang, 'phụ đề');
            $hasDub = str_contains($lang, 'lồng tiếng');
        }

        if ($hasDub && $hasSub) {
            return 'Lồng tiếng / Phụ đề';
        }
        if ($hasDub) {
            return 'Lồng tiếng';
        }
        if ($hasSub) {
            return 'Phụ đề';
        }

        return null;
    }
}
