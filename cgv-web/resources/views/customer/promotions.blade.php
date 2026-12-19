@extends('layouts.customer')

@section('title', 'Ưu đãi & đổi điểm — CGV Cinemas')

@php
    $hasActiveFilter = trim($promoSearch) !== '' || $tierFilter !== 'ALL' || $typeFilter !== 'ALL';
    $tier = $card?->hang_the ?? 'Member';
    $points = (int) ($card?->diem_tich_luy ?? 0);
    $spend = (int) ($card?->tong_chi_tieu_nam ?? 0);
    $goldMin = (int) ($siteSettings['goldThreshold'] ?? 4000000);
    $vipMin = (int) ($siteSettings['vipThreshold'] ?? ($card?->nguong_vip ?? 10000000));
    $threshold = in_array($tier, ['Member', 'U22'], true) ? $goldMin : $vipMin;
    $nextTierLabel = in_array($tier, ['Member', 'U22'], true) ? 'Gold' : 'VIP';
    $vipPercent = min(100, (int) round(($spend / max(1, $threshold)) * 100));
    $remainingVip = max(0, $threshold - $spend);
    $redeemCost = (int) ($siteSettings['redeemPointsCost'] ?? 500);
    $redeemDiscount = (int) ($siteSettings['redeemDiscountAmount'] ?? 50000);
    $pointsAfter = max(0, $points - $redeemCost);
@endphp

