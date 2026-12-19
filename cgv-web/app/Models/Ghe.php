<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vị trí ghế trong phòng chiếu.
 */
class Ghe extends Model
{
    protected $table = 'ghe';

    protected $primaryKey = 'ma_ghe';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'ma_ghe',
        'ma_phong',
        'hang_ghe',
        'so_thu_tu',
        'loai_ghe',
        'trang_thai',
    ];

    public function phongChieu(): BelongsTo
    {
        return $this->belongsTo(PhongChieu::class, 'ma_phong', 'ma_phong');
    }

    public function getCodeAttribute(): string
    {
        return $this->hang_ghe . $this->so_thu_tu;
    }
}
