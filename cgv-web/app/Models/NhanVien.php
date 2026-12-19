<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Nhân viên cụm rạp (bán vé, soát vé, quản lý, kế toán).
 */
class NhanVien extends Model
{
    protected $table = 'nhan_vien';

    protected $primaryKey = 'ma_nv';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_nv',
        'ma_rap',
        'ho_ten',
        'chuc_vu',
        'ca_lam_viec',
        'ten_dang_nhap',
        'email',
        'mat_khau_bam',
        'trang_thai',
    ];

    protected $hidden = ['mat_khau_bam'];

    public function rapChieu(): BelongsTo
    {
        return $this->belongsTo(RapChieu::class, 'ma_rap', 'ma_rap');
    }

    public function quyens(): HasMany
    {
        return $this->hasMany(PhanQuyen::class, 'ma_nv', 'ma_nv');
    }

    public function hasPermission(string $permission): bool
    {
        return $this->quyens->contains('ma_quyen', $permission);
    }
}
