<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Quy tắc bảng giá vé theo loại ghế, định dạng, loại ngày và khung giờ.
 */
class BangGia extends Model
{
    protected $table = 'bang_gia';

    protected $primaryKey = 'ma_bang_gia';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_bang_gia',
        'loai_ghe',
        'dinh_dang',
        'loai_ngay',
        'khung_gio',
        'gia_co_ban',
        'hieu_luc_tu',
        'hieu_luc_den',
        'trang_thai',
    ];

    protected $casts = [
        'hieu_luc_tu' => 'date',
        'hieu_luc_den' => 'date',
    ];
}
