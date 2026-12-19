@props(['showtime', 'summary', 'draft', 'savedVouchers' => null, 'ctaLabel' => 'Tiếp tục thanh toán', 'ctaIcon' => 'arrow-right', 'footerNote' => null, 'ctaFormId' => null, 'ctaFormAction' => null, 'ctaHref' => null])

@php
    $movie = $showtime->phim;
    $cinema = $showtime->phongChieu?->rapChieu?->ten_rap ?? 'CGV Hùng Vương Plaza';
    $fmt = $showtime->dinh_dang_chieu === 'IMAX' ? 'IMAX 2D' : $showtime->dinh_dang_chieu;
    $audioLabel = $showtime->audioLabel();
    $savedList = collect($savedVouchers ?? []);
@endphp

<div class="space-y-2.5">
    <aside class="rounded-[18px] bg-[#141620] p-5 space-y-4">
        <div class="flex items-start gap-3.5 pb-4">
            <img src="{{ $movie->poster }}" alt="{{ $movie->ten_phim }}" class="w-16 h-22 rounded-xl object-cover shrink-0" />
            <div class="space-y-1.5 min-w-0">
                <h3 class="text-base font-bold text-white leading-tight">{{ $movie->ten_phim }}</h3>
                <p class="text-[11px] text-slate-400">{{ $movie->nhan_do_tuoi }} · {{ $movie->thoi_luong }} phút</p>
                <span class="inline-flex rounded-full bg-[#1B1D27] px-2.5 py-0.5 text-[10px] font-bold text-white">
                    {{ $fmt }}@if ($audioLabel && ! str_contains(mb_strtolower($fmt), mb_strtolower($audioLabel))) · {{ $audioLabel }} @endif
                </span>
            </div>
        </div>

        <div class="space-y-1 pb-3">
            <p class="text-xs font-bold text-white">{{ $cinema }}</p>
            <p class="text-xs text-slate-400">
                {{ $showtime->phongChieu?->ten_phong }} · {{ $showtime->bat_dau->format('H:i') }} · {{ $showtime->ngay_chieu->format('d/m/Y') }}
            </p>
        </div>

        <div class="space-y-2 pb-3 text-xs">
            <div class="flex items-center justify-between">
                <span id="summary-seat-tier" class="text-slate-400">{{ $summary['seatTierLabel'] }}</span>
                <span id="summary-seats-list" class="font-bold text-white">
                    {{ count($summary['seats']) ? implode(', ', $summary['seats']) : 'Chưa chọn ghế' }}
                </span>
            </div>
            <div id="summary-combo-lines" class="space-y-1.5">
                @foreach ($summary['comboLines'] as $line)
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">{{ $line['ten_combo'] }}</span>
                        <span class="font-semibold text-white">{{ $line['so_luong'] }} phần</span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="space-y-2 pb-3">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-medium text-slate-400">Mã ưu đãi</p>
                <button
                    type="button"
                    id="summary-remove-voucher"
                    class="text-[11px] text-rose-300 hover:text-rose-200 hover:underline cursor-pointer {{ !empty($draft['voucherCode']) ? '' : 'hidden' }}"
                >
                    Gỡ mã
                </button>
            </div>
            <div class="flex gap-2">
                <input id="summary-voucher-input" type="text" list="saved-voucher-suggestions" value="{{ $draft['voucherCode'] ?? '' }}" placeholder="Nhập mã ưu đãi..." class="flex-1 h-9 px-3 bg-[#1B1D27] text-white rounded-lg text-xs font-semibold uppercase outline-none" />
                <button type="button" id="summary-apply-voucher" class="h-9 px-3.5 rounded-lg bg-[#242733] hover:bg-[#2f3344] text-white text-xs font-semibold cursor-pointer">
                    Áp dụng
                </button>
            </div>
            @if ($savedList->isNotEmpty())
                <datalist id="saved-voucher-suggestions">
                    @foreach ($savedList as $sv)
                        @php $svDisp = $sv->loai_giam === 'percent' ? ((int) $sv->gia_tri_giam).'%' : \App\Support\CgvFormat::vnd($sv->gia_tri_giam); @endphp
                        <option value="{{ $sv->ma_voucher }}">Giảm {{ $svDisp }} · Đơn vé từ {{ \App\Support\CgvFormat::vnd($sv->don_toi_thieu) }}</option>
                    @endforeach
                </datalist>
                <div id="summary-saved-voucher-list" class="space-y-1.5 pt-0.5">
                    <p class="text-[11px] text-slate-400">Mã đã lưu của bạn (bấm để điền nhanh):</p>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($savedList as $sv)
                            @php
                                $svDisp = $sv->loai_giam === 'percent' ? ((int) $sv->gia_tri_giam).'%' : \App\Support\CgvFormat::vnd($sv->gia_tri_giam);
                                $isCur = strtoupper((string) ($draft['voucherCode'] ?? '')) === strtoupper($sv->ma_voucher);
                            @endphp
                            <button
                                type="button"
                                data-saved-voucher-pick="{{ $sv->ma_voucher }}"
                                title="Giảm {{ $svDisp }} · Đơn vé từ {{ \App\Support\CgvFormat::vnd($sv->don_toi_thieu) }}"
                                class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer {{ $isCur ? 'bg-emerald-500/20 text-emerald-300 ring-1 ring-emerald-500/40' : 'bg-[#1B1D27] hover:bg-[#252938] text-slate-200 ring-1 ring-white/[0.08]' }}"
                            >
                                {{ $sv->ma_voucher }} · -{{ $svDisp }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @else
                <p id="summary-saved-voucher-empty" class="text-[11px] text-slate-400 pt-0.5">
                    Nhấn vào <a href="{{ route('promotions.index') }}" class="font-semibold text-[#FF6B7D] hover:text-[#FF8595] underline">Ưu đãi</a> để lấy thêm voucher.
                </p>
            @endif
            <p id="summary-voucher-badge" class="{{ $summary['appliedVoucher'] ? 'inline-flex' : 'hidden' }} items-center gap-1.5 text-[11px] font-medium text-emerald-400">
                <x-icon name="check" class="size-3.5" />
                <span id="summary-voucher-text">
                    @if ($summary['appliedVoucher'])
                        Đã giảm {{ $summary['appliedVoucher']->hien_thi_giam }} ({{ $summary['appliedVoucher']->ma_voucher }})
                    @endif
                </span>
            </p>
            <p id="summary-voucher-error" role="alert" class="text-[11px] font-medium text-rose-300 {{ !empty($summary['voucherError']) ? '' : 'hidden' }}">
                {{ $summary['voucherError'] ?? '' }}
            </p>
            <label class="flex items-center gap-2 text-[11px] text-slate-400 cursor-pointer pt-0.5">
                <input id="summary-redeem-checkbox" type="checkbox" {{ !empty($draft['redeemPoints']) ? 'checked' : '' }} class="size-4 rounded accent-[#D92D43] cursor-pointer" />
                Đổi {{ number_format($siteSettings['redeemPointsCost'] ?? 500, 0, ',', '.') }} điểm để giảm thêm {{ \App\Support\CgvFormat::vnd($siteSettings['redeemDiscountAmount'] ?? 50000) }}
            </label>
        </div>

        <div class="space-y-2 text-xs pb-3">
            <div class="flex justify-between text-slate-300">
                <span id="summary-ticket-label">{{ $summary['unitPriceLabel'] ?? (count($summary['seats']).' vé') }}</span>
                <span id="summary-ticket-subtotal" class="font-semibold text-white">{{ \App\Support\CgvFormat::vnd($summary['ticketSubtotal']) }}</span>
            </div>
            @if ((int) ($summary['cinemaSurcharge'] ?? 0) !== 0)
                @php $surcharge = (int) $summary['cinemaSurcharge']; @endphp
                <div class="flex justify-between text-[11px] {{ $surcharge > 0 ? 'text-amber-300' : 'text-emerald-400' }}">
                    <span>{{ $surcharge > 0 ? 'Đã gồm phụ thu rạp' : 'Đã gồm ưu đãi khu vực' }}</span>
                    <span class="font-semibold tabular-nums">{{ ($surcharge > 0 ? '+' : '').\App\Support\CgvFormat::vnd($surcharge) }}/vé</span>
                </div>
            @endif
            <div class="flex justify-between text-slate-300">
                <span>Combo bắp nước</span>
                <span id="summary-combo-subtotal" class="font-semibold text-white">{{ \App\Support\CgvFormat::vnd($summary['comboSubtotal']) }}</span>
            </div>
            <div class="flex justify-between text-emerald-400">
                <span>Giảm giá</span>
                <span id="summary-discount" class="font-semibold">
                    {{ $summary['discount'] > 0 ? '-'.\App\Support\CgvFormat::vnd($summary['discount']) : '0 đ' }}
                </span>
            </div>
        </div>

        <div class="space-y-3">
            <p class="text-xs font-medium text-slate-400">Tổng thanh toán</p>
            <p id="summary-total-payable" class="text-3xl font-extrabold tracking-tight text-white tabular-nums">
                {{ \App\Support\CgvFormat::vnd($summary['totalPayable']) }}
            </p>
            @if ($ctaFormId)
                <button type="submit" id="summary-cta-submit" form="{{ $ctaFormId }}" @if ($ctaFormAction) formaction="{{ $ctaFormAction }}" @endif class="w-full h-11 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs inline-flex items-center justify-center cursor-pointer">
                    <span id="summary-cta-label">{{ $ctaLabel }}</span>
                    <x-icon :name="$ctaIcon" class="size-3.5 ml-1.5" />
                </button>
            @elseif ($ctaHref)
                <button type="button" id="summary-cta-btn" data-href="{{ $ctaHref }}" class="w-full h-11 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs inline-flex items-center justify-center cursor-pointer">
                    <span>{{ $ctaLabel }}</span>
                    <x-icon :name="$ctaIcon" class="size-3.5 ml-1.5" />
                </button>
            @endif
        </div>
    </aside>
    @if ($footerNote)
        <p class="text-[11px] text-slate-500 text-center">{{ $footerNote }}</p>
    @endif
</div>
