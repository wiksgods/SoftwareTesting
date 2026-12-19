<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Khách hàng có tài khoản trên hệ thống CGV.
 */
class KhachHang extends Model
{
    protected $table = 'khach_hang';

    protected $primaryKey = 'ma_kh';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_kh',
        'ho_ten',
        'so_dien_thoai',
        'email',
        'ngay_sinh',
        'mat_khau_bam',
        'trang_thai',
        'email_verified_at',
        'pending_email',
        'pending_email_requested_at',
        'tai_khoan_hoan_bin',
        'tai_khoan_hoan_so',
        'tai_khoan_hoan_ten',
    ];

    protected $hidden = ['mat_khau_bam'];

    protected $casts = [
        'ngay_sinh' => 'date',
        'email_verified_at' => 'datetime',
        'pending_email_requested_at' => 'datetime',
    ];

    public function theHoiVien(): HasOne
    {
        return $this->hasOne(TheHoiVien::class, 'ma_kh', 'ma_kh');
    }

    public function donHangs(): HasMany
    {
        return $this->hasMany(DonHang::class, 'ma_kh', 'ma_kh');
    }

    public function savedVouchers(): BelongsToMany
    {
        return $this->belongsToMany(Voucher::class, 'khach_hang_voucher', 'ma_kh', 'ma_voucher')
            ->withTimestamps();
    }
}
