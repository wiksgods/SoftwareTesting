@extends('layouts.customer')

@section('title', 'Thanh toán an toàn — CGV Cinemas')

@php
    $methods = array_values(array_filter([
        ($siteSettings['payPayosEnabled'] ?? true) ? 'VietQR / Ngân hàng (payOS)' : null,
        ($siteSettings['payWalletEnabled'] ?? true) ? 'MoMo / ZaloPay' : null,
        ($siteSettings['payCardEnabled'] ?? true) ? 'ATM / Visa / Mastercard' : null,
    ]));
    if (empty($methods)) {
        $methods = ['VietQR / Ngân hàng (payOS)'];
    }
    $activeMethod = in_array($draft['paymentMethod'] ?? '', $methods, true) ? $draft['paymentMethod'] : $methods[0];
    $isFreeOrder = (int) ($summary['totalPayable'] ?? 0) <= 0;
    $payosOk = ! $isFreeOrder && ! empty($payos['ok']) && ! empty($payos['data']);
    $payosData = $payosOk ? $payos['data'] : [];
    $isCardMethod = ! $isFreeOrder && $activeMethod === 'ATM / Visa / Mastercard';
    $ctaText = $isFreeOrder ? 'Xác nhận xuất vé (0 đ)' : ($isCardMethod ? 'Thanh toán qua cổng thử nghiệm' : 'Kiểm tra giao dịch');
    $ctaAction = $isCardMethod ? route('booking.gateway', $showtime->ma_suat) : null;
    $movie = $showtime->phim;
    $room = $showtime->phongChieu;
    $cinema = $room?->rapChieu;
    $deliveryEmail = $holdOrder->email_nhan_ve ?? $customer?->email ?? $currentMember?->email;
@endphp

