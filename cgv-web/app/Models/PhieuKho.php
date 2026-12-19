<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phiếu nhập / xuất kho nguyên liệu F&B trong ca (VH05).
 */
class PhieuKho extends Model
{
    protected $table = 'phieu_kho';

    protected $fillable = [
        'ma_nl',
        'ma_don',
        'ma_nv',
        'loai_phieu',
        'so_luong',
        'ghi_chu',
        'thoi_gian',
    ];

    protected $casts = [
        'thoi_gian' => 'datetime',
    ];

    public function nguyenLieu(): BelongsTo
    {
        return $this->belongsTo(NguyenLieu::class, 'ma_nl', 'ma_nl');
    }
}
