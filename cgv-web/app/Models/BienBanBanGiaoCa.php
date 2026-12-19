<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Biên bản bàn giao ca và đối soát doanh thu.
 */
class BienBanBanGiaoCa extends Model
{
    protected $table = 'bien_ban_ban_giao_ca';

    protected $primaryKey = 'ma_bb';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_bb',
        'ma_nv',
        'ma_nv_duyet',
        'ngay_doi_soat',
        'ca_lam_viec',
        'doanh_thu_he_thong',
        'tien_mat_thuc_te',
        'chenh_lech',
        'ghi_chu',
        'trang_thai',
    ];

    protected $casts = [
        'ngay_doi_soat' => 'date',
    ];

    public function nhanVienLap(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'ma_nv', 'ma_nv');
    }

    public function quanLyDuyet(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'ma_nv_duyet', 'ma_nv');
    }
}
