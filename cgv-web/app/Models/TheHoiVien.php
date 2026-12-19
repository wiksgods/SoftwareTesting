<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Thẻ hội viên, điểm tích lũy và hạng thẻ (U22/Member/VIP/VVIP).
 */
class TheHoiVien extends Model
{
    protected $table = 'the_hoi_vien';

    protected $primaryKey = 'ma_the';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_the',
        'ma_kh',
        'hang_the',
        'diem_tich_luy',
        'tong_chi_tieu_nam',
        'nguong_vip',
        'trang_thai',
    ];

    public function khachHang(): BelongsTo
    {
        return $this->belongsTo(KhachHang::class, 'ma_kh', 'ma_kh');
    }

    public function lichSuDiems(): HasMany
    {
        return $this->hasMany(LichSuDiem::class, 'ma_the', 'ma_the')->latest('id');
    }
}
