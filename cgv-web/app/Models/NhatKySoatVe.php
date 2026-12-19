<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Nhật ký soát vé QR tại cửa phòng chiếu.
 */
class NhatKySoatVe extends Model
{
    protected $table = 'nhat_ky_soat_ve';

    protected $fillable = [
        'ma_ve',
        'phim_va_suat',
        'ghe',
        'gio_soat',
        'ket_qua',
        'cho_phep',
    ];

    protected $casts = [
        'cho_phep' => 'boolean',
    ];
}
