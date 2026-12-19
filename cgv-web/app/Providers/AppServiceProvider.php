<?php

namespace App\Providers;

use App\Models\KhachHang;
use App\Models\RapChieu;
use App\Models\ThamSo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        View::composer('*', function ($view) {
            if (! Schema::hasTable('khach_hang')) {
                return;
            }

            $currentMember = null;
            if (session('auth_type') === 'customer' && session('auth_customer_id')) {
                $currentMember = KhachHang::with('theHoiVien')->find(session('auth_customer_id'));
            }

            $settings = Schema::hasTable('tham_so') ? ThamSo::allAsMap() : [];
            $cinemasList = RapChieu::orderBy('ma_rap')->get();
            $defaultCinemaId = $settings['ACTIVE_CINEMA_ID'] ?? 'RAP01';
            $activeCinema = $cinemasList->firstWhere('ma_rap', $defaultCinemaId) ?? $cinemasList->first();
            $citiesList = $cinemasList->pluck('thanh_pho')
                ->filter()
                ->merge(['TP. Hồ Chí Minh', 'Hà Nội', 'Đà Nẵng', 'Cần Thơ'])
                ->unique()
                ->values();

            $siteSettings = [
                'brandSubtitle' => $settings['BRAND_SUBTITLE'] ?? 'CINEMAS',
                'activeCinemaId' => $defaultCinemaId,
                'heroPinnedMovie' => $settings['HERO_PINNED_MOVIE'] ?? 'AUTO',
                'heroMaxSlides' => max(1, (int) ($settings['HERO_MAX_SLIDES'] ?? 3)),
                'exploreHeadline' => $settings['EXPLORE_HEADLINE'] ?? 'Tối nay, xem gì?',
                'exploreSubtitle' => $settings['EXPLORE_SUBTITLE'] ?? 'Chọn phim. Chọn ghế. Tận hưởng.',
                'footerTagline' => $settings['FOOTER_TAGLINE'] ?? 'Điện ảnh kết nối mọi cảm xúc.',
                'hotline' => $settings['HOTLINE'] ?? '1900 6017',
                'supportHours' => $settings['SUPPORT_HOURS'] ?? '08:00 – 22:00',
                'promoEyebrow' => $settings['PROMO_BANNER_EYEBROW'] ?? 'THÊM ƯU ĐÃI. THÊM TRẢI NGHIỆM.',
                'promoTitle' => $settings['PROMO_BANNER_TITLE'] ?? 'Một tấm vé. Nhiều đặc quyền.',
                'promoStat' => $settings['PROMO_BANNER_STAT'] ?? '50K',
                'promoSubtitle' => $settings['PROMO_BANNER_SUBTITLE'] ?? 'DÀNH CHO HỘI VIÊN GOLD',
                'holdMinutes' => max(1, (int) ($settings['THOI_GIAN_GIU_GHE'] ?? 10)),
                'maxSeats' => max(1, (int) ($settings['SO_GHE_TOI_DA'] ?? 8)),
                'cleanupMinutes' => max(0, (int) ($settings['KHOANG_DON_PHONG'] ?? 15)),
                'adMinutes' => max(0, (int) ($settings['SO_PHUT_QUANG_CAO'] ?? 10)),
                'goldThreshold' => max(100000, (int) ($settings['NGUONG_GOLD'] ?? 4000000)),
                'vipThreshold' => max(100000, (int) ($settings['NGUONG_VIP'] ?? 10000000)),
                'refundMinHours' => max(0, (int) ($settings['GIO_HOAN_TOI_THIEU'] ?? 2)),
                'refundApproveThreshold' => max(0, (int) ($settings['NGUONG_DUYET_HOAN'] ?? 500000)),
                'vndPerPoint' => max(1000, (int) ($settings['LOYALTY_VND_PER_POINT'] ?? 10000)),
                'redeemPointsCost' => max(50, (int) ($settings['REDEEM_POINTS_COST'] ?? 500)),
                'redeemDiscountAmount' => max(5000, (int) ($settings['REDEEM_DISCOUNT_AMOUNT'] ?? 50000)),
                'onlineBookingEnabled' => in_array(strtolower($settings['ONLINE_BOOKING_ENABLED'] ?? '1'), ['1', 'true', 'yes', 'on'], true),
                'payPayosEnabled' => in_array(strtolower($settings['PAY_PAYOS_ENABLED'] ?? '1'), ['1', 'true', 'yes', 'on'], true),
                'payWalletEnabled' => in_array(strtolower($settings['PAY_WALLET_ENABLED'] ?? '1'), ['1', 'true', 'yes', 'on'], true),
                'payCardEnabled' => in_array(strtolower($settings['PAY_CARD_ENABLED'] ?? '1'), ['1', 'true', 'yes', 'on'], true),
                'autoClassifyMovies' => in_array(strtolower($settings['AUTO_CLASSIFY_MOVIES'] ?? '0'), ['1', 'true', 'yes', 'on'], true),
            ];

            $perms = session('auth_permissions', []);
            $view->with([
                'currentMember' => $currentMember,
                'authType' => session('auth_type'),
                'staffName' => session('auth_staff_name'),
                'staffSub' => session('auth_staff_sub'),
                'selectedCinema' => session('selected_cinema', $activeCinema?->ten_rap ?? 'CGV Hùng Vương Plaza'),
                'selectedCity' => session('selected_city', $activeCinema?->thanh_pho ?? 'TP. Hồ Chí Minh'),
                'portalRole' => session('auth_role'),
                'authPermissions' => is_array($perms) ? $perms : [],
                'cinemasList' => $cinemasList,
                'activeCinema' => $activeCinema,
                'citiesList' => $citiesList,
                'siteSettings' => $siteSettings,
            ]);
        });
    }
}
