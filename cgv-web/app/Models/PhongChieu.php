<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Phòng chiếu thuộc cụm rạp.
 */
class PhongChieu extends Model
{
    protected $table = 'phong_chieu';

    protected $primaryKey = 'ma_phong';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_phong',
        'ma_rap',
        'ten_phong',
        'dinh_dang_phong',
        'so_hang',
        'so_cot',
        'so_ghe',
        'trang_thai',
    ];

    public function rapChieu(): BelongsTo
    {
        return $this->belongsTo(RapChieu::class, 'ma_rap', 'ma_rap');
    }

    public function ghes(): HasMany
    {
        return $this->hasMany(Ghe::class, 'ma_phong', 'ma_phong');
    }

    public function suatChieus(): HasMany
    {
        return $this->hasMany(SuatChieu::class, 'ma_phong', 'ma_phong');
    }
}
