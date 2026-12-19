<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Giao dịch thanh toán & hoàn tiền theo đơn hàng / vé.
 */
class GiaoDichThanhToan extends Model
{
    protected $table = 'giao_dich_thanh_toan';

    protected $primaryKey = 'ma_giao_dich';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_giao_dich',
        'ma_don',
        'ma_ve',
        'so_ghe',
        'ma_qr_cu',
        'loai_giao_dich',
        'pham_vi_hoan',
        'phuong_thuc',
        'so_tien',
        'thoi_gian',
        'ma_tham_chieu',
        'payos_payout_id',
        'so_tai_khoan_nhan',
        'ma_ngan_hang_nhan',
        'ten_chu_tai_khoan',
        'ly_do',
        'ma_nv_thuc_hien',
        'ma_ql_duyet',
        'trang_thai',
        'phan_hoi_cong',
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
}
