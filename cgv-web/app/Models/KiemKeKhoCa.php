<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Biên bản kiểm kê tồn kho nguyên liệu cuối ca (VH05).
 */
class KiemKeKhoCa extends Model
{
    protected $table = 'kiem_ke_kho_ca';

    protected $primaryKey = 'ma_kiem_ke';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_kiem_ke',
        'ma_nl',
        'ma_nv',
        'ca_lam_viec',
        'ngay_kiem_ke',
        'ton_dau',
        'tong_nhap',
        'tong_xuat',
        'ton_so_cuoi_ca',
        'ton_thuc_te',
        'chenh_lech',
        'ghi_chu',
        'trang_thai',
    ];

    protected $casts = [
        'ngay_kiem_ke' => 'date',
    ];

    public function nguyenLieu(): BelongsTo
    {
        return $this->belongsTo(NguyenLieu::class, 'ma_nl', 'ma_nl');
    }
}
