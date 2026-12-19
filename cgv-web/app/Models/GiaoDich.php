<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sổ cái giao dịch chi tiết theo từng vé hoặc toàn bộ đơn hàng (thanh toán, thanh toán trễ, hoàn từng vé, hoàn toàn đơn).
 */
class GiaoDich extends Model
{
    public const SCOPE_ORDER = 'don_hang';

    public const SCOPE_TICKET = 'tung_ve';

    public const SCOPE_LATE_PAYMENT = 'qua_han_giu_cho';

    public const SCOPE_COMBO = 'combo';

    public const TYPE_PAYMENT = 'Thanh toán';

    public const TYPE_LATE_PAYMENT = 'Thanh toán trễ';

    public const TYPE_REFUND = 'Hoàn tiền';

    public const TYPE_PARTIAL_REFUND = 'Hoàn tiền một phần';

    protected $table = 'giaodich';

    protected $primaryKey = 'ma_giao_dich';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_giao_dich',
        'ma_don',
        'ma_ve',
        'ma_ghe',
        'so_ghe',
        'ma_qr_ve',
        'pham_vi',
        'loai_giao_dich',
        'phuong_thuc',
        'so_tien',
        'gia_ve_goc',
        'ma_tham_chieu',
        'ma_giao_dich_goc',
        'payos_order_code',
        'payos_payout_id',
        'so_tai_khoan_nhan',
        'ma_ngan_hang_nhan',
        'ten_ngan_hang_nhan',
        'ten_chu_tai_khoan',
        'ma_nv_thuc_hien',
        'ma_ql_duyet',
        'ly_do',
        'phan_hoi_cong',
        'trang_thai',
        'thoi_gian',
    ];

    protected $casts = [
        'thoi_gian' => 'datetime',
    ];

    public function donHang(): BelongsTo
    {
        return $this->belongsTo(DonHang::class, 'ma_don', 'ma_don');
    }

    public function ve(): BelongsTo
    {
        return $this->belongsTo(Ve::class, 'ma_ve', 'ma_ve');
    }

    public function nhanVien(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'ma_nv_thuc_hien', 'ma_nv');
    }

    public function quanLyDuyet(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'ma_ql_duyet', 'ma_nv');
    }
}
