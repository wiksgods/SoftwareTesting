<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tham số cấu hình hệ thống (theo chuẩn thiết kế CSDL CNPM).
 */
class ThamSo extends Model
{
    protected $table = 'tham_so';

    protected $primaryKey = 'ma_tham_so';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['ma_tham_so', 'ten_tham_so', 'gia_tri', 'mo_ta'];

    public static function intValue(string $key, int $default): int
    {
        $row = static::find($key);

        return $row ? (int) $row->gia_tri : $default;
    }

    public static function strValue(string $key, string $default = ''): string
    {
        $row = static::find($key);
        $val = $row ? trim((string) $row->gia_tri) : '';

        return $val !== '' ? $val : $default;
    }

    public static function boolValue(string $key, bool $default = true): bool
    {
        $row = static::find($key);
        if (! $row) {
            return $default;
        }

        return in_array(strtolower(trim((string) $row->gia_tri)), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * @return array<string, string>
     */
    public static function allAsMap(): array
    {
        return static::query()->pluck('gia_tri', 'ma_tham_so')->all();
    }

    public static function setValue(string $key, string $value, ?string $label = null, ?string $description = null): self
    {
        $existing = static::find($key);

        return static::updateOrCreate(
            ['ma_tham_so' => $key],
            [
                'ten_tham_so' => $label ?? $existing?->ten_tham_so ?? $key,
                'gia_tri' => $value,
                'mo_ta' => $description ?? $existing?->mo_ta,
            ]
        );
    }
}
