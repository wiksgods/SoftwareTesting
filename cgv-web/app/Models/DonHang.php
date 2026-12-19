<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Đơn đặt vé, mua combo hoặc cả hai (kênh Trực tuyến / Quầy).
 */
class DonHang extends Model
{
    public const STATUS_PENDING = 'Chờ thanh toán';

    public const STATUS_PENDING_GATEWAY = 'Chờ cổng thanh toán';

    public const STATUS_PAID = 'Đã thanh toán';

    public const STATUS_PARTIAL_REFUND = 'Hoàn tiền một phần';

    public const STATUS_REFUNDED = 'Hoàn tiền';

    public const STATUS_NEEDS_REFUND = 'Cần hoàn tiền';

    public const STATUS_EXPIRED = 'Hết hạn';

    public const STATUS_CANCELLED = 'Đã hủy';

    protected $table = 'don_hang';

    protected $primaryKey = 'ma_don';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_don',
        'ma_kh',
        'ma_nv',
        'ma_voucher',
        'kenh_ban',
        'thoi_gian_tao',
        'han_giu_cho',
        'tong_tien_ve',
        'tong_tien_combo',
        'tien_giam_gia',
        'tong_thanh_toan',
        'so_tien_da_hoan',
        'so_tien_can_hoan',
        'phuong_thuc',
        'ma_tra_cuu_cong',
        'trang_thai_cong',
        'ly_do_cong',
        'ma_suat',
        'ma_ve_hien_thi',
        'ma_fb_hien_thi',
        'ghe_tom_tat',
        'ghe_da_hoan',
        'so_ve_da_hoan',
        'hang_ghe_label',
        'combo_tom_tat',
        'so_luong_combo',
        'ten_nguoi_giu',
        'email_nhan_ve',
        'email_gui_trang_thai',
        'email_gui_loi',
        'email_gui_luc',
        'hold_token',
        'nam_sinh_nguoi_giu',
        'gio_checkin_cuoi',
        'yeu_cau_ho_tro',
        'ma_yeu_cau',
        'trang_thai_ho_tro',
        'phan_hoi_ho_tro',
        'ly_do_hoan_tien',
        'thoi_gian_hoan_cuoi',
        'tai_khoan_hoan_bin',
        'tai_khoan_hoan_so',
        'tai_khoan_hoan_ten',
        'thoi_gian_ho_tro',
        'trang_thai',
    ];

    protected $casts = [
        'thoi_gian_tao' => 'datetime',
        'han_giu_cho' => 'datetime',
        'email_gui_luc' => 'datetime',
        'thoi_gian_ho_tro' => 'datetime',
        'thoi_gian_hoan_cuoi' => 'datetime',
    ];

    public function isFullyRefunded(): bool
    {
        return $this->trang_thai === self::STATUS_REFUNDED
            || ($this->trang_thai === self::STATUS_CANCELLED && (int) $this->so_tien_da_hoan > 0);
    }

    public function isPartiallyRefunded(): bool
    {
        return $this->trang_thai === self::STATUS_PARTIAL_REFUND;
    }

    public function needsRefund(): bool
    {
        return $this->trang_thai === self::STATUS_NEEDS_REFUND;
    }

    public function hasActiveTicketsStatus(): bool
    {
        return in_array($this->trang_thai, [self::STATUS_PAID, self::STATUS_PARTIAL_REFUND], true);
    }

    public function khachHang(): BelongsTo
    {
        return $this->belongsTo(KhachHang::class, 'ma_kh', 'ma_kh');
    }

    public function nhanVien(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'ma_nv', 'ma_nv');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'ma_voucher', 'ma_voucher');
    }

    public function suatChieu(): BelongsTo
    {
        return $this->belongsTo(SuatChieu::class, 'ma_suat', 'ma_suat');
    }

    public function ves(): HasMany
    {
        return $this->hasMany(Ve::class, 'ma_don', 'ma_don');
    }

    public function chiTietCombos(): HasMany
    {
        return $this->hasMany(ChiTietCombo::class, 'ma_don', 'ma_don');
    }

    public function giaoDichs(): HasMany
    {
        return $this->hasMany(GiaoDichThanhToan::class, 'ma_don', 'ma_don');
    }

    public function giaoDichChiTiets(): HasMany
    {
        return $this->hasMany(GiaoDich::class, 'ma_don', 'ma_don');
    }
}
