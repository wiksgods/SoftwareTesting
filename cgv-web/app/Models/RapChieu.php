<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cụm rạp (chi nhánh) CGV Cinemas.
 */
class RapChieu extends Model
{
    protected $table = 'rap_chieu';

    protected $primaryKey = 'ma_rap';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['ma_rap', 'ten_rap', 'thanh_pho', 'dia_chi', 'so_dien_thoai', 'phu_thu_rap'];

    public function phongChieus(): HasMany
    {
        return $this->hasMany(PhongChieu::class, 'ma_rap', 'ma_rap');
    }

    public function nhanViens(): HasMany
    {
        return $this->hasMany(NhanVien::class, 'ma_rap', 'ma_rap');
    }
}
