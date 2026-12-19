<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phân quyền chi tiết của nhân viên (1-n từ NhanVien).
 */
class PhanQuyen extends Model
{
    protected $table = 'phan_quyen';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['ma_nv', 'ma_quyen'];

    public function nhanVien(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'ma_nv', 'ma_nv');
    }
}
