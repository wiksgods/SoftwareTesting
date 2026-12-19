<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Định lượng nguyên liệu tiêu hao cho từng combo (VH05).
 */
class DinhLuongCombo extends Model
{
    protected $table = 'dinh_luong_combo';

    public $incrementing = false;

    protected $fillable = [
        'ma_combo',
        'ma_nl',
        'so_luong_can',
    ];

    public function combo(): BelongsTo
    {
        return $this->belongsTo(Combo::class, 'ma_combo', 'ma_combo');
    }

    public function nguyenLieu(): BelongsTo
    {
        return $this->belongsTo(NguyenLieu::class, 'ma_nl', 'ma_nl');
    }
}
