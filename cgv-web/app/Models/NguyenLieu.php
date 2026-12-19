<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Nguyên liệu kho quầy F&B dùng cho định lượng combo và kiểm kê cuối ca (VH05).
 */
class NguyenLieu extends Model
{
    protected $table = 'nguyen_lieu';

    protected $primaryKey = 'ma_nl';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_nl',
        'ten_nl',
        'don_vi',
        'ton_dau_ca',
        'nhap_trong_ca',
        'xuat_trong_ca',
    ];

    public function tonSoCuoiCa(): int
    {
        return (int) $this->ton_dau_ca + (int) $this->nhap_trong_ca - (int) $this->xuat_trong_ca;
    }

    public function dinhLuongs(): HasMany
    {
        return $this->hasMany(DinhLuongCombo::class, 'ma_nl', 'ma_nl');
    }

    public function phieuKhos(): HasMany
    {
        return $this->hasMany(PhieuKho::class, 'ma_nl', 'ma_nl');
    }
}
