<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dòng chi tiết combo gắn với đơn hàng (lưu đơn giá tại thời điểm bán).
 */
class ChiTietCombo extends Model
{
    protected $table = 'chi_tiet_combo';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'ma_don',
        'ma_combo',
        'so_luong',
        'don_gia',
        'thanh_tien',
    ];

    public function donHang(): BelongsTo
    {
        return $this->belongsTo(DonHang::class, 'ma_don', 'ma_don');
    }

    public function combo(): BelongsTo
    {
        return $this->belongsTo(Combo::class, 'ma_combo', 'ma_combo');
    }
}
