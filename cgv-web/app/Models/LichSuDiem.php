<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lịch sử biến động điểm tích lũy của thẻ hội viên.
 */
class LichSuDiem extends Model
{
    protected $table = 'lich_su_diem';

    protected $fillable = [
        'ma_the',
        'ngay_giao_dich',
        'tieu_de',
        'diem_thay_doi',
        'het_han',
    ];

    public function theHoiVien(): BelongsTo
    {
        return $this->belongsTo(TheHoiVien::class, 'ma_the', 'ma_the');
    }
}
