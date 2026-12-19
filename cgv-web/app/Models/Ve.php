<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Vé cho từng cặp (Suất chiếu, Ghế).
 */
class Ve extends Model
{
    protected $table = 've';

    protected $primaryKey = 'ma_ve';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'ma_ve',
        'ma_suat',
        'ma_ghe',
        'ma_bang_gia',
        'ma_don',
        'ma_nv_soat',
        'trang_thai',
        'gia_ban',
        'ma_qr',
        'thoi_gian_giu_cho',
        'thoi_gian_checkin',
    ];

    protected $casts = [
        'thoi_gian_giu_cho' => 'datetime',
        'thoi_gian_checkin' => 'datetime',
    ];

    public function suatChieu(): BelongsTo
    {
        return $this->belongsTo(SuatChieu::class, 'ma_suat', 'ma_suat');
    }

    public function ghe(): BelongsTo
    {
        return $this->belongsTo(Ghe::class, 'ma_ghe', 'ma_ghe');
    }

    public function donHang(): BelongsTo
    {
        return $this->belongsTo(DonHang::class, 'ma_don', 'ma_don');
    }

    public function giaoDichChiTiets(): HasMany
    {
        return $this->hasMany(GiaoDich::class, 'ma_ve', 'ma_ve');
    }
}
