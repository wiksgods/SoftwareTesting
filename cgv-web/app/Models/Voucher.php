<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Voucher ưu đãi giảm giá.
 */
class Voucher extends Model
{
    public const TIER_ALL = 'ALL';

    public const TIER_U22 = 'U22';

    public const TIER_GOLD = 'GOLD';

    public const TIER_VIP = 'VIP';

    protected $table = 'voucher';

    protected $primaryKey = 'ma_voucher';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'ma_voucher',
        'tieu_de',
        'badge',
        'hang_yeu_cau',
        'hien_thi_giam',
        'loai_giam',
        'gia_tri_giam',
        'don_toi_thieu',
        'han_su_dung',
        'so_luot_con_lai',
        'quy_tac',
        'trang_thai',
        'da_luu',
    ];

    protected $casts = [
        'han_su_dung' => 'date',
        'quy_tac' => 'array',
        'da_luu' => 'boolean',
    ];

    public function isExpired(): bool
    {
        if ($this->trang_thai === 'Hết hạn') {
            return true;
        }

        if (! $this->han_su_dung) {
            return false;
        }

        $todayVnYmd = now('Asia/Ho_Chi_Minh')->format('Y-m-d');
        $expiryVnYmd = $this->han_su_dung->copy()->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d');

        return $expiryVnYmd < $todayVnYmd;
    }

    public static function normalizeMemberTier(?string $tier): string
    {
        $upper = strtoupper(trim((string) $tier));

        return match (true) {
            str_contains($upper, 'VIP') => self::TIER_VIP,
            str_contains($upper, 'GOLD') => self::TIER_GOLD,
            str_contains($upper, 'U22') => self::TIER_U22,
            default => 'MEMBER',
        };
    }

    public function requiredTierCode(): string
    {
        $raw = strtoupper(trim((string) ($this->hang_yeu_cau ?? '')));
        if (in_array($raw, [self::TIER_ALL, self::TIER_U22, self::TIER_GOLD, self::TIER_VIP], true)) {
            return $raw;
        }

        $badgeUpper = strtoupper((string) ($this->badge ?? '').' '.$this->ma_voucher);
        if (str_contains($badgeUpper, 'VIP')) {
            return self::TIER_VIP;
        }
        if (str_contains($badgeUpper, 'GOLD')) {
            return self::TIER_GOLD;
        }
        if (str_contains($badgeUpper, 'U22')) {
            return self::TIER_U22;
        }

        return self::TIER_ALL;
    }

    public function requiredTierLabel(): string
    {
        return match ($this->requiredTierCode()) {
            self::TIER_VIP => 'Chỉ dành riêng VIP',
            self::TIER_GOLD => 'Từ Gold Member / VIP',
            self::TIER_U22 => 'Hội viên U22',
            default => 'Mọi thành viên',
        };
    }

    /**
     * Kiểm tra tài khoản khách hàng có đủ hạng thẻ để lưu hoặc sử dụng voucher không.
     *
     * @return array{ok: bool, message: ?string}
     */
    public function checkEligibility(?KhachHang $customer): array
    {
        $required = $this->requiredTierCode();
        if ($required === self::TIER_ALL) {
            return ['ok' => true, 'message' => null];
        }

        if (! $customer) {
            $needText = match ($required) {
                self::TIER_VIP => 'chỉ dành riêng cho tài khoản VIP',
                self::TIER_GOLD => 'chỉ dành cho tài khoản Gold Member / VIP',
                self::TIER_U22 => 'chỉ dành cho tài khoản U22',
                default => 'yêu cầu đăng nhập hội viên hợp lệ',
            };

            return [
                'ok' => false,
                'message' => "Mã {$this->ma_voucher} {$needText}. Vui lòng đăng nhập hoặc tra cứu hội viên đủ hạng.",
            ];
        }

        $rawTier = $customer->theHoiVien?->hang_the ?? 'Member';
        $memberTier = self::normalizeMemberTier($rawTier);

        if ($required === self::TIER_VIP && $memberTier !== self::TIER_VIP) {
            return [
                'ok' => false,
                'message' => "Mã {$this->ma_voucher} chỉ dành riêng cho tài khoản VIP (tài khoản của bạn hiện là hạng {$rawTier}).",
            ];
        }

        if ($required === self::TIER_GOLD && ! in_array($memberTier, [self::TIER_GOLD, self::TIER_VIP], true)) {
            return [
                'ok' => false,
                'message' => "Mã {$this->ma_voucher} chỉ áp dụng cho tài khoản Gold Member / VIP (tài khoản của bạn hiện là hạng {$rawTier}).",
            ];
        }

        if ($required === self::TIER_U22 && $memberTier !== self::TIER_U22) {
            return [
                'ok' => false,
                'message' => "Mã {$this->ma_voucher} chỉ dành cho hội viên hạng U22 (tài khoản của bạn hiện là hạng {$rawTier}).",
            ];
        }

        return ['ok' => true, 'message' => null];
    }
}
