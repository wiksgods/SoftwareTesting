<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Danh mục combo bắp nước F&B.
 */
class Combo extends Model
{
    protected $table = 'combo';

    protected $primaryKey = 'ma_combo';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_combo',
        'ten_combo',
        'mo_ta',
        'don_gia',
        'hinh_anh',
        'trang_thai',
    ];
}
