@extends('layouts.workspace', ['mode' => 'admin'])

@section('title', 'Cấu hình web & hệ thống — CGV Management')

@section('content')
@php
    $p = fn (string $k, string $default = '') => $params[$k] ?? $default;
    $isOn = fn (string $k, bool $default = true) => isset($params[$k])
        ? in_array(strtolower(trim((string) $params[$k])), ['1', 'true', 'yes', 'on'], true)
        : $default;
@endphp
<div class="space-y-5">
    <form method="POST" action="{{ route('admin.settings.post') }}" class="space-y-5">
        @csrf
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-[#141620]">Mọi tính năng. Một bảng điều khiển.</h1>
                <p class="text-xs text-slate-500 mt-0.5">Điều chỉnh giao diện trang chủ, trang ưu đãi, cổng thanh toán và toàn bộ tham số vận hành.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <button type="submit" name="action" value="reset_settings" class="h-10 px-4 rounded-xl bg-white hover:bg-slate-50 shadow-xs text-[#141620] font-semibold text-xs cursor-pointer">
                    Khôi phục mặc định
                </button>
                <button type="submit" name="action" value="save_settings" class="h-10 px-5 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs cursor-pointer">
                    Lưu toàn bộ cấu hình
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
            {{-- Card 1: Trang chủ, Thương hiệu & Liên hệ --}}
            <div class="rounded-2xl bg-white p-5 space-y-3.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <h2 class="text-base font-bold text-[#141620]">Trang chủ &amp; Thương hiệu</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Nhãn phụ logo</label>
                        <input name="settings[BRAND_SUBTITLE]" value="{{ $p('BRAND_SUBTITLE', 'CINEMAS') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Số slide Hero tối đa</label>
                        <input name="settings[HERO_MAX_SLIDES]" value="{{ $p('HERO_MAX_SLIDES', '3') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Phim ghim đứng đầu Hero (Slide 01)</label>
                        <select name="settings[HERO_PINNED_MOVIE]" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                            <option value="AUTO" {{ strtoupper($p('HERO_PINNED_MOVIE', 'AUTO')) === 'AUTO' ? 'selected' : '' }}>Tự động theo mã phim (AUTO)</option>
                            @foreach ($movies as $mv)
                                <option value="{{ $mv->ma_phim }}" {{ strtoupper($p('HERO_PINNED_MOVIE', 'AUTO')) === strtoupper($mv->ma_phim) ? 'selected' : '' }}>
                                    {{ $mv->ma_phim }} — {{ $mv->ten_phim }} ({{ $mv->hero_media_mode === 'video' ? 'Video' : 'Ảnh' }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Cụm rạp mặc định đang vận hành</label>
                        <select name="settings[ACTIVE_CINEMA_ID]" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                            @foreach ($cinemas as $cn)
                                <option value="{{ $cn->ma_rap }}" {{ $p('ACTIVE_CINEMA_ID', 'RAP01') === $cn->ma_rap ? 'selected' : '' }}>{{ $cn->ten_rap }} ({{ $cn->thanh_pho }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Tiêu đề mục khám phá</label>
                        <input name="settings[EXPLORE_HEADLINE]" value="{{ $p('EXPLORE_HEADLINE', 'Tối nay, xem gì?') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Mô tả phụ mục khám phá</label>
                        <input name="settings[EXPLORE_SUBTITLE]" value="{{ $p('EXPLORE_SUBTITLE', 'Chọn phim. Chọn ghế. Tận hưởng.') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                </div>

                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Khẩu hiệu chân trang (Footer)</label>
                    <input name="settings[FOOTER_TAGLINE]" value="{{ $p('FOOTER_TAGLINE', 'Điện ảnh kết nối mọi cảm xúc.') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Tổng đài Hotline</label>
                        <input name="settings[HOTLINE]" value="{{ $p('HOTLINE', '1900 6017') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Giờ hỗ trợ khách hàng</label>
                        <input name="settings[SUPPORT_HOURS]" value="{{ $p('SUPPORT_HOURS', '08:00 – 22:00') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                </div>
            </div>

            {{-- Card 2: Trang Ưu đãi & Chính sách Hội viên --}}
            <div class="rounded-2xl bg-white p-5 space-y-3.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <h2 class="text-base font-bold text-[#141620]">Trang Ưu đãi &amp; Tích điểm</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Dòng dẫn banner (/promotions)</label>
                        <input name="settings[PROMO_BANNER_EYEBROW]" value="{{ $p('PROMO_BANNER_EYEBROW', 'THÊM ƯU ĐÃI. THÊM TRẢI NGHIỆM.') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Số nổi bật banner</label>
                        <input name="settings[PROMO_BANNER_STAT]" value="{{ $p('PROMO_BANNER_STAT', '50K') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Tiêu đề banner Ưu đãi</label>
                        <input name="settings[PROMO_BANNER_TITLE]" value="{{ $p('PROMO_BANNER_TITLE', 'Một tấm vé. Nhiều đặc quyền.') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Nhãn phụ số nổi bật</label>
                        <input name="settings[PROMO_BANNER_SUBTITLE]" value="{{ $p('PROMO_BANNER_SUBTITLE', 'DÀNH CHO HỘI VIÊN GOLD') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">VNĐ = 1 điểm</label>
                        <input name="settings[LOYALTY_VND_PER_POINT]" value="{{ $p('LOYALTY_VND_PER_POINT', '10000') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Điểm đổi chuẩn</label>
                        <input name="settings[REDEEM_POINTS_COST]" value="{{ $p('REDEEM_POINTS_COST', '500') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Giảm tương ứng</label>
                        <input name="settings[REDEEM_DISCOUNT_AMOUNT]" value="{{ $p('REDEEM_DISCOUNT_AMOUNT', '50000') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Ngưỡng chi tiêu Gold (VNĐ)</label>
                        <input name="settings[NGUONG_GOLD]" value="{{ $p('NGUONG_GOLD', '4000000') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Ngưỡng chi tiêu VIP (VNĐ)</label>
                        <input name="settings[NGUONG_VIP]" value="{{ $p('NGUONG_VIP', '10000000') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                </div>
            </div>

            {{-- Card 3: Quy định nghiệp vụ Đặt vé & Vận hành --}}
            <div class="rounded-2xl bg-white p-5 space-y-3.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <h2 class="text-base font-bold text-[#141620]">Quy định đặt vé, lịch chiếu &amp; hoàn vé</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Thời gian giữ ghế (phút)</label>
                        <input name="settings[THOI_GIAN_GIU_GHE]" value="{{ $p('THOI_GIAN_GIU_GHE', '10') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Số ghế tối đa / đơn (RB5)</label>
                        <input name="settings[SO_GHE_TOI_DA]" value="{{ $p('SO_GHE_TOI_DA', '8') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Khoảng dọn phòng RB1 (phút)</label>
                        <input name="settings[KHOANG_DON_PHONG]" value="{{ $p('KHOANG_DON_PHONG', '15') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Quảng cáo đầu giờ (phút)</label>
                        <input name="settings[SO_PHUT_QUANG_CAO]" value="{{ $p('SO_PHUT_QUANG_CAO', '10') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Hoàn vé tối thiểu trước (giờ)</label>
                        <input name="settings[GIO_HOAN_TOI_THIEU]" value="{{ $p('GIO_HOAN_TOI_THIEU', '2') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Ngưỡng duyệt hoàn (VNĐ)</label>
                        <input name="settings[NGUONG_DUYET_HOAN]" value="{{ $p('NGUONG_DUYET_HOAN', '500000') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                </div>
            </div>

            {{-- Card 4: Kênh bán & Cổng thanh toán --}}
            <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-bold text-[#141620]">Cổng thanh toán &amp; Kênh bán vé</h2>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ !empty($payosStatus['configured']) ? 'bg-[#EAF5EE] text-[#1F7A47]' : 'bg-[#FFF4E4] text-[#A86512]' }}">
                            {{ !empty($payosStatus['configured']) ? 'payOS Thu: Đã kết nối' : 'payOS Demo' }}
                        </span>
                        <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ !empty($payoutStatus['configured']) ? 'bg-[#EAF5EE] text-[#1F7A47]' : 'bg-slate-100 text-slate-600' }}">
                            {{ !empty($payoutStatus['configured']) ? 'payOS Kênh chi (Hoàn tiền): Sẵn sàng' : 'payOS Kênh chi: Thủ công' }}
                        </span>
                    </div>
                </div>

                <div class="space-y-3 text-xs text-slate-700">
                    <label class="flex items-center justify-between rounded-xl bg-[#F8F9FC] px-3.5 py-2.5 cursor-pointer">
                        <span>Cho phép đặt vé trực tuyến trên Website</span>
                        <input type="checkbox" name="settings[ONLINE_BOOKING_ENABLED]" value="1" {{ $isOn('ONLINE_BOOKING_ENABLED', true) ? 'checked' : '' }} class="size-4 rounded accent-[#D92D43] cursor-pointer" />
                    </label>
                    <label class="flex items-center justify-between rounded-xl bg-[#F8F9FC] px-3.5 py-2.5 cursor-pointer">
                        <span>VietQR / Ngân hàng (payOS)</span>
                        <input type="checkbox" name="settings[PAY_PAYOS_ENABLED]" value="1" {{ $isOn('PAY_PAYOS_ENABLED', true) ? 'checked' : '' }} class="size-4 rounded accent-[#D92D43] cursor-pointer" />
                    </label>
                    <label class="flex items-center justify-between rounded-xl bg-[#F8F9FC] px-3.5 py-2.5 cursor-pointer">
                        <span>Ví điện tử MoMo / ZaloPay</span>
                        <input type="checkbox" name="settings[PAY_WALLET_ENABLED]" value="1" {{ $isOn('PAY_WALLET_ENABLED', true) ? 'checked' : '' }} class="size-4 rounded accent-[#D92D43] cursor-pointer" />
                    </label>
                    <label class="flex items-center justify-between rounded-xl bg-[#F8F9FC] px-3.5 py-2.5 cursor-pointer">
                        <span>Thẻ ATM / Visa / Mastercard</span>
                        <input type="checkbox" name="settings[PAY_CARD_ENABLED]" value="1" {{ $isOn('PAY_CARD_ENABLED', true) ? 'checked' : '' }} class="size-4 rounded accent-[#D92D43] cursor-pointer" />
                    </label>
                </div>
            </div>
        </div>
    </form>

    {{-- Section 5: Cụm rạp & Thành phố --}}
    <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-[#141620]">Cụm rạp &amp; Khu vực thành phố</h2>
                <p class="text-xs text-slate-400 mt-0.5">Mọi thay đổi ở đây cập nhật ngay cho bộ lọc rạp, modal khu vực và trang chi tiết phim.</p>
            </div>
            <form method="POST" action="{{ route('admin.settings.post') }}">
                @csrf
                <input type="hidden" name="action" value="add_cinema" />
                <button type="submit" class="h-9 px-4 rounded-xl bg-[#141620] hover:bg-[#23273a] text-white text-xs font-semibold cursor-pointer">
                    + Thêm cụm rạp
                </button>
            </form>
        </div>

        <div class="space-y-2.5">
            @foreach ($cinemas as $cn)
                <form method="POST" action="{{ route('admin.settings.post') }}" class="grid grid-cols-1 md:grid-cols-[0.55fr_1.1fr_0.9fr_1.4fr_0.75fr_auto_auto] gap-2.5 items-center rounded-xl bg-[#F8F9FC] p-3">
                    @csrf
                    <input type="hidden" name="ma_rap" value="{{ $cn->ma_rap }}" />
                    <div class="text-xs font-bold text-[#141620]">
                        {{ $cn->ma_rap }}
                        <span class="block text-[10px] font-normal text-slate-400">{{ $cn->phong_chieus_count }} phòng</span>
                    </div>
                    <input name="ten_rap" value="{{ $cn->ten_rap }}" class="h-9 px-2.5 bg-white rounded-lg text-xs font-semibold outline-none" />
                    <input name="thanh_pho" value="{{ $cn->thanh_pho }}" class="h-9 px-2.5 bg-white rounded-lg text-xs outline-none" />
                    <input name="dia_chi" value="{{ $cn->dia_chi }}" class="h-9 px-2.5 bg-white rounded-lg text-xs outline-none" />
                    <input name="so_dien_thoai" value="{{ $cn->so_dien_thoai }}" class="h-9 px-2.5 bg-white rounded-lg text-xs outline-none" />
                    <button type="submit" name="action" value="save_cinema" class="h-9 px-3.5 rounded-lg bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">Lưu</button>
                    <button type="submit" name="action" value="delete_cinema" class="h-9 px-3 rounded-lg bg-[#FFF1F3] hover:bg-[#ffe1e6] text-[#C6283B] text-xs font-semibold cursor-pointer">Xóa</button>
                </form>
            @endforeach
        </div>
    </div>
</div>
@endsection