@section('content')
<div class="space-y-6">
    <x-booking-steps-header
        title="Xác nhận đơn & Thanh toán"
        :initialSeconds="$remainingSeconds ?? 600"
        :currentStep="3"
        :expiresAt="$holdExpiresAtIso ?? null"
        :hasHold="true"
        :expiredRedirectUrl="route('booking.seats', $showtime->ma_suat)"
    />

    @if (!($siteSettings['onlineBookingEnabled'] ?? true))
        <div class="rounded-2xl bg-amber-500/15 px-5 py-3 text-xs text-amber-200 font-medium">
            Thanh toán trực tuyến đang tạm đóng theo cấu hình quản trị. Vui lòng hoàn tất giao dịch trực tiếp tại quầy rạp.
        </div>
    @endif

    @if (! empty($holdOrder?->ly_do_cong))
        <div id="gateway-cancel-banner" role="status" class="rounded-2xl bg-amber-500/12 px-4 py-3 text-xs text-amber-200 flex flex-wrap items-center justify-between gap-2">
            <span>{{ $holdOrder->ly_do_cong }}</span>
            <span class="font-bold text-white">Đơn {{ $holdOrder->ma_don }} · Tiếp tục chọn phương thức bên dưới</span>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-[1.6fr_0.9fr] gap-6 items-start">
        <div class="space-y-4">
            <form id="payment-complete-form" method="POST" action="{{ route('booking.complete', $showtime->ma_suat) }}" class="rounded-[18px] bg-[#141620] p-5 sm:p-6 space-y-5">
                @csrf
                <input type="hidden" name="from_payment_page" value="1" />
                <input type="hidden" name="payment_method" id="payment-method-input" value="{{ $activeMethod }}" />
                <input type="hidden" name="seats" value="{{ implode(',', $summary['seats']) }}" />
                <input type="hidden" name="voucher_code" id="payment-voucher-hidden" value="{{ $draft['voucherCode'] ?? '' }}" />
                <input type="hidden" name="redeem_points" id="payment-redeem-hidden" value="{{ !empty($draft['redeemPoints']) ? '1' : '0' }}" />
                <input type="hidden" name="payos_order_code" id="payos-order-code-input" value="{{ $payosData['orderCode'] ?? '' }}" />

                <div id="checkout-review-card" class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="text-base font-bold text-white">Chọn cách thanh toán</h2>
                    <span class="text-[11px] text-slate-400">
                        Đơn <strong class="text-white">{{ $holdOrder->ma_don ?? 'Đang tạo' }}</strong> · Ghế {{ implode(', ', $summary['seats']) }}@if ($deliveryEmail) · {{ $deliveryEmail }} @endif
                    </span>
                </div>

                {{-- Method Pills --}}
                <div id="payment-methods-wrap" class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 {{ $isFreeOrder ? 'hidden' : '' }}">
                    @foreach ($methods as $method)
                        @php $selected = $activeMethod === $method; @endphp
                        <button type="button" data-pay-method="{{ $method }}" class="h-10 rounded-full px-4 text-xs font-semibold flex items-center gap-2 transition-colors cursor-pointer {{ $selected ? 'bg-[#D92D43] text-white' : 'bg-[#1B1D27] text-slate-300' }}">
                            <span data-pay-dot class="size-2.5 rounded-full shrink-0 {{ $selected ? 'bg-white' : 'bg-transparent' }}"></span>
                            <span class="truncate">{{ $method }}</span>
                        </button>
                    @endforeach
                </div>

                {{-- Free 0 VND Order Panel --}}
                <div id="payment-free-area" class="pt-2 {{ $isFreeOrder ? '' : 'hidden' }}">
                    <div class="rounded-2xl bg-emerald-500/15 border border-emerald-500/35 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="space-y-1.5">
                            <p class="inline-flex items-center gap-2 text-sm font-bold text-emerald-300">
                                <x-icon name="check" class="size-4" />
                                Đơn hàng miễn phí (0 đ) — Không cần quét mã VietQR
                            </p>
                            <p class="text-xs text-slate-300 leading-relaxed">
                                Mã ưu đãi / điểm thưởng đã thanh toán 100% giá trị đơn hàng. Bấm <strong>Xác nhận xuất vé (0 đ)</strong> để nhận mã vé QR ngay lập tức.
                            </p>
                        </div>
                        <button type="submit" class="h-10 px-5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shrink-0 cursor-pointer">
                            Xác nhận xuất vé (0 đ) →
                        </button>
                    </div>
                </div>

                {{-- Card Panel --}}
                @if ($siteSettings['payCardEnabled'] ?? true)
                <div id="payment-card-area" class="pt-4 space-y-4 {{ (! $isFreeOrder && $activeMethod === 'ATM / Visa / Mastercard') ? '' : 'hidden' }}">
                    <h3 class="text-sm font-bold text-white">Thông tin thẻ thanh toán</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <label class="text-xs text-slate-400 block">Số thẻ</label>
                            <input type="text" placeholder="4214 •••• •••• 8819" class="w-full h-10 px-3 rounded-lg bg-[#1B1D27] text-white text-xs placeholder:text-slate-500 outline-none" />
                        </div>
                        <div class="space-y-1.5">
                            <label class="text-xs text-slate-400 block">Tên chủ thẻ</label>
                            <input type="text" placeholder="NGUYEN VAN A" class="w-full h-10 px-3 rounded-lg bg-[#1B1D27] text-white text-xs placeholder:text-slate-500 outline-none" />
                        </div>
                    </div>
                </div>
                @endif

                {{-- PayOS VietQR Panel --}}
                <div id="payment-qr-area" class="pt-4 flex flex-col sm:flex-row items-center gap-6 {{ ($isFreeOrder || $activeMethod === 'ATM / Visa / Mastercard') ? 'hidden' : '' }}">
                    <div class="flex flex-col items-center gap-2 shrink-0">
                        <div id="payos-qr-svg-wrap" class="rounded-xl bg-white p-2.5 w-[176px] h-[176px] flex items-center justify-center [&_svg]:w-full [&_svg]:h-full">
                            @if ($payosOk && ! empty($payosData['qrSvg']))
                                {!! $payosData['qrSvg'] !!}
                            @elseif (! $isFreeOrder && ! empty($payos['configured']))
                                <div class="text-center px-3 space-y-1.5">
                                    <div class="mx-auto size-5 rounded-full border-2 border-slate-300 border-t-[#D92D43] animate-spin"></div>
                                    <p class="text-[11px] font-semibold text-slate-600 leading-relaxed">Đang kết nối payOS để lấy mã VietQR...</p>
                                </div>
                            @else
                                <div class="text-center px-3 text-[11px] font-semibold text-slate-500 leading-relaxed">
                                    {{ $payos['message'] ?? 'Chưa tạo được mã VietQR payOS' }}
                                </div>
                            @endif
                        </div>
                        <p id="qr-total-amount" class="text-sm font-extrabold text-white tabular-nums">{{ \App\Support\CgvFormat::vnd($payosData['amount'] ?? $summary['totalPayable']) }}</p>
                        <p id="payos-qr-status-label" class="text-[10px] text-center max-w-[200px] {{ $payosOk ? 'text-emerald-400 font-semibold' : 'text-amber-400' }}">
                            @if ($payosOk)
                                VietQR payOS · {{ $payosData['bankName'] ?? 'Ngân hàng' }}
                            @else
                                {{ $payos['message'] ?? 'Chưa cấu hình đầy đủ Checksum Key payOS' }}
                            @endif
                        </p>
                    </div>

                    <div class="space-y-3.5 flex-1 w-full">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-base font-bold text-white">Quét VietQR để chuyển khoản</h3>
                            <span class="inline-flex items-center rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-bold text-emerald-300">
                                payOS Bank QR
                            </span>
                        </div>

                        <div class="rounded-xl bg-[#1B1D27] p-3.5 space-y-2 text-xs">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-slate-400">Ngân hàng</span>
                                <span id="payos-bank-name" class="font-semibold text-white">{{ $payosData['bankName'] ?? 'Chưa kích hoạt payOS' }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-slate-400">Số tài khoản</span>
                                <span id="payos-account-number" class="font-bold text-white tabular-nums">{{ $payosData['accountNumber'] ?? '—' }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-slate-400">Chủ tài khoản</span>
                                <span id="payos-account-name" class="font-semibold text-white">{{ $payosData['accountName'] ?? '—' }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-slate-400">Nội dung CK</span>
                                <span id="payos-description" class="font-bold text-[#E6B85C] tabular-nums">{{ $payosData['description'] ?? '—' }}</span>
                            </div>
                        </div>

                        <div class="space-y-2 text-xs text-slate-300">
                            <div class="flex items-center gap-2.5">
                                <span class="size-5 rounded-full bg-[#242733] flex items-center justify-center text-[11px] font-bold text-white shrink-0">1</span>
                                <span id="qr-step1-text">Mở ứng dụng ngân hàng hoặc ví hỗ trợ VietQR ({{ $activeMethod }}).</span>
                            </div>
                            <div class="flex items-center gap-2.5">
                                <span class="size-5 rounded-full bg-[#242733] flex items-center justify-center text-[11px] font-bold text-white shrink-0">2</span>
                                <span>Quét QR và kiểm tra đúng số tiền <span id="qr-step2-amount">{{ \App\Support\CgvFormat::vnd($payosData['amount'] ?? $summary['totalPayable']) }}</span>.</span>
                            </div>
                            <div class="flex items-center gap-2.5">
                                <span class="size-5 rounded-full bg-[#242733] flex items-center justify-center text-[11px] font-bold text-white shrink-0">3</span>
                                <span>Hệ thống tự động đối soát qua payOS và xuất vé trong vài giây.</span>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            <a id="payos-checkout-link" href="{{ $payosData['checkoutUrl'] ?? '#' }}" target="_blank" rel="noopener" class="h-8 px-3 rounded-lg bg-[#242733] hover:bg-[#2f3344] text-[11px] font-semibold text-white inline-flex items-center gap-1.5 {{ ! empty($payosData['checkoutUrl']) ? '' : 'hidden' }}">
                                <x-icon name="arrow-up-right" class="size-3.5" />
                                Mở trang payOS
                            </a>
                            <button type="button" id="payos-refresh-qr-btn" class="h-8 px-3 rounded-lg bg-[#1B1D27] hover:bg-[#242733] text-[11px] font-semibold text-slate-300 inline-flex items-center gap-1.5 cursor-pointer">
                                <x-icon name="refresh-cw" class="size-3" />
                                Tạo lại mã QR
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Waiting Banner & Unified Sandbox Gateway Trigger --}}
                <div id="payment-waiting-bar" class="border-t border-white/[0.06] pt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 {{ $isFreeOrder ? 'hidden' : '' }}">
                    <div class="space-y-1">
                        <p class="inline-flex items-center gap-2 text-xs font-bold text-white">
                            <x-icon name="clock" class="size-3.5 text-[#E6B85C]" />
                            Đang chờ xác nhận giao dịch
                        </p>
                        <p class="text-[11px] text-slate-400 leading-relaxed">
                            Vé được xuất tự động sau khi thanh toán thành công qua VietQR payOS hoặc cổng thanh toán.
                        </p>
                    </div>
                    <button type="submit" formaction="{{ route('booking.gateway', $showtime->ma_suat) }}" class="h-9 px-4 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-[#FF6B7D] text-xs font-semibold shrink-0 cursor-pointer">
                        Trả tiền qua cổng thử nghiệm →
                    </button>
                </div>
            </form>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                <p class="text-[11px] text-slate-500">Suất {{ $showtime->ma_suat }} · Đơn chờ {{ $holdOrder->ma_don ?? '' }}</p>
                <div class="flex flex-wrap items-center gap-2.5">
                    <a href="{{ route('booking.seats', $showtime->ma_suat) }}" class="h-9 px-4 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-xs text-slate-200 inline-flex items-center">
                        <x-icon name="arrow-left" class="size-3.5 mr-1.5" />
                        Quay lại sửa ghế &amp; combo
                    </a>
                    <form method="POST" action="{{ route('booking.release', $showtime->ma_suat) }}">
                        @csrf
                        <button type="submit" class="h-9 px-4 rounded-xl bg-[#1B1D27] hover:bg-rose-500/20 text-xs text-rose-300 cursor-pointer">
                            Hủy giữ ghế
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <x-booking-summary-sidebar
            :showtime="$showtime"
            :summary="$summary"
            :draft="$draft"
            :savedVouchers="$savedVouchers ?? collect()"
            :ctaLabel="$ctaText"
            :ctaIcon="$isFreeOrder ? 'check' : ($isCardMethod ? 'arrow-right' : 'refresh-cw')"
            ctaFormId="payment-complete-form"
            :ctaFormAction="$ctaAction"
            footerNote="Thanh toán thành công được cộng điểm hội viên tự động."
        />
    </div>
</div>
@endsection

@push('scripts')
<script>
    const payosStatusUrlTemplate = @json(route('payos.status', ['orderCode' => '__ORDER__']));
    const payosCreateUrl = @json(route('payos.create'));
    const gatewayStartUrl = @json(route('booking.gateway', $showtime->ma_suat));
    const bookingDraftUrl = @json(route('booking.draft'));
    const currentShowtimeId = @json($showtime->ma_suat);
    const payosConfigured = @json((bool) ($payos['configured'] ?? false));
    let payosReqSeq = 0;
    let payosAbortCtrl = null;
    let payosAutoRetried = false;

    function startPaymentPayosPoll(orderCode) {
        window.cgvStartPayosPoll(
            orderCode,
            payosStatusUrlTemplate,
            (res) => {
                if (res?.latePayment) {
                    window.cgvToast(res.message || 'Thanh toán đến sau khi quá hạn giữ ghế — đang chuyển sang trang hoàn tiền...', 'warning');
                } else {
                    window.cgvToast('Đã nhận chuyển khoản qua payOS! Đang xuất vé...', 'success');
                }
                if (res.redirectUrl) window.location.href = res.redirectUrl;
            },
            (st) => {
                const orderInput = document.getElementById('payos-order-code-input');
                const statusLabel = document.getElementById('payos-qr-status-label');
                if (orderInput) orderInput.value = '';
                if (statusLabel) {
                    statusLabel.textContent = st?.message || 'Mã VietQR đã hết hạn. Bấm "Tạo lại mã QR".';
                    statusLabel.className = 'text-[10px] text-center max-w-[200px] text-amber-400 font-semibold';
                }
                window.cgvToast(st?.message || 'Mã VietQR đã hết hạn. Vui lòng tạo lại mã mới.', 'warning');
            }
        );
    }

    function setPayosQrLoading(loading, labelText = 'Đang kết nối payOS để tạo mã VietQR...') {
        const refreshBtn = document.getElementById('payos-refresh-qr-btn');
        const qrWrap = document.getElementById('payos-qr-svg-wrap');
        const statusLabel = document.getElementById('payos-qr-status-label');

        if (refreshBtn) {
            refreshBtn.disabled = loading;
            refreshBtn.classList.toggle('opacity-60', loading);
        }
        if (loading) {
            if (qrWrap) {
                qrWrap.innerHTML = `<div class="text-center px-3 space-y-1.5"><div class="mx-auto size-5 rounded-full border-2 border-slate-300 border-t-[#D92D43] animate-spin"></div><p class="text-[11px] font-semibold text-slate-600 leading-relaxed">${labelText}</p></div>`;
            }
            if (statusLabel) {
                statusLabel.textContent = 'Đang tạo mã VietQR payOS...';
                statusLabel.className = 'text-[10px] text-center max-w-[200px] text-slate-300';
            }
        }
    }

    function updatePaymentModeForAmount(totalPayable) {
        const isFree = Number(totalPayable || 0) <= 0;
        const activeMethod = document.getElementById('payment-method-input')?.value || '';
        const isCard = activeMethod === 'ATM / Visa / Mastercard';

        document.getElementById('payment-methods-wrap')?.classList.toggle('hidden', isFree);
        document.getElementById('payment-free-area')?.classList.toggle('hidden', !isFree);
        document.getElementById('payment-waiting-bar')?.classList.toggle('hidden', isFree);
        document.getElementById('payment-card-area')?.classList.toggle('hidden', isFree || !isCard);
        document.getElementById('payment-qr-area')?.classList.toggle('hidden', isFree || isCard);

        const ctaLabel = document.getElementById('summary-cta-label');
        const ctaSubmit = document.getElementById('summary-cta-submit');
        if (ctaLabel) {
            ctaLabel.textContent = isFree
                ? 'Xác nhận xuất vé (0 đ)'
                : (isCard ? 'Thanh toán qua cổng thử nghiệm' : 'Kiểm tra giao dịch');
        }
        if (ctaSubmit) {
            if (!isFree && isCard) {
                ctaSubmit.setAttribute('formaction', gatewayStartUrl);
            } else {
                ctaSubmit.removeAttribute('formaction');
            }
        }
    }

    function applyPayosResponse(payos) {
        const orderInput = document.getElementById('payos-order-code-input');
        const qrWrap = document.getElementById('payos-qr-svg-wrap');
        const statusLabel = document.getElementById('payos-qr-status-label');
        const bankEl = document.getElementById('payos-bank-name');
        const accNumEl = document.getElementById('payos-account-number');
        const accNameEl = document.getElementById('payos-account-name');
        const descEl = document.getElementById('payos-description');
        const linkEl = document.getElementById('payos-checkout-link');

        if (payos?.ok && payos.data) {
            const d = payos.data;
            if (orderInput) orderInput.value = String(d.orderCode || '');
            if (qrWrap && d.qrSvg) qrWrap.innerHTML = d.qrSvg;
            if (bankEl) bankEl.textContent = d.bankName || 'Ngân hàng payOS';
            if (accNumEl) accNumEl.textContent = d.accountNumber || '—';
            if (accNameEl) accNameEl.textContent = d.accountName || '—';
            if (descEl) descEl.textContent = d.description || '—';
            if (statusLabel) {
                statusLabel.textContent = `VietQR payOS · ${d.bankName || 'Ngân hàng'}`;
                statusLabel.className = 'text-[10px] text-center max-w-[200px] text-emerald-400 font-semibold';
            }
            if (linkEl && d.checkoutUrl) {
                linkEl.href = d.checkoutUrl;
                linkEl.classList.remove('hidden');
            }
            startPaymentPayosPoll(d.orderCode);
        } else if (payos) {
            if (orderInput) orderInput.value = '';
            window.cgvStopPayosPoll();
            if (qrWrap) {
                qrWrap.innerHTML = '<div class="text-center px-3 text-[11px] font-semibold text-slate-500 leading-relaxed">Chưa nhận được mã VietQR từ payOS. Hãy bấm "Tạo lại mã QR".</div>';
            }
            if (bankEl) bankEl.textContent = '—';
            if (accNumEl) accNumEl.textContent = '—';
            if (accNameEl) accNameEl.textContent = '—';
            if (descEl) descEl.textContent = '—';
            if (statusLabel) {
                statusLabel.textContent = payos.message || 'Chưa tạo được mã VietQR payOS';
                statusLabel.className = 'text-[10px] text-center max-w-[200px] text-amber-400';
            }
            if (linkEl) {
                linkEl.href = '#';
                linkEl.classList.add('hidden');
            }
        }
    }

    async function refreshPayosQr(forceNew = true, showToast = true) {
        const mySeq = ++payosReqSeq;
        if (payosAbortCtrl) payosAbortCtrl.abort();
        payosAbortCtrl = new AbortController();

        setPayosQrLoading(true, 'Đang tạo mã VietQR payOS...');
        try {
            const res = await window.cgvPostJson(payosCreateUrl, {
                flow: 'booking',
                showtime_id: currentShowtimeId,
                force_new: forceNew,
            }, { signal: payosAbortCtrl.signal, timeoutMs: 30000 });
            if (res?.aborted || mySeq !== payosReqSeq) return null;

            applyPayosResponse(res);
            if (showToast) {
                window.cgvToast(res?.ok ? 'Đã tạo mã VietQR payOS.' : (res?.message || 'Chưa tạo được mã QR.'), res?.ok ? 'success' : 'warning');
            }
            return res;
        } finally {
            if (mySeq === payosReqSeq) {
                const refreshBtn = document.getElementById('payos-refresh-qr-btn');
                if (refreshBtn) {
                    refreshBtn.disabled = false;
                    refreshBtn.classList.remove('opacity-60');
                }
            }
        }
    }

    const methodBtns = document.querySelectorAll('[data-pay-method]');
    methodBtns.forEach((btn) => {
        btn.addEventListener('click', async () => {
            const m = btn.dataset.payMethod;
            document.getElementById('payment-method-input').value = m;
            methodBtns.forEach((b) => {
                const active = b.dataset.payMethod === m;
                b.classList.toggle('bg-[#D92D43]', active);
                b.classList.toggle('text-white', active);
                b.classList.toggle('bg-[#1B1D27]', !active);
                b.classList.toggle('text-slate-300', !active);
                const dot = b.querySelector('[data-pay-dot]');
                if (dot) {
                    dot.classList.toggle('bg-white', active);
                    dot.classList.toggle('bg-transparent', !active);
                }
            });

            const isCard = m === 'ATM / Visa / Mastercard';
            const totalText = document.getElementById('summary-total-payable')?.textContent || '0';
            const numericTotal = Number(totalText.replace(/[^\d]/g, '') || 0);
            updatePaymentModeForAmount(numericTotal);

            const step1 = document.getElementById('qr-step1-text');
            if (step1) step1.textContent = `Mở ứng dụng ngân hàng hoặc ví hỗ trợ VietQR (${m}).`;

            const mySeq = ++payosReqSeq;
            if (payosAbortCtrl) payosAbortCtrl.abort();
            payosAbortCtrl = new AbortController();

            if (!isCard && numericTotal > 0 && !document.getElementById('payos-order-code-input')?.value) {
                setPayosQrLoading(true, 'Đang lấy mã VietQR payOS...');
            }

            try {
                const data = await window.cgvPostJson(bookingDraftUrl, {
                    showtime_id: currentShowtimeId,
                    payment_method: m,
                    refresh_payos: !isCard,
                }, { signal: payosAbortCtrl.signal, timeoutMs: 30000 });
                if (data?.aborted || mySeq !== payosReqSeq) return;

                if (isCard) {
                    window.cgvStopPayosPoll();
                    const orderInp = document.getElementById('payos-order-code-input');
                    if (orderInp) orderInp.value = '';
                } else if (data?.payos) {
                    applyPayosResponse(data.payos);
                } else if (!data?.ok && data?.message) {
                    applyPayosResponse({ ok: false, message: data.message });
                    window.cgvToast(data.message, 'warning');
                }
            } finally {
                if (mySeq === payosReqSeq) {
                    const refreshBtn = document.getElementById('payos-refresh-qr-btn');
                    if (refreshBtn) {
                        refreshBtn.disabled = false;
                        refreshBtn.classList.remove('opacity-60');
                    }
                }
            }
        });
    });

    async function syncPaymentDiscount(notify) {
        const voucherCode = document.getElementById('summary-voucher-input')?.value || '';
        const redeemPoints = document.getElementById('summary-redeem-checkbox')?.checked || false;
        document.getElementById('payment-voucher-hidden').value = voucherCode;
        document.getElementById('payment-redeem-hidden').value = redeemPoints ? '1' : '0';

        const mySeq = ++payosReqSeq;
        if (payosAbortCtrl) payosAbortCtrl.abort();
        payosAbortCtrl = new AbortController();

        const activeMethod = document.getElementById('payment-method-input')?.value || '';
        if (activeMethod !== 'ATM / Visa / Mastercard') {
            setPayosQrLoading(true, 'Đang cập nhật số tiền & mã QR...');
        }

        try {
            const data = await window.cgvPostJson(bookingDraftUrl, {
                showtime_id: currentShowtimeId,
                voucher_code: voucherCode,
                redeem_points: redeemPoints,
                refresh_payos: true,
            }, { signal: payosAbortCtrl.signal, timeoutMs: 30000 });
            if (data?.aborted || mySeq !== payosReqSeq) return;

            if (data?.closed && data.redirectUrl) {
                window.cgvToast(data.message || 'Suất chiếu đã ngừng nhận đặt vé.', 'error');
                setTimeout(() => { window.location.href = data.redirectUrl; }, 900);
                return;
            }
            if (data?.ok) {
                const ticketLabel = document.getElementById('summary-ticket-label');
                if (ticketLabel) ticketLabel.textContent = data.summary.unitPriceLabel || `${data.summary.seats.length} vé`;
                document.getElementById('summary-discount').textContent = data.summary.discount > 0 ? '-' + window.cgvFormatVnd(data.summary.discount) : '0 đ';
                document.getElementById('summary-total-payable').textContent = window.cgvFormatVnd(data.summary.totalPayable);
                const revDisc = document.getElementById('review-discount');
                const revTot = document.getElementById('review-total-payable');
                if (revDisc) revDisc.textContent = data.summary.discount > 0 ? '-' + window.cgvFormatVnd(data.summary.discount) : '0 đ';
                if (revTot) revTot.textContent = window.cgvFormatVnd(data.summary.totalPayable);
                const errEl = document.getElementById('summary-voucher-error');
                const badge = document.getElementById('summary-voucher-badge');
                const badgeText = document.getElementById('summary-voucher-text');
                const removeBtn = document.getElementById('summary-remove-voucher');
                if (removeBtn) removeBtn.classList.toggle('hidden', voucherCode.trim() === '');
                if (badge && badgeText) {
                    const hasApplied = Boolean(data.summary.appliedVoucher);
                    badge.classList.toggle('hidden', !hasApplied);
                    badge.classList.toggle('inline-flex', hasApplied);
                    if (hasApplied) {
                        badgeText.textContent = `Đã giảm ${data.summary.appliedVoucher.hien_thi_giam} (${data.summary.appliedVoucher.ma_voucher})`;
                    }
                }
                const activeCode = (data.summary.appliedVoucher?.ma_voucher || voucherCode || '').trim().toUpperCase();
                document.querySelectorAll('[data-saved-voucher-pick]').forEach((chip) => {
                    const matched = activeCode !== '' && chip.dataset.savedVoucherPick?.toUpperCase() === activeCode;
                    chip.className = 'px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer ' + (
                        matched
                            ? 'bg-emerald-500/20 text-emerald-300 ring-1 ring-emerald-500/40'
                            : 'bg-[#1B1D27] hover:bg-[#252938] text-slate-200 ring-1 ring-white/[0.08]'
                    );
                });
                if (errEl) {
                    if (data.summary.voucherError) {
                        errEl.textContent = data.summary.voucherError;
                        errEl.classList.remove('hidden');
                    } else {
                        errEl.textContent = '';
                        errEl.classList.add('hidden');
                    }
                }
                const qrAmt = document.getElementById('qr-total-amount');
                const qrStep2 = document.getElementById('qr-step2-amount');
                if (qrAmt) qrAmt.textContent = window.cgvFormatVnd(data.summary.totalPayable);
                if (qrStep2) qrStep2.textContent = window.cgvFormatVnd(data.summary.totalPayable);
                updatePaymentModeForAmount(data.summary.totalPayable);
                if (data.payos) applyPayosResponse(data.payos);
                if (notify) {
                    window.cgvToast(
                        data.summary.appliedVoucher ? (data.summary.voucherMessage || `Đã áp dụng mã ${data.summary.appliedVoucher.ma_voucher}`) : (data.summary.voucherError || 'Mã ưu đãi chưa đủ điều kiện.'),
                        data.summary.appliedVoucher ? 'success' : 'warning'
                    );
                }
            } else if (data?.message) {
                applyPayosResponse({ ok: false, message: data.message });
                window.cgvToast(data.message, 'warning');
            }
        } finally {
            if (mySeq === payosReqSeq) {
                const refreshBtn = document.getElementById('payos-refresh-qr-btn');
                if (refreshBtn) {
                    refreshBtn.disabled = false;
                    refreshBtn.classList.remove('opacity-60');
                }
            }
        }
    }

    document.getElementById('summary-apply-voucher')?.addEventListener('click', () => syncPaymentDiscount(true));
    document.querySelectorAll('[data-saved-voucher-pick]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const inp = document.getElementById('summary-voucher-input');
            if (inp) inp.value = btn.dataset.savedVoucherPick || '';
            syncPaymentDiscount(true);
        });
    });
    document.getElementById('summary-remove-voucher')?.addEventListener('click', () => {
        const inp = document.getElementById('summary-voucher-input');
        if (inp) inp.value = '';
        syncPaymentDiscount(false);
    });
    document.getElementById('summary-redeem-checkbox')?.addEventListener('change', () => syncPaymentDiscount(false));
    document.getElementById('payos-refresh-qr-btn')?.addEventListener('click', () => refreshPayosQr(true, true));

    document.getElementById('payment-complete-form')?.addEventListener('submit', async (e) => {
        const submitter = e.submitter;
        if (submitter && submitter.getAttribute('formaction')) {
            return;
        }
        const freeHidden = document.getElementById('payment-free-area')?.classList.contains('hidden');
        const activeMethod = document.getElementById('payment-method-input')?.value || '';
        const orderCode = (document.getElementById('payos-order-code-input')?.value || '').trim();
        if (freeHidden && activeMethod !== 'ATM / Visa / Mastercard' && !orderCode) {
            e.preventDefault();
            window.cgvToast('Chưa có mã VietQR payOS hiệu lực, đang tự động tạo lại mã QR...', 'info');
            await refreshPayosQr(true, true);
        }
    });

    @if ($payosOk && ! empty($payosData['orderCode']) && $activeMethod !== 'ATM / Visa / Mastercard')
        document.addEventListener('DOMContentLoaded', () => {
            startPaymentPayosPoll(@json($payosData['orderCode']));
        });
    @elseif (! $isFreeOrder && $activeMethod !== 'ATM / Visa / Mastercard' && ! empty($payos['configured']))
        document.addEventListener('DOMContentLoaded', () => {
            if (!payosAutoRetried && !(document.getElementById('payos-order-code-input')?.value || '').trim()) {
                payosAutoRetried = true;
                refreshPayosQr(true, false);
            }
        });
    @endif
</script>
@endpush
