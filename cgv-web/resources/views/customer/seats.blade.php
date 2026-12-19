@extends('layouts.customer')

@section('title', 'Chọn ghế & combo — CGV Cinemas')

@php
    $room = $showtime->phongChieu;
    $cinema = $room?->rapChieu;
    $audioLabel = $showtime->audioLabel();
    $letters = str_split(substr('ABCDEFGHIJ', 0, $room?->so_hang ?? 5));
    $cols = range(1, $room?->so_cot ?? 8);
    // Dùng đúng cấu trúc hàng/cột và sơ đồ ghế thực tế của từng phòng tại rạp (RP03, GH01)
    $selectedSeats = $draft['selectedSeats'] ?? [];
    $stdPrice = (int) ($seatTierPrices['Thường'] ?? $showtime->gia_co_ban);
    $vipPrice = (int) ($seatTierPrices['VIP'] ?? $stdPrice);
    $sweetPrice = (int) ($seatTierPrices['Sweetbox'] ?? $vipPrice);
    $vipSurcharge = max(0, $vipPrice - $stdPrice);
    $sweetSurcharge = max(0, $sweetPrice - $stdPrice);
    $cinemaSurcharge = (int) ($summary['cinemaSurcharge'] ?? 0);
@endphp

@section('content')
<div class="space-y-6">
    <x-booking-steps-header
        title="Chọn chỗ ngồi yêu thích"
        :initialSeconds="$remainingSeconds ?? 600"
        :currentStep="2"
        :expiresAt="$holdExpiresAtIso ?? null"
        :hasHold="$hasActiveHold ?? false"
        :expiredRedirectUrl="route('booking.seats', $showtime->ma_suat)"
    />

    @if (!($siteSettings['onlineBookingEnabled'] ?? true))
        <div class="rounded-2xl bg-amber-500/15 px-5 py-3 text-xs text-amber-200 font-medium">
            Đặt vé trực tuyến hiện đang tạm bảo trì theo cấu hình quản trị. Bạn vẫn có thể xem sơ đồ ghế, hoặc đặt vé trực tiếp tại quầy rạp.
        </div>
    @endif

    @if (! empty($holdExpiredNotice))
        <div id="seat-hold-expired-alert" role="alert" class="rounded-2xl bg-rose-500/12 px-4 py-3 text-xs text-rose-200 flex items-center gap-2.5">
            <x-icon name="clock" class="size-4 text-rose-300 shrink-0" />
            <span>{{ $holdExpiredNotice }}</span>
        </div>
    @endif

    @if (session('toast_error'))
        <div id="seat-conflict-alert" role="alert" class="rounded-2xl bg-amber-500/12 px-4 py-3 text-xs text-amber-200">
            {{ session('toast_error') }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-[1.6fr_0.9fr] gap-6 items-start">
        <div class="space-y-5">
            {{-- Seat Map Panel --}}
            <div
                id="seat-map-panel"
                data-showtime-id="{{ $showtime->ma_suat }}"
                data-cinema-id="{{ $cinema?->ma_rap }}"
                data-room-id="{{ $room?->ma_phong }}"
                data-room-rows="{{ $room?->so_hang }}"
                data-room-cols="{{ $room?->so_cot }}"
                class="rounded-[18px] bg-[#141620] p-5 sm:p-6 space-y-6"
            >
                <div id="seat-showtime-confirmation" class="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <span class="font-bold text-white">{{ $showtime->phim?->ten_phim }} · {{ $cinema?->ten_rap ?? 'CGV Cinemas' }} · {{ $room?->ten_phong }} · {{ $showtime->dinh_dang_chieu }}</span>
                    <span class="text-slate-400">{{ $showtime->bat_dau->format('H:i') }} ~ {{ $showtime->ket_thuc->format('H:i') }} · {{ $showtime->ngay_chieu->format('d/m/Y') }}</span>
                </div>

                <div class="space-y-1.5 text-center px-6">
                    <div class="h-[3px] w-full rounded-full bg-gradient-to-r from-transparent via-slate-400/60 to-transparent"></div>
                    <p class="text-[10px] font-semibold tracking-[0.25em] text-slate-500 uppercase">MÀN HÌNH</p>
                </div>

                <div class="space-y-2 overflow-x-auto pb-1">
                    @foreach ($letters as $row)
                        <div class="flex items-center justify-center gap-2 min-w-[540px]">
                            <span class="w-5 text-[11px] font-bold text-slate-500 text-center">{{ $row }}</span>
                            <div class="grid gap-1.5 flex-1 max-w-[600px]" style="grid-template-columns: repeat({{ count($cols) }}, minmax(0, 1fr));">
                                @foreach ($cols as $col)
                                    @php
                                        $code = $row.$col;
                                        $info = $seatInventory[$code] ?? ['type' => 'Thường', 'status' => 'Trống', 'rawStatus' => 'Trống', 'roomMaintenance' => false];
                                        $rawStatus = $info['status'] ?? 'Trống';
                                        $isMaint = $rawStatus === 'Bảo trì' || ! empty($info['roomMaintenance']);
                                        $isHeldOther = $rawStatus === 'Đang giữ';
                                        $isSold = in_array($rawStatus, ['Đã bán', 'Đã sử dụng'], true);
                                        $isUnavailable = $isMaint || $isHeldOther || $isSold;
                                        $isSelected = in_array($code, $selectedSeats, true) && ! $isUnavailable;
                                        $seatType = $info['type'];
                                        $seatState = $isMaint
                                            ? 'maintenance'
                                            : ($isHeldOther
                                                ? 'held'
                                                : ($isSold
                                                    ? 'sold'
                                                    : ($isSelected ? 'selected' : 'available')));
                                        $seatSymbol = $isMaint ? '⊘' : ($isHeldOther ? '◷' : ($isSold ? '×' : $code));
                                        $seatAria = $isMaint
                                            ? "Ghế {$code} đang bảo trì"
                                            : ($isHeldOther
                                                ? "Ghế {$code} đang được giữ tạm"
                                                : ($isSold
                                                    ? "Ghế {$code} đã bán"
                                                    : "Ghế {$code} ({$seatType})"));
                                        $baseClass = $isMaint
                                            ? 'bg-[#1E1620] text-amber-300 cursor-not-allowed'
                                            : ($isHeldOther
                                                ? 'bg-[#2B2118] text-[#E6B85C] cursor-not-allowed'
                                                : ($isSold
                                                    ? 'bg-[#181A24] text-slate-600 cursor-not-allowed'
                                                    : ($isSelected
                                                        ? 'bg-[#D92D43] text-white shadow-md shadow-[#D92D43]/30 cursor-pointer'
                                                        : ($seatType === 'VIP'
                                                            ? 'bg-[#2C2419] text-[#E8C57B] hover:bg-[#3A2F20] cursor-pointer'
                                                            : ($seatType === 'Sweetbox'
                                                                ? 'bg-[#311B27] text-[#F1A3B8] hover:bg-[#412333] cursor-pointer'
                                                                : 'bg-[#202330] text-slate-300 hover:bg-[#2A2E3F] cursor-pointer')))));
                                    @endphp
                                    <button
                                        type="button"
                                        data-seat-btn
                                        data-code="{{ $code }}"
                                        data-type="{{ $seatType }}"
                                        data-seat-state="{{ $seatState }}"
                                        aria-label="{{ $seatAria }}"
                                        title="{{ $seatAria }}"
                                        {{ $isUnavailable ? 'disabled' : '' }}
                                        class="h-8 rounded-lg text-[10px] font-semibold transition-all flex items-center justify-center {{ $baseClass }}"
                                    >
                                        {{ $seatSymbol }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="pt-2 space-y-2 text-[11px] text-slate-400">
                    <div class="flex flex-wrap items-center justify-center gap-5">
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded bg-[#202330]"></span>Trống · Thường · {{ \App\Support\CgvFormat::vnd($stdPrice) }}</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded bg-[#2C2419]"></span>VIP · {{ \App\Support\CgvFormat::vnd($vipPrice) }}@if ($vipSurcharge > 0) (phụ thu +{{ \App\Support\CgvFormat::vnd($vipSurcharge) }}) @endif</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded bg-[#311B27]"></span>Sweetbox · {{ \App\Support\CgvFormat::vnd($sweetPrice) }}@if ($sweetSurcharge > 0) (phụ thu +{{ \App\Support\CgvFormat::vnd($sweetSurcharge) }}) @endif</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded bg-[#D92D43]"></span>Đang chọn</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded bg-[#2B2118] inline-flex items-center justify-center text-[9px] text-[#E6B85C]">◷</span>Đang giữ</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded bg-[#1E1620] inline-flex items-center justify-center text-[9px] text-amber-300">⊘</span>Bảo trì</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded bg-[#181A24] inline-flex items-center justify-center text-[9px] text-slate-500">×</span>Đã bán</span>
                    </div>
                    @if ($cinemaSurcharge !== 0)
                        <p class="text-center text-[11px] text-slate-500">
                            {{ $cinemaSurcharge > 0 ? 'Phụ thu rạp' : 'Ưu đãi rạp' }} {{ $cinema?->ten_rap }}: {{ $cinemaSurcharge > 0 ? '+' : '-' }}{{ \App\Support\CgvFormat::vnd(abs($cinemaSurcharge)) }}/ghế · {{ $summary['pricingContext']['dayType'] ?? '' }} · {{ $summary['pricingContext']['timeSlot'] ?? '' }}
                        </p>
                    @endif
                </div>
            </div>

            {{-- Combo Card (GH04: đổi số lượng hoặc bỏ qua combo) --}}
            <div class="rounded-[18px] bg-[#141620] p-5 sm:p-6 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-lg font-bold text-white">Bắp thơm, phim hay.</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Thêm combo để nhận tại quầy hoặc bấm Bỏ qua combo nếu chỉ mua vé.</p>
                    </div>
                    <button type="button" id="skip-combos-btn" class="h-8 px-3 rounded-lg bg-[#1B1D27] hover:bg-[#242733] text-xs font-semibold text-slate-300 cursor-pointer">
                        Bỏ qua combo
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                    @foreach ($combos as $idx => $combo)
                        @php
                            $qty = (int) ($draft['comboQuantities'][$combo->ma_combo] ?? 0);
                            $displayTitle = $combo->ma_combo === 'CB02' ? 'CGV Couple Combo' : $combo->ten_combo;
                        @endphp
                        <div class="flex flex-col justify-between gap-4 rounded-xl bg-[#181B26] p-4">
                            <div>
                                <h3 class="text-sm font-bold text-white">{{ $displayTitle }}</h3>
                                <p class="text-[11px] text-slate-400 mt-0.5">{{ $combo->mo_ta }}</p>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-bold text-white">{{ \App\Support\CgvFormat::vnd($combo->don_gia) }}</span>
                                <div class="inline-flex items-center gap-2 rounded-lg bg-[#1B1D27] px-2 py-1">
                                    <button type="button" data-combo-delta="-1" data-combo-id="{{ $combo->ma_combo }}" class="size-5 rounded flex items-center justify-center text-slate-300 hover:text-white cursor-pointer" aria-label="Giảm">
                                        <x-icon name="minus" class="size-3" />
                                    </button>
                                    <span id="combo-qty-{{ $combo->ma_combo }}" class="w-4 text-center text-xs font-bold text-white">{{ $qty }}</span>
                                    <button type="button" data-combo-delta="1" data-combo-id="{{ $combo->ma_combo }}" class="size-5 rounded flex items-center justify-center text-slate-300 hover:text-white cursor-pointer" aria-label="Tăng">
                                        <x-icon name="plus" class="size-3" />
                                    </button>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-4">
                <a href="{{ $backToMovieUrl ?? route('movie.detail', $showtime->ma_phim) }}" class="inline-flex items-center gap-1.5 text-xs text-slate-400 hover:text-white">
                    <x-icon name="arrow-left" class="size-3.5" />
                    Quay lại chọn suất chiếu
                </a>
                <a href="{{ route('customer.schedule', ['cinema' => $cinema?->ten_rap, 'date' => $showtime->ngay_chieu->format('Y-m-d')]) }}" class="inline-flex items-center gap-1.5 text-xs text-[#E6B85C] hover:underline">
                    Xem lịch tại {{ $cinema?->ten_rap ?? 'rạp đang chọn' }} →
                </a>
            </div>
        </div>

        <x-booking-summary-sidebar
            :showtime="$showtime"
            :summary="$summary"
            :draft="$draft"
            :savedVouchers="$savedVouchers ?? collect()"
            ctaLabel="Tiếp tục thanh toán"
            :ctaHref="route('booking.hold', $showtime->ma_suat)"
        />
    </div>
</div>
@endsection

@push('scripts')
<script>
    const maxSeats = {{ (int) $maxSeats }};
    const showtimeId = @json($showtime->ma_suat);
    const holdPostUrl = @json(route('booking.hold', $showtime->ma_suat));
    let selectedSeats = @json($selectedSeats);
    let comboQuantities = @json($draft['comboQuantities'] ?? []);

    function updateSummaryUi(summary) {
        document.getElementById('summary-seat-tier').textContent = summary.seatTierLabel;
        document.getElementById('summary-seats-list').textContent = summary.seats.length ? summary.seats.join(', ') : 'Chưa chọn ghế';
        document.getElementById('summary-ticket-label').textContent = summary.unitPriceLabel || `${summary.seats.length} vé`;
        document.getElementById('summary-ticket-subtotal').textContent = window.cgvFormatVnd(summary.ticketSubtotal);
        document.getElementById('summary-combo-subtotal').textContent = window.cgvFormatVnd(summary.comboSubtotal);
        document.getElementById('summary-discount').textContent = summary.discount > 0 ? '-' + window.cgvFormatVnd(summary.discount) : '0 đ';
        document.getElementById('summary-total-payable').textContent = window.cgvFormatVnd(summary.totalPayable);

        const comboContainer = document.getElementById('summary-combo-lines');
        if (comboContainer) {
            comboContainer.innerHTML = summary.comboLines.map(l =>
                `<div class="flex items-center justify-between"><span class="text-slate-400">${l.ten_combo}</span><span class="font-semibold text-white">${l.so_luong} phần</span></div>`
            ).join('');
        }

        const badge = document.getElementById('summary-voucher-badge');
        const badgeText = document.getElementById('summary-voucher-text');
        const errEl = document.getElementById('summary-voucher-error');
        const removeBtn = document.getElementById('summary-remove-voucher');
        const voucherVal = (document.getElementById('summary-voucher-input')?.value || '').trim();

        if (removeBtn) {
            removeBtn.classList.toggle('hidden', voucherVal === '');
        }
        if (badge && badgeText) {
            const hasApplied = Boolean(summary.appliedVoucher);
            badge.classList.toggle('hidden', !hasApplied);
            badge.classList.toggle('inline-flex', hasApplied);
            if (hasApplied) {
                badgeText.textContent = `Đã giảm ${summary.appliedVoucher.hien_thi_giam} (${summary.appliedVoucher.ma_voucher})`;
            }
        }
        const activeCode = (summary.appliedVoucher?.ma_voucher || voucherVal || '').toUpperCase();
        document.querySelectorAll('[data-saved-voucher-pick]').forEach((chip) => {
            const matched = activeCode !== '' && chip.dataset.savedVoucherPick?.toUpperCase() === activeCode;
            chip.className = 'px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer ' + (
                matched
                    ? 'bg-emerald-500/20 text-emerald-300 ring-1 ring-emerald-500/40'
                    : 'bg-[#1B1D27] hover:bg-[#252938] text-slate-200 ring-1 ring-white/[0.08]'
            );
        });
        if (errEl) {
            if (summary.voucherError) {
                errEl.textContent = summary.voucherError;
                errEl.classList.remove('hidden');
            } else {
                errEl.textContent = '';
                errEl.classList.add('hidden');
            }
        }
    }

    let draftSeq = 0;
    let draftAbortCtrl = null;
    let isHoldingSubmit = false;

    async function syncDraft(notifyVoucher = false) {
        const mySeq = ++draftSeq;
        if (draftAbortCtrl) draftAbortCtrl.abort();
        draftAbortCtrl = new AbortController();

        const voucherCode = document.getElementById('summary-voucher-input')?.value || '';
        const redeemPoints = document.getElementById('summary-redeem-checkbox')?.checked || false;
        const data = await window.cgvPostJson(@json(route('booking.draft')), {
            showtime_id: showtimeId,
            seats: selectedSeats,
            combo_quantities: comboQuantities,
            voucher_code: voucherCode,
            redeem_points: redeemPoints,
        }, { signal: draftAbortCtrl.signal });
        if (data?.aborted || mySeq !== draftSeq) return;

        if (data?.closed && data.redirectUrl) {
            window.cgvToast(data.message || 'Suất chiếu đã ngừng nhận đặt vé.', 'error');
            setTimeout(() => { window.location.href = data.redirectUrl; }, 900);
            return;
        }
        if (data?.ok) {
            updateSummaryUi(data.summary);
            if (notifyVoucher) {
                if (data.summary.appliedVoucher) {
                    window.cgvToast(data.summary.voucherMessage || `Đã áp dụng mã ${data.summary.appliedVoucher.ma_voucher}`, 'success');
                } else {
                    window.cgvToast(data.summary.voucherError || 'Mã ưu đãi không hợp lệ hoặc đơn vé chưa đủ điều kiện.', 'warning');
                }
            }
        }
    }

    function refreshSeatClasses(btn, isSelected) {
        const type = btn.dataset.type;
        btn.classList.remove('bg-[#D92D43]','text-white','shadow-md','shadow-[#D92D43]/30','bg-[#2C2419]','text-[#E8C57B]','hover:bg-[#3A2F20]','bg-[#311B27]','text-[#F1A3B8]','hover:bg-[#412333]','bg-[#202330]','text-slate-300','hover:bg-[#2A2E3F]');
        if (isSelected) {
            btn.classList.add('bg-[#D92D43]', 'text-white', 'shadow-md', 'shadow-[#D92D43]/30');
            btn.dataset.seatState = 'selected';
        } else {
            btn.dataset.seatState = 'available';
            if (type === 'VIP') {
                btn.classList.add('bg-[#2C2419]', 'text-[#E8C57B]', 'hover:bg-[#3A2F20]');
            } else if (type === 'Sweetbox') {
                btn.classList.add('bg-[#311B27]', 'text-[#F1A3B8]', 'hover:bg-[#412333]');
            } else {
                btn.classList.add('bg-[#202330]', 'text-slate-300', 'hover:bg-[#2A2E3F]');
            }
        }
    }

    document.querySelectorAll('[data-seat-btn]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (btn.disabled) return;
            const code = btn.dataset.code;
            if (selectedSeats.includes(code)) {
                selectedSeats = selectedSeats.filter(s => s !== code);
                refreshSeatClasses(btn, false);
            } else {
                if (selectedSeats.length >= maxSeats) {
                    window.cgvToast(`Mỗi lần đặt tối đa ${maxSeats} ghế.`, 'warning');
                    return;
                }
                selectedSeats.push(code);
                refreshSeatClasses(btn, true);
            }
            syncDraft();
        });
    });

    document.querySelectorAll('[data-combo-delta]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.comboId;
            const delta = Number(btn.dataset.comboDelta || 0);
            const curr = Number(comboQuantities[id] || 0);
            const next = Math.max(0, Math.min(10, curr + delta));
            comboQuantities[id] = next;
            const el = document.getElementById(`combo-qty-${id}`);
            if (el) el.textContent = String(next);
            syncDraft();
        });
    });

    document.getElementById('skip-combos-btn')?.addEventListener('click', () => {
        Object.keys(comboQuantities).forEach((id) => {
            comboQuantities[id] = 0;
            const el = document.getElementById(`combo-qty-${id}`);
            if (el) el.textContent = '0';
        });
        document.querySelectorAll('[id^="combo-qty-"]').forEach((el) => {
            el.textContent = '0';
        });
        syncDraft();
        window.cgvToast('Đã bỏ qua combo bắp nước.', 'info');
    });

    document.getElementById('summary-apply-voucher')?.addEventListener('click', () => syncDraft(true));
    document.querySelectorAll('[data-saved-voucher-pick]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const inp = document.getElementById('summary-voucher-input');
            if (inp) inp.value = btn.dataset.savedVoucherPick || '';
            syncDraft(true);
        });
    });
    document.getElementById('summary-remove-voucher')?.addEventListener('click', () => {
        const inp = document.getElementById('summary-voucher-input');
        if (inp) inp.value = '';
        syncDraft();
        window.cgvToast('Đã gỡ mã ưu đãi.', 'info');
    });
    document.getElementById('summary-redeem-checkbox')?.addEventListener('change', () => syncDraft());
    const ctaBtn = document.getElementById('summary-cta-btn');
    const ctaDefaultHtml = ctaBtn?.innerHTML || '';
    ctaBtn?.addEventListener('click', async () => {
        if (isHoldingSubmit) return;
        if (selectedSeats.length === 0) {
            window.cgvToast('Vui lòng chọn ít nhất 1 ghế trước khi thanh toán.', 'error');
            return;
        }
        isHoldingSubmit = true;
        ctaBtn.disabled = true;
        ctaBtn.classList.add('opacity-75', 'cursor-wait');
        const labelSpan = ctaBtn.querySelector('span');
        if (labelSpan) labelSpan.textContent = 'Đang giữ ghế...';

        try {
            const voucherCode = document.getElementById('summary-voucher-input')?.value || '';
            const redeemPoints = document.getElementById('summary-redeem-checkbox')?.checked || false;
            const data = await window.cgvPostJson(holdPostUrl, {
                seats: selectedSeats,
                combo_quantities: comboQuantities,
                voucher_code: voucherCode,
                redeem_points: redeemPoints,
            }, { timeoutMs: 25000 });

            if (data?.ok && data.redirectUrl) {
                window.location.href = data.redirectUrl;
                return;
            }

            if (data?.conflict && Array.isArray(data.conflictSeats)) {
                data.conflictSeats.forEach((code) => {
                    const seatBtn = document.querySelector(`[data-seat-btn][data-code="${code}"]`);
                    if (seatBtn) {
                        seatBtn.disabled = true;
                        seatBtn.textContent = '◷';
                        seatBtn.dataset.seatState = 'held';
                        seatBtn.className = 'h-8 rounded-lg text-[10px] font-semibold transition-all flex items-center justify-center bg-[#2B2118] text-[#E6B85C] cursor-not-allowed';
                    }
                });
                selectedSeats = Array.isArray(data.remainingSeats) ? data.remainingSeats : [];
                syncDraft();
                window.cgvToast(data.message || 'Ghế bạn chọn vừa có người giữ.', 'error');
                return;
            }

            window.cgvToast(data?.message || 'Không thể giữ ghế lúc này. Vui lòng thử lại.', 'error');
        } finally {
            isHoldingSubmit = false;
            ctaBtn.disabled = false;
            ctaBtn.classList.remove('opacity-75', 'cursor-wait');
            if (ctaDefaultHtml) ctaBtn.innerHTML = ctaDefaultHtml;
        }
    });
</script>
@endpush