@section('content')
<div class="space-y-6">
    {{-- Crimson Promo Banner --}}
    <section class="cgv-promo-banner rounded-[20px] p-6 sm:p-9 flex flex-col sm:flex-row sm:items-center justify-between gap-6">
        <div class="space-y-2">
            <p class="text-[10px] font-bold tracking-[0.16em] text-rose-200/80 uppercase">{{ $siteSettings['promoEyebrow'] ?? 'THÊM ƯU ĐÃI. THÊM TRẢI NGHIỆM.' }}</p>
            <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight text-white leading-tight whitespace-pre-line">
                {{ str_replace('. ', ".\n", $siteSettings['promoTitle'] ?? 'Một tấm vé. Nhiều đặc quyền.') }}
            </h1>
        </div>
        <div class="sm:text-right">
            <p class="text-4xl sm:text-5xl font-extrabold tracking-tight text-white">{{ $siteSettings['promoStat'] ?? '50K' }}</p>
            <p class="text-[11px] font-bold tracking-[0.12em] text-rose-200/80 uppercase mt-1">{{ $siteSettings['promoSubtitle'] ?? 'DÀNH CHO HỘI VIÊN GOLD' }}</p>
        </div>
    </section>

    {{-- Offers Header & Filters --}}
    <form method="GET" action="{{ route('promotions.index') }}" class="space-y-4">
        <h2 class="text-xl sm:text-2xl font-bold tracking-tight text-white">Ưu đãi dành cho bạn</h2>
        <div class="grid grid-cols-1 gap-3 items-center {{ $hasActiveFilter ? 'md:grid-cols-[1.2fr_1fr_1fr_auto]' : 'md:grid-cols-[1.35fr_1fr_1fr]' }}">
            <div class="relative">
                <input name="q" value="{{ $promoSearch }}" placeholder="Tìm chương trình ưu đãi / mã voucher..." class="w-full h-10 bg-[#1B1D27] text-white rounded-xl text-xs pl-3.5 pr-9 placeholder:text-slate-500 outline-none" />
                <button type="submit" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white cursor-pointer">
                    <x-icon name="search" class="size-3.5" />
                </button>
            </div>
            <select name="tier" onchange="this.form.submit()" class="h-10 w-full bg-[#1B1D27] text-white rounded-xl text-xs pl-3.5 pr-3 outline-none cursor-pointer">
                <option value="ALL" {{ $tierFilter === 'ALL' ? 'selected' : '' }}>Hạng áp dụng: Tất cả</option>
                <option value="VIP" {{ $tierFilter === 'VIP' ? 'selected' : '' }}>Chỉ dành cho VIP</option>
                <option value="GOLD" {{ $tierFilter === 'GOLD' ? 'selected' : '' }}>Gold / VIP</option>
                <option value="U22" {{ $tierFilter === 'U22' ? 'selected' : '' }}>U22</option>
                <option value="ALL_MEMBERS" {{ $tierFilter === 'ALL_MEMBERS' ? 'selected' : '' }}>Mọi thành viên</option>
            </select>
            <select name="type" onchange="this.form.submit()" class="h-10 w-full bg-[#1B1D27] text-white rounded-xl text-xs pl-3.5 pr-3 outline-none cursor-pointer">
                <option value="ALL" {{ $typeFilter === 'ALL' ? 'selected' : '' }}>Loại ưu đãi: Tất cả</option>
                <option value="fixed" {{ $typeFilter === 'fixed' ? 'selected' : '' }}>Giảm tiền trực tiếp</option>
                <option value="percent" {{ $typeFilter === 'percent' ? 'selected' : '' }}>Giảm phần trăm</option>
            </select>
            @if ($hasActiveFilter)
                <a href="{{ route('promotions.index') }}" class="h-10 px-5 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-slate-200 text-xs font-semibold inline-flex items-center justify-center">
                    Xóa lọc
                </a>
            @endif
        </div>
    </form>

    {{-- Voucher Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        @forelse ($vouchers as $v)
            @php
                $isSelected = $featuredVoucher && $v->ma_voucher === $featuredVoucher->ma_voucher;
                $isExpiringSoon = $v->han_su_dung->lte(now()->addDays(20)) || $v->han_su_dung->format('d/m/Y') === '15/12/2026';
                $isSaved = in_array($v->ma_voucher, $savedVoucherCodes ?? [], true);
                $elig = $v->checkEligibility($customer);
                $reqCode = $v->requiredTierCode();
                $tierBadgeClass = match ($reqCode) {
                    'VIP' => 'bg-amber-500/20 text-amber-300',
                    'GOLD' => 'bg-yellow-500/15 text-yellow-200',
                    'U22' => 'bg-sky-500/15 text-sky-300',
                    default => 'bg-white/10 text-slate-300',
                };
            @endphp
            <div onclick="window.location='{{ route('promotions.index', ['voucher' => $v->ma_voucher, 'q' => $promoSearch, 'tier' => $tierFilter, 'type' => $typeFilter]) }}'" class="rounded-[18px] p-5 flex flex-col justify-between gap-5 transition-all cursor-pointer text-left {{ $isSelected ? 'bg-[#22171D] ring-1 ring-red-500/35' : 'bg-[#141620] hover:bg-[#191C28]' }}">
                <div class="flex items-center justify-between gap-2 min-h-[20px]">
                    <p class="text-[10px] font-bold tracking-[0.1em] text-slate-400 uppercase">{{ $v->badge }}</p>
                    <div class="flex items-center flex-wrap justify-end gap-1.5">
                        <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $tierBadgeClass }}">{{ $v->requiredTierLabel() }}</span>
                        @if ($isExpiringSoon)
                            <span class="inline-flex rounded-full bg-amber-500/15 text-amber-300 px-2 py-0.5 text-[10px] font-semibold">Sắp hết hạn</span>
                        @endif
                        @if ($v->so_luot_con_lai <= 0)
                            <span class="inline-flex rounded-full bg-white/10 text-slate-400 px-2 py-0.5 text-[10px] font-semibold">Hết lượt</span>
                        @endif
                        @if ($isSelected)
                            <span class="inline-flex rounded-full bg-[#D92D43]/20 text-rose-300 px-2 py-0.5 text-[10px] font-semibold">Đang xem</span>
                        @endif
                    </div>
                </div>
                <div class="space-y-1.5">
                    <p class="text-3xl font-extrabold tracking-tight text-white">{{ $v->hien_thi_giam }}</p>
                    <p class="text-xs text-slate-400">Hạn dùng {{ $v->han_su_dung->format('d/m/Y') }}</p>
                </div>

                <div class="pt-3 flex items-center justify-between" onclick="event.stopPropagation()">
                    <span class="text-xs font-bold tracking-wider text-white">{{ $v->ma_voucher }}</span>
                    <form method="POST" action="{{ route('promotions.toggle', $v->ma_voucher) }}">
                        @csrf
                        @if ($isSaved)
                            <button type="submit" class="text-xs font-semibold cursor-pointer text-emerald-400">
                                Đã lưu ✓
                            </button>
                        @elseif ($elig['ok'])
                            <button type="submit" class="text-xs font-semibold cursor-pointer text-[#E6495E] hover:underline">
                                Lưu mã +
                            </button>
                        @else
                            <button type="submit" title="{{ $elig['message'] }}" class="text-xs font-semibold cursor-pointer text-amber-300/80 hover:text-amber-200">
                                {{ $v->requiredTierLabel() }} 🔒
                            </button>
                        @endif
                    </form>
                </div>
            </div>
        @empty
            <div class="md:col-span-3 rounded-[18px] bg-[#141620] p-8 text-center text-xs text-slate-400">
                Không có voucher phù hợp bộ lọc.
            </div>
        @endforelse
    </div>

    {{-- Bottom 2-Column Details + Point Exchange --}}
    <div class="grid grid-cols-1 lg:grid-cols-[1.5fr_1fr] gap-5 items-stretch">
        <div class="rounded-[18px] bg-[#141620] p-6 flex flex-col justify-between gap-5">
            @if ($featuredVoucher)
                @php
                    $featSaved = in_array($featuredVoucher->ma_voucher, $savedVoucherCodes ?? [], true);
                    $featElig = $featuredVoucher->checkEligibility($customer);
                @endphp
                <div class="space-y-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-lg font-bold text-white">{{ $featuredVoucher->tieu_de }}</h3>
                            <span class="inline-flex rounded-full bg-amber-500/15 text-amber-300 px-2.5 py-0.5 text-[10px] font-bold">
                                {{ $featuredVoucher->requiredTierLabel() }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-400 mt-1">
                            {{ $featuredVoucher->ma_voucher }} · Hạn dùng {{ $featuredVoucher->han_su_dung->format('d/m/Y') }} · Còn {{ $featuredVoucher->so_luot_con_lai }} lượt sử dụng
                        </p>
                    </div>
                    <div class="space-y-2.5 text-xs text-slate-300">
                        @foreach (($featuredVoucher->quy_tac ?? []) as $rule)
                            <div class="flex items-start gap-2.5">
                                <x-icon name="check" class="size-3.5 text-emerald-400 mt-0.5 shrink-0" />
                                <span>{{ $rule }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @if ($featSaved)
                        <button type="button" onclick="navigator.clipboard?.writeText(@js($featuredVoucher->ma_voucher)); window.cgvToast(@js('Đã sao chép mã '.$featuredVoucher->ma_voucher), 'success')" class="w-full h-10 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-slate-200 font-semibold text-xs inline-flex items-center justify-center cursor-pointer">
                            <x-icon name="copy" class="size-3.5 mr-1.5" />
                            Sao chép mã
                        </button>
                    @elseif ($featElig['ok'])
                        <form method="POST" action="{{ route('promotions.toggle', $featuredVoucher->ma_voucher) }}">
                            @csrf
                            <button type="submit" class="w-full h-10 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-slate-200 font-semibold text-xs cursor-pointer">
                                Lưu mã vào ví voucher
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('promotions.toggle', $featuredVoucher->ma_voucher) }}">
                            @csrf
                            <button type="submit" class="w-full h-10 rounded-xl bg-[#1B1D27] text-amber-300/90 font-semibold text-xs cursor-pointer">
                                {{ $featuredVoucher->requiredTierLabel() }} 🔒
                            </button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('booking.draft') }}">
                        @csrf
                        <input type="hidden" name="from_promotions" value="1" />
                        <input type="hidden" name="showtime_id" value="{{ $promoShowtimeId ?? 'SC-101' }}" />
                        <input type="hidden" name="voucher_code" value="{{ $featuredVoucher->ma_voucher }}" />
                        <button type="submit" class="w-full h-10 rounded-xl {{ $featElig['ok'] ? 'bg-[#D92D43] hover:bg-[#be2438] text-white' : 'bg-[#242733] text-slate-400' }} font-semibold text-xs inline-flex items-center justify-center cursor-pointer">
                            {{ $featElig['ok'] ? 'Áp dụng đặt vé ngay' : 'Chưa đủ hạng áp dụng' }}
                            <x-icon name="arrow-right" class="size-3.5 ml-1.5" />
                        </button>
                    </form>
                </div>
            @endif
        </div>

        <form method="POST" action="{{ route('promotions.redeem') }}" class="rounded-[18px] bg-[#141620] p-6 flex flex-col justify-between gap-5">
            @csrf
            <div class="space-y-4">
                <h3 class="text-lg font-bold text-white">Đổi điểm. Nhận niềm vui.</h3>
                <div class="flex items-baseline gap-2">
                    <span class="text-4xl font-extrabold text-[#E8C989] tabular-nums">{{ number_format($points, 0, ',', '.') }}</span>
                    <span class="text-xs text-slate-400">điểm khả dụng</span>
                </div>
                <div class="space-y-1 text-xs text-slate-300">
                    <p id="promo-redeem-preview-title" class="font-semibold text-white">{{ number_format($redeemCost, 0, ',', '.') }} điểm → Voucher {{ \App\Support\CgvFormat::vnd($redeemDiscount) }}</p>
                    <p id="promo-redeem-preview-after" class="text-slate-400">Sau khi đổi còn {{ number_format($pointsAfter, 0, ',', '.') }} điểm.</p>
                </div>
                <select id="promo-points-select" name="points_cost" class="w-full h-10 px-3 bg-[#1B1D27] text-white rounded-xl text-xs outline-none cursor-pointer">
                    <option value="{{ $redeemCost }}">Voucher {{ \App\Support\CgvFormat::vnd($redeemDiscount) }} ({{ number_format($redeemCost, 0, ',', '.') }} điểm)</option>
                    <option value="{{ $redeemCost * 2 }}">Voucher {{ \App\Support\CgvFormat::vnd($redeemDiscount * 2) }} ({{ number_format($redeemCost * 2, 0, ',', '.') }} điểm)</option>
                </select>
            </div>
            <button type="submit" class="w-full h-10 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs cursor-pointer">
                Xác nhận đổi điểm
            </button>
        </form>
    </div>

    {{-- Tier Benefits Table (Member, Gold Member, VIP) --}}
    <div class="rounded-[18px] bg-[#141620] p-6 space-y-5">
        <div class="space-y-3 border-b border-white/[0.06] pb-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-lg font-bold text-white">Quyền lợi hạng thẻ hội viên</h3>
                <span class="text-xs font-bold text-[#E8C989] tabular-nums">
                    {{ $vipPercent }}% lên {{ $nextTierLabel }} · {{ number_format($points, 0, ',', '.') }} điểm
                </span>
            </div>
            <div class="space-y-2">
                <div class="h-2 w-full rounded-full bg-[#242733] overflow-hidden">
                    <div class="h-full rounded-full bg-gradient-to-r from-[#C89D4E] to-[#E9C97A]" style="width: {{ $vipPercent }}%"></div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-400 tabular-nums">
                    <span>Chi tiêu 2026: {{ number_format($spend, 0, ',', '.') }} / {{ number_format($threshold, 0, ',', '.') }} đ</span>
                    <span>
                        @if ($tier === 'VIP')
                            Đã đạt hạng thành viên cao nhất (<span class="font-semibold text-slate-200">VIP</span>)
                        @else
                            Còn <span class="font-semibold text-slate-200">{{ \App\Support\CgvFormat::vnd($remainingVip) }}</span> lên hạng {{ $nextTierLabel }}
                        @endif
                    </span>
                </div>
            </div>
        </div>

        <div class="overflow-x-auto pb-1">
        <div class="min-w-[560px] space-y-3">
        <div class="grid grid-cols-4 gap-3 text-xs pb-1 text-slate-400 font-semibold">
            <span>Hạng thẻ</span>
            <span>Điều kiện chi tiêu năm</span>
            <span>Tích điểm</span>
            <span>Đặc quyền chính</span>
        </div>
        <div class="space-y-3 text-xs text-slate-300">
            <div class="grid grid-cols-4 gap-3 items-center">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold {{ $tier === 'Member' ? 'text-[#E8C989]' : 'text-white' }}">U22 / Member</span>
                    @if ($tier === 'Member')
                        <span class="inline-flex rounded-full bg-[#E8C989]/15 text-[#E8C989] px-2 py-0.5 text-[10px] font-semibold">
                            Hạng hiện tại
                        </span>
                    @endif
                </div>
                <span>&lt; {{ \App\Support\CgvFormat::vnd($goldMin) }}</span>
                <span>5% giá vé</span>
                <span>Ưu đãi vé U22 &amp; quà sinh nhật</span>
            </div>
            <div class="grid grid-cols-4 gap-3 items-center">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold {{ $tier === 'Gold Member' ? 'text-[#E8C989]' : 'text-white' }}">Gold Member</span>
                    @if ($tier === 'Gold Member')
                        <span class="inline-flex rounded-full bg-[#E8C989]/15 text-[#E8C989] px-2 py-0.5 text-[10px] font-semibold">
                            Hạng hiện tại
                        </span>
                    @endif
                </div>
                <span>{{ number_format($goldMin, 0, ',', '.') }} – {{ \App\Support\CgvFormat::vnd($vipMin) }}</span>
                <span>7% giá vé</span>
                <span>2 vé 2D miễn phí / năm</span>
            </div>
            <div class="grid grid-cols-4 gap-3 items-center">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold {{ $tier === 'VIP' ? 'text-[#E8C989]' : 'text-white' }}">VIP</span>
                    @if ($tier === 'VIP')
                        <span class="inline-flex rounded-full bg-[#E8C989]/15 text-[#E8C989] px-2 py-0.5 text-[10px] font-semibold">
                            Hạng hiện tại
                        </span>
                    @endif
                </div>
                <span>≥ {{ \App\Support\CgvFormat::vnd($vipMin) }}</span>
                <span>10% giá vé</span>
                <span>Ưu tiên quầy VIP &amp; 4 vé</span>
            </div>
        </div>
        </div>
        </div>
    </div>

    <a href="{{ route('tickets.index') }}" class="inline-flex items-center gap-1.5 text-xs text-slate-400 hover:text-white transition-colors">
        Xem lịch sử tích điểm
        <x-icon name="arrow-right" class="size-3.5" />
    </a>
</div>
@endsection

@push('scripts')
<script>
    const currentPoints = {{ (int) $points }};
    const baseRedeemCost = {{ (int) $redeemCost }};
    const baseRedeemDiscount = {{ (int) $redeemDiscount }};
    document.getElementById('promo-points-select')?.addEventListener('change', (e) => {
        const cost = Number(e.target.value || baseRedeemCost);
        const titleEl = document.getElementById('promo-redeem-preview-title');
        const afterEl = document.getElementById('promo-redeem-preview-after');
        const discount = cost >= baseRedeemCost * 2 ? baseRedeemDiscount * 2 : baseRedeemDiscount;
        if (titleEl) {
            titleEl.textContent = `${cost.toLocaleString('vi-VN')} điểm → Voucher ${discount.toLocaleString('vi-VN')} đ`;
        }
        if (afterEl) {
            const left = Math.max(0, currentPoints - cost);
            afterEl.textContent = `Sau khi đổi còn ${left.toLocaleString('vi-VN')} điểm.`;
        }
    });
</script>
@endpush
