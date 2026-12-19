@extends('layouts.customer')

@section('title', 'Vé của tôi — CGV Cinemas')

@php
    $memberShort = collect(explode(' ', $customer->ho_ten))->slice(-2)->implode(' ');
    $tier = $card?->hang_the ?? 'Member';
    $spend = (int) ($card?->tong_chi_tieu_nam ?? 0);
    $goldMin = (int) ($siteSettings['goldThreshold'] ?? 4000000);
    $vipMin = (int) ($siteSettings['vipThreshold'] ?? ($card?->nguong_vip ?? 10000000));
    $threshold = in_array($tier, ['Member', 'U22'], true) ? $goldMin : $vipMin;
    $nextTierLabel = in_array($tier, ['Member', 'U22'], true) ? 'Gold' : 'VIP';
    $vipPercent = min(100, (int) round(($spend / max(1, $threshold)) * 100));
    $remainingVip = max(0, $threshold - $spend);
@endphp

@section('content')
<div class="space-y-6">
    <div class="space-y-2">
        <span class="inline-flex rounded-full bg-[#1B1D27] px-3 py-1 text-[10px] font-bold tracking-[0.12em] text-slate-300 uppercase">
            CGV MEMBERSHIP
        </span>
        <h1 class="text-2xl sm:text-[32px] font-bold tracking-tight text-white">Mọi trải nghiệm, trong tay bạn.</h1>
        <p class="text-xs text-slate-400">Chào {{ $memberShort }}, suất chiếu tiếp theo đang chờ bạn.</p>
    </div>

    {{-- Top Grid: Ticket Card + Gold Card --}}
    <div class="grid grid-cols-1 lg:grid-cols-[1.55fr_0.95fr] gap-5 items-start">
        <div class="space-y-3">
            <form method="GET" action="{{ route('tickets.index') }}" class="grid grid-cols-1 sm:grid-cols-[1.35fr_0.9fr_auto] gap-3">
                <div class="relative">
                    <input name="q" value="{{ $ticketQuery }}" placeholder="Tìm mã đơn, mã hỗ trợ, phim hoặc rạp..." class="w-full h-10 px-3.5 pr-9 bg-[#141620] text-white rounded-xl text-xs placeholder:text-slate-500 outline-none" />
                    <button type="submit" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white cursor-pointer">
                        <x-icon name="search" class="size-3.5" />
                    </button>
                </div>
                <select name="status" onchange="this.form.submit()" class="h-10 px-3 bg-[#141620] text-white rounded-xl text-xs outline-none cursor-pointer">
                    <option value="ALL" {{ $statusFilter === 'ALL' ? 'selected' : '' }}>Tất cả trạng thái</option>
                    <option value="UPCOMING" {{ $statusFilter === 'UPCOMING' ? 'selected' : '' }}>Vé sắp chiếu</option>
                    <option value="Sắp chiếu" {{ $statusFilter === 'Sắp chiếu' ? 'selected' : '' }}>Sắp chiếu</option>
                    <option value="Hoàn tiền một phần" {{ $statusFilter === 'Hoàn tiền một phần' ? 'selected' : '' }}>Hoàn tiền một phần</option>
                    <option value="Cần hoàn tiền" {{ $statusFilter === 'Cần hoàn tiền' ? 'selected' : '' }}>Cần hoàn tiền (Thanh toán trễ)</option>
                    <option value="Chờ thanh toán" {{ $statusFilter === 'Chờ thanh toán' ? 'selected' : '' }}>Chờ thanh toán</option>
                    <option value="Chờ xác nhận cổng" {{ $statusFilter === 'Chờ xác nhận cổng' ? 'selected' : '' }}>Chờ xác nhận cổng</option>
                    <option value="Đã sử dụng" {{ $statusFilter === 'Đã sử dụng' ? 'selected' : '' }}>Đã sử dụng</option>
                    <option value="Hoàn tiền" {{ in_array($statusFilter, ['Hoàn tiền', 'Đã hoàn vé', 'Đã hủy'], true) ? 'selected' : '' }}>Hoàn tiền / Đã hủy</option>
                    <option value="Hết hạn" {{ $statusFilter === 'Hết hạn' ? 'selected' : '' }}>Hết hạn giữ ghế</option>
                </select>
                @if ($ticketQuery !== '' || $statusFilter !== 'ALL')
                    <a href="{{ route('tickets.index') }}" class="h-10 px-3.5 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-xs font-semibold text-slate-300 inline-flex items-center justify-center">
                        Xóa lọc
                    </a>
                @endif
            </form>

            @if ($activeTicket)
                @php
                    $suat = $activeTicket->suatChieu;
                    $phim = $suat?->phim;
                    $phong = $suat?->phongChieu;
                    $status = $activeTicket->display_status;
                    $isPendingPayment = $status === 'Chờ thanh toán';
                    $isPendingGateway = $status === 'Chờ xác nhận cổng';
                    $isLateNeedsRefund = $status === 'Cần hoàn tiền';
                    $isNoQr = in_array($status, ['Chờ thanh toán', 'Chờ xác nhận cổng', 'Cần hoàn tiền', 'Đã hủy', 'Hoàn tiền', 'Đã hoàn vé', 'Hết hạn'], true);
                    $seatTickets = $activeTicket->ves->sortBy(fn ($v) => ($v->ghe?->hang_ghe ?? '').str_pad((string) ($v->ghe?->so_thu_tu ?? 0), 2, '0', STR_PAD_LEFT))->values();
                    $qrItems = $seatTickets->map(function ($v, $idx) use ($activeTicket) {
                        $seatCode = trim(($v->ghe?->hang_ghe ?? '').($v->ghe?->so_thu_tu ?? ''));
                        $qrCode = $v->ma_qr ?: (($activeTicket->ma_ve_hien_thi ?? $activeTicket->ma_don).($seatCode !== '' ? '-'.$seatCode : '-'.($idx + 1)));

                        return [
                            'index' => $idx,
                            'seatCode' => $seatCode !== '' ? $seatCode : 'Ghế '.($idx + 1),
                            'qrCode' => $qrCode,
                            'isUsed' => $v->trang_thai === 'Đã sử dụng',
                            'svg' => \App\Support\CgvFormat::qrSvg($qrCode, 116),
                            'zoomSvg' => \App\Support\CgvFormat::qrSvg($qrCode, 200),
                        ];
                    })->values();
                    if ($qrItems->isEmpty() && ! $isNoQr) {
                        $fallbackQr = $activeTicket->ma_ve_hien_thi ?? $activeTicket->ma_don;
                        $qrItems = collect([[
                            'index' => 0,
                            'seatCode' => $activeTicket->ghe_tom_tat ?: 'Đơn vé',
                            'qrCode' => $fallbackQr,
                            'isUsed' => $status === 'Đã sử dụng',
                            'svg' => \App\Support\CgvFormat::qrSvg($fallbackQr, 116),
                            'zoomSvg' => \App\Support\CgvFormat::qrSvg($fallbackQr, 200),
                        ]]);
                    }
                    $activeQrIndex = 0;
                    if ($selectedQr !== '' && $qrItems->isNotEmpty()) {
                        $matchedIdx = $qrItems->search(fn ($item) => strcasecmp($item['qrCode'], $selectedQr) === 0 || strcasecmp($item['seatCode'], $selectedQr) === 0);
                        if ($matchedIdx !== false) {
                            $activeQrIndex = (int) $matchedIdx;
                        }
                    }
                    $activeQrItem = $qrItems->get($activeQrIndex);
                    $badgeTone = match ($status) {
                        'Sắp chiếu' => 'bg-[#EAF5EE] text-[#1F7A47]',
                        'Hoàn tiền một phần' => 'bg-sky-100 text-sky-800',
                        'Chờ thanh toán', 'Cần hoàn tiền' => 'bg-amber-100 text-amber-800',
                        'Chờ xác nhận cổng' => 'bg-sky-100 text-sky-800',
                        'Đã hủy', 'Hoàn tiền', 'Đã hoàn vé', 'Hết hạn' => 'bg-[#FFF1F3] text-[#C6283B]',
                        default => 'bg-slate-100 text-slate-600',
                    };
                @endphp
                <div class="relative rounded-[20px] bg-[#FAF7F2] text-[#141620] p-6 sm:p-7 shadow-xl overflow-hidden space-y-5">
                    <div class="flex flex-col sm:flex-row justify-between gap-6">
                        <div class="space-y-4 flex-1">
                            <span class="inline-flex rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-wider {{ $badgeTone }}">
                                {{ mb_strtoupper($status) }}
                            </span>
                            <div>
                                <h2 class="text-2xl sm:text-[26px] font-extrabold tracking-tight text-[#141620]">
                                    {{ $phim?->ten_phim ?? 'Đơn bắp nước F&B' }}
                                </h2>
                                <p class="text-xs font-semibold text-slate-700 mt-1">{{ $phong?->rapChieu?->ten_rap ?? 'CGV Hùng Vương Plaza' }}</p>
                                <p class="text-xs text-slate-500">
                                    {{ $phong?->ten_phong ?? 'Phòng 03' }} · {{ $suat?->dinh_dang_chieu ?? 'IMAX 2D' }} · {{ $phim?->nhan_do_tuoi ?? 'T16' }}
                                </p>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:gap-4 pt-1">
                                <div>
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                                        {{ $suat?->ngay_chieu?->format('d \\T\\H\\Á\\N\\G m') ?? '30 THÁNG 11' }}
                                    </p>
                                    <p class="text-xl font-extrabold text-[#141620] mt-0.5">{{ $suat?->bat_dau?->format('H:i') ?? '19:45' }}</p>
                                </div>
                                <div>
                                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                                        {{ $activeTicket->hang_ghe_label ?? 'GHẾ VIP' }}
                                    </p>
                                    <p class="text-xl font-extrabold text-[#141620] mt-0.5">{{ $activeTicket->ghe_tom_tat ?: '—' }}</p>
                                    @if (! empty($activeTicket->ghe_da_hoan))
                                        <p class="text-[11px] font-semibold text-[#C6283B] mt-0.5">Ghế đã hoàn: {{ $activeTicket->ghe_da_hoan }}</p>
                                    @endif
                                </div>
                            </div>

                            <div class="pt-3 space-y-1 text-xs">
                                <p class="font-medium text-slate-700">
                                    {{ $activeTicket->combo_tom_tat ?? 'Không kèm combo' }}{{ $activeTicket->ma_fb_hien_thi ? ' · Phiếu F&B '.$activeTicket->ma_fb_hien_thi : '' }}
                                </p>
                                <p class="text-[11px] text-slate-400">
                                    {{ $activeTicket->ma_don }} / Đã thanh toán {{ \App\Support\CgvFormat::vnd($activeTicket->tong_thanh_toan) }}
                                    @if ((int) $activeTicket->so_tien_da_hoan > 0)
                                        · <span class="font-semibold text-[#C6283B]">Đã hoàn {{ \App\Support\CgvFormat::vnd($activeTicket->so_tien_da_hoan) }}</span>
                                    @endif
                                </p>
                                @if ((int) $activeTicket->tong_tien_ve > 0 || (int) $activeTicket->tong_tien_combo > 0 || (int) $activeTicket->tien_giam_gia > 0)
                                    <p class="text-[11px] text-slate-500 tabular-nums">
                                        Vé {{ \App\Support\CgvFormat::vnd($activeTicket->tong_tien_ve) }}
                                        @if ((int) $activeTicket->tong_tien_combo > 0)
                                            · Combo {{ \App\Support\CgvFormat::vnd($activeTicket->tong_tien_combo) }}
                                        @endif
                                        @if ((int) $activeTicket->tien_giam_gia > 0)
                                            · Giảm -{{ \App\Support\CgvFormat::vnd($activeTicket->tien_giam_gia) }}
                                        @endif
                                    </p>
                                @endif
                            </div>
                        </div>

                        <div class="sm:pl-6 flex flex-col items-center justify-center shrink-0 text-center space-y-2 max-w-[230px]">
                            @if ($isNoQr)
                                <div id="ticket-no-qr-notice" class="rounded-xl p-3.5 text-left space-y-2 {{ $isPendingGateway ? 'bg-sky-50 text-sky-900' : (($isPendingPayment || $isLateNeedsRefund) ? 'bg-amber-50 text-amber-900' : 'bg-rose-50 text-rose-900') }}">
                                    <p class="text-[11px] font-extrabold uppercase tracking-wider">
                                        {{ $isPendingPayment ? 'Chờ thanh toán · Chưa có QR' : ($isPendingGateway ? 'Chờ đối soát cổng · Chưa có QR' : ($isLateNeedsRefund ? 'Thanh toán trễ · Chờ hoàn tiền' : $status.' · Không có QR')) }}
                                    </p>
                                    <p class="text-[11px] leading-relaxed">
                                        @if ($isPendingPayment)
                                            Chưa xuất QR vì đơn đang chờ thanh toán (giữ tới {{ $activeTicket->han_giu_cho?->format('H:i') ?? 'hết hạn' }}).
                                        @elseif ($isPendingGateway)
                                            Chưa có QR vì đang chờ đối soát cổng ({{ $activeTicket->ma_tra_cuu_cong ?? 'Đang đối soát' }}).
                                        @elseif ($isLateNeedsRefund)
                                            Tiền về sau khi quá hạn giữ ghế nên chỗ đã được giải phóng. Số tiền {{ \App\Support\CgvFormat::vnd($activeTicket->so_tien_can_hoan ?: $activeTicket->tong_thanh_toan) }} đang được xử lý hoàn trả ({{ $activeTicket->ma_yeu_cau ?: $activeTicket->ma_don }}).
                                        @else
                                            Đơn «{{ $status }}» không còn mã QR hiệu lực.
                                        @endif
                                    </p>
                                    @if ($isPendingPayment && $activeTicket->ma_suat)
                                        <a href="{{ route('booking.payment', $activeTicket->ma_suat) }}" class="inline-flex h-8 px-3 rounded-lg bg-[#D92D43] hover:bg-[#be2438] text-white text-[11px] font-bold items-center">
                                            Tiếp tục thanh toán
                                        </a>
                                    @elseif ($isPendingGateway)
                                        <a href="{{ route('gateway.result', $activeTicket->ma_don) }}" class="inline-flex h-8 px-3 rounded-lg bg-[#141620] hover:bg-slate-800 text-white text-[11px] font-bold items-center">
                                            Kiểm tra đối soát
                                        </a>
                                    @endif
                                </div>
                            @elseif ($activeQrItem)
                                <div id="active-qr-showcase" class="flex flex-col items-center space-y-1.5">
                                    <div id="active-qr-svg-box" class="rounded-lg bg-white p-2">
                                        {!! $activeQrItem['svg'] !!}
                                    </div>
                                    <p id="active-qr-seat-label" class="text-[11px] font-bold text-[#D92D43]">Ghế {{ $activeQrItem['seatCode'] }}</p>
                                    <p id="active-qr-code-text" class="text-xs font-extrabold tracking-wider text-[#141620]">{{ $activeQrItem['qrCode'] }}</p>
                                    <p class="text-[10px] text-slate-400">Vé điện tử QR</p>
                                </div>
                                @if ($qrItems->count() > 1)
                                    <div id="qr-seat-switcher" class="flex flex-wrap items-center justify-center gap-1 pt-1">
                                        @foreach ($qrItems as $idx => $item)
                                            <a
                                                href="{{ route('tickets.index', ['ticket' => $activeTicket->ma_don, 'q' => $ticketQuery, 'status' => $statusFilter, 'qr' => $item['qrCode']]) }}"
                                                data-qr-switch-index="{{ $idx }}"
                                                onclick="if (window.cgvSelectTicketQr) { event.preventDefault(); window.cgvSelectTicketQr({{ $idx }}); }"
                                                class="px-2.5 py-1 rounded-lg text-[10px] font-bold transition-colors {{ $idx === $activeQrIndex ? 'bg-[#141620] text-white' : 'bg-[#EFECE4] text-slate-700 hover:bg-[#E5E0D5]' }}"
                                            >
                                                Ghế {{ $item['seatCode'] }}
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            @endif
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 sm:gap-3">
                    <button type="button" {{ $isNoQr ? 'disabled' : '' }} onclick="window.print(); window.cgvToast(@js('Đang xuất vé PDF '.($activeTicket->ma_ve_hien_thi ?? $activeTicket->ma_don)), 'success')" class="h-10 rounded-xl bg-[#D92D43] hover:bg-[#be2438] disabled:opacity-45 text-white text-xs font-semibold inline-flex items-center justify-center cursor-pointer">
                        Tải vé PDF
                        <x-icon name="download" class="size-3.5 ml-1.5" />
                    </button>
                    <button type="button" {{ $isNoQr ? 'disabled' : '' }} onclick="window.cgvOpenModal('cgv-qr-zoom-modal')" class="h-10 rounded-xl bg-[#1B1D27] hover:bg-[#242733] disabled:opacity-45 text-white text-xs font-semibold inline-flex items-center justify-center cursor-pointer">
                        <x-icon name="maximize-2" class="size-3.5 mr-1.5" />
                        Phóng to QR
                    </button>
                    <button type="button" onclick="window.cgvOpenModal('cgv-ticket-support-modal')" class="h-10 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-white text-xs font-semibold cursor-pointer">
                        Hỗ trợ &amp; Hoàn vé
                    </button>
                </div>

                @if ($activeTicket->ma_yeu_cau || $activeTicket->yeu_cau_ho_tro)
                    <div id="support-tracking-box" class="rounded-[18px] bg-[#141620] p-4 space-y-1.5 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-bold text-white">Yêu cầu hỗ trợ: <span class="text-[#E6B85C]">{{ $activeTicket->ma_yeu_cau ?? ('HT-'.$activeTicket->ma_don) }}</span></span>
                            <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ ($activeTicket->trang_thai_ho_tro ?? '') === 'Đã hoàn tiền' || ($activeTicket->trang_thai_ho_tro ?? '') === 'Đã giải quyết' ? 'bg-[#1A3326] text-emerald-400' : (($activeTicket->trang_thai_ho_tro ?? '') === 'Từ chối' ? 'bg-[#3A1A22] text-rose-400' : 'bg-amber-500/20 text-amber-300') }}">
                                {{ $activeTicket->trang_thai_ho_tro ?? 'Đang chờ xử lý' }}
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-300">Lý do: {{ $activeTicket->yeu_cau_ho_tro }}</p>
                        @if ($activeTicket->phan_hoi_ho_tro)
                            <p class="text-[11px] text-slate-200">Phản hồi CGV: <strong>{{ $activeTicket->phan_hoi_ho_tro }}</strong></p>
                        @endif
                        @if ((int) $activeTicket->so_tien_da_hoan > 0)
                            <p class="text-[11px] font-bold text-emerald-400">Số tiền đã hoàn: {{ \App\Support\CgvFormat::vnd($activeTicket->so_tien_da_hoan) }}</p>
                        @endif
                    </div>
                @endif
            @else
                <div class="rounded-[20px] bg-[#141620] p-7 text-center space-y-3">
                    <p class="text-sm font-bold text-white">Không tìm thấy vé phù hợp hoặc bạn chưa có vé nào</p>
                    <p class="text-xs text-slate-400">Hãy thử chọn trạng thái Tất cả, xóa từ khóa tìm kiếm hoặc đặt suất chiếu mới.</p>
                    <a href="{{ route('home') }}" class="inline-flex items-center justify-center h-9 px-4 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold">
                        Khám phá phim ngay
                    </a>
                </div>
            @endif
        </div>

        {{-- Gold Card + Progress --}}
        <div class="space-y-4">
            <div class="cgv-gold-card rounded-[20px] p-6 text-[#18140B] shadow-xl flex flex-col justify-between min-h-[188px]">
                <div class="flex items-center justify-between">
                    <span class="text-xl font-extrabold tracking-tight">CGV</span>
                    <span class="text-[11px] font-bold tracking-[0.14em] uppercase opacity-80">{{ strtoupper($tier) }}</span>
                </div>
                <div class="my-3">
                    <p class="text-lg font-bold tracking-tight">{{ $customer->ho_ten }}</p>
                    <p class="text-[11px] font-semibold opacity-75">{{ $card?->ma_the }}</p>
                </div>
                <div class="flex items-baseline justify-between">
                    <span class="text-3xl font-extrabold tracking-tight tabular-nums">{{ number_format((int) ($card?->diem_tich_luy ?? 0), 0, ',', '.') }}</span>
                    <span class="text-[10px] font-bold tracking-[0.12em] uppercase opacity-80">ĐIỂM TÍCH LŨY</span>
                </div>
            </div>

            <div class="rounded-[18px] bg-[#141620] p-5 space-y-3">
                <h3 class="text-sm font-bold text-white">{{ $nextTierLabel }} đang ở rất gần</h3>
                <p class="text-[11px] text-slate-400">Chi tiêu năm 2026</p>
                <p class="text-sm font-bold text-white tabular-nums">
                    {{ number_format($spend, 0, ',', '.') }} / {{ number_format($threshold, 0, ',', '.') }} đ
                </p>
                <div class="h-2 w-full rounded-full bg-[#242733] overflow-hidden">
                    <div class="h-full rounded-full bg-[#D4A853]" style="width: {{ $vipPercent }}%"></div>
                </div>
                <p class="text-[11px] text-slate-400">
                    @if ($tier === 'VIP')
                        Bạn đã đạt hạng thành viên cao nhất (VIP).
                    @else
                        Còn {{ \App\Support\CgvFormat::vnd($remainingVip) }} để lên hạng {{ $nextTierLabel }}.
                    @endif
                </p>
            </div>
        </div>
    </div>

    {{-- Bottom Row: LS01 Chia Vé sắp chiếu & Lịch sử --}}
    <div class="grid grid-cols-1 lg:grid-cols-[1.55fr_0.95fr] gap-5 items-start">
        <div class="space-y-4">
            @php
                $ticketSections = [
                    [
                        'id' => 'tickets-upcoming-list',
                        'title' => 'Vé sắp chiếu & Đơn đang xử lý',
                        'empty' => 'Không có vé sắp chiếu hoặc đơn đang chờ thanh toán phù hợp bộ lọc.',
                        'items' => $upcomingTickets ?? $tickets->filter(fn ($item) => in_array($item->display_status, ['Sắp chiếu', 'Chờ thanh toán', 'Chờ xác nhận cổng'], true)),
                    ],
                    [
                        'id' => 'tickets-history-list',
                        'title' => 'Lịch sử đặt vé',
                        'empty' => 'Chưa có vé nào trong lịch sử đã sử dụng hoặc đã hủy.',
                        'items' => $historyTickets ?? $tickets->filter(fn ($item) => in_array($item->display_status, ['Đã sử dụng', 'Đã hủy', 'Đã hoàn vé', 'Hết hạn'], true)),
                    ],
                ];
            @endphp

            @foreach ($ticketSections as $section)
                <div id="{{ $section['id'] }}" class="rounded-[18px] bg-[#141620] p-5 space-y-3.5">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-base font-bold text-white">{{ $section['title'] }}</h3>
                        <span class="text-[11px] font-semibold text-slate-400">{{ $section['items']->count() }} đơn</span>
                    </div>

                    @if ($section['items']->isEmpty())
                        <p class="text-xs text-slate-500 py-2">{{ $section['empty'] }}</p>
                    @else
                        <div class="divide-y divide-white/[0.05]">
                            @foreach ($section['items'] as $t)
                                @php
                                    $selected = $activeTicket && $t->ma_don === $activeTicket->ma_don;
                                    $st = $t->display_status;
                                    $suatT = $t->suatChieu;
                                    $rapT = $suatT?->phongChieu?->rapChieu?->ten_rap ?? 'CGV Cinemas';
                                    $seatCount = $t->ves->count() ?: ($t->ghe_tom_tat ? count(array_filter(explode(',', $t->ghe_tom_tat))) : 0);
                                    $seatLabel = $seatCount > 0 ? "{$seatCount} ghế ({$t->ghe_tom_tat})" : 'Đơn F&B';
                                    $stBadgeClass = match ($st) {
                                        'Sắp chiếu' => 'bg-[#1A3326] text-emerald-400',
                                        'Hoàn tiền một phần' => 'bg-sky-500/20 text-sky-300',
                                        'Chờ thanh toán', 'Cần hoàn tiền' => 'bg-amber-500/20 text-amber-300',
                                        'Chờ xác nhận cổng' => 'bg-sky-500/20 text-sky-300',
                                        'Đã hủy', 'Hoàn tiền', 'Đã hoàn vé', 'Hết hạn' => 'bg-[#3A1A22] text-rose-400',
                                        default => 'bg-[#242733] text-slate-300',
                                    };
                                    $stBadgeText = match ($st) {
                                        'Chờ thanh toán' => 'Chờ thanh toán · Chưa có QR',
                                        'Chờ xác nhận cổng' => 'Chờ đối soát cổng · Chưa có QR',
                                        default => $st,
                                    };
                                @endphp
                                <a href="{{ route('tickets.index', ['ticket' => $t->ma_don, 'q' => $ticketQuery, 'status' => $statusFilter]) }}" class="w-full text-left px-3 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 transition-colors rounded-lg {{ $selected ? 'bg-white/[0.06]' : 'hover:bg-white/[0.03]' }}">
                                    <div class="space-y-1 min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <p class="text-sm font-bold text-white truncate">{{ $suatT?->phim?->ten_phim ?? 'Đơn F&B' }}</p>
                                            <span class="text-[11px] text-slate-400">{{ $t->ma_don }}</span>
                                        </div>
                                        <p class="text-[11px] text-slate-300 truncate">
                                            {{ $rapT }} · {{ $suatT?->ngay_chieu?->format('d/m/Y') ?? '—' }} · {{ $suatT?->bat_dau?->format('H:i') ?? '—' }} · {{ $seatLabel }}
                                        </p>
                                        @if ($t->ma_yeu_cau)
                                            <p class="text-[11px] text-amber-300">
                                                Hỗ trợ {{ $t->ma_yeu_cau }} · {{ $t->trang_thai_ho_tro ?? 'Đang chờ xử lý' }}
                                                @if ((int) $t->so_tien_da_hoan > 0)
                                                    · Hoàn {{ \App\Support\CgvFormat::vnd($t->so_tien_da_hoan) }}
                                                @endif
                                            </p>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-3 shrink-0">
                                        <span class="text-xs font-bold text-white tabular-nums">{{ \App\Support\CgvFormat::vnd($t->tong_thanh_toan) }}</span>
                                        <span class="rounded-full px-3 py-1 text-[10px] font-bold text-center {{ $stBadgeClass }}">
                                            {{ $stBadgeText }}
                                        </span>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach

            <div id="payment-history-list" class="rounded-[18px] bg-[#141620] p-5 space-y-3.5">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-base font-bold text-white">Lịch sử thanh toán</h3>
                    <span class="text-[11px] font-semibold text-slate-400">{{ ($paymentTransactions ?? collect())->count() }} giao dịch</span>
                </div>

                @if (($paymentTransactions ?? collect())->isEmpty())
                    <p class="text-xs text-slate-500 py-2">Chưa có giao dịch thanh toán hoặc hoàn tiền nào.</p>
                @else
                    <div class="divide-y divide-white/[0.05]">
                        @foreach ($paymentTransactions as $tx)
                            @php
                                $txOrder = $tx->donHang;
                                $txMovie = $txOrder?->suatChieu?->phim?->ten_phim ?? ($txOrder ? 'Đơn F&B' : 'Giao dịch');
                                $isRefund = str_contains(mb_strtolower((string) $tx->loai_giao_dich), 'hoàn') || (int) $tx->so_tien < 0;
                                $txStatusClass = match ($tx->trang_thai) {
                                    'Thành công' => $isRefund ? 'bg-sky-500/20 text-sky-300' : 'bg-[#1A3326] text-emerald-400',
                                    'Đang chờ đối soát', 'Chờ xử lý' => 'bg-amber-500/20 text-amber-300',
                                    default => 'bg-[#3A1A22] text-rose-400',
                                };
                                $txAmountAbs = abs((int) $tx->so_tien);
                                $txAmountLabel = ($isRefund ? '-' : '').\App\Support\CgvFormat::vnd($txAmountAbs);
                                $txTimeLabel = $tx->thoi_gian ? \Carbon\Carbon::parse($tx->thoi_gian)->format('d/m/Y · H:i') : '—';
                            @endphp
                            <div class="px-3 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="space-y-1 min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-bold text-white truncate">{{ $tx->loai_giao_dich }} · {{ $txMovie }}</span>
                                        <a href="{{ route('tickets.index', ['ticket' => $tx->ma_don, 'q' => $ticketQuery, 'status' => $statusFilter]) }}" class="text-[11px] font-semibold text-[#E6B85C] hover:underline">{{ $tx->ma_don }}</a>
                                    </div>
                                    <p class="text-[11px] text-slate-300 truncate">
                                        {{ $tx->phuong_thuc }} · Mã GD {{ $tx->ma_giao_dich }}{{ $tx->so_ghe ? ' · Ghế '.$tx->so_ghe : '' }}{{ $tx->ma_tham_chieu ? ' · Ref '.$tx->ma_tham_chieu : '' }} · {{ $txTimeLabel }}
                                    </p>
                                    @if (! empty($tx->ly_do))
                                        <p class="text-[11px] text-slate-400 truncate">{{ $tx->ly_do }}</p>
                                    @endif
                                </div>
                                <div class="flex items-center gap-3 shrink-0">
                                    <span class="text-xs font-bold tabular-nums {{ $isRefund ? 'text-sky-300' : 'text-white' }}">{{ $txAmountLabel }}</span>
                                    <span class="rounded-full px-3 py-1 text-[10px] font-bold text-center {{ $txStatusClass }}">
                                        {{ $tx->trang_thai }}
                                    </span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="rounded-[18px] bg-[#141620] p-5 space-y-4">
            <h3 class="text-base font-bold text-white">Hoạt động điểm gần đây</h3>
            <div class="space-y-3 text-xs max-h-56 overflow-y-auto pr-1">
                @foreach ($pointActivities->take(10) as $act)
                    <div class="flex items-start justify-between pb-2.5 last:pb-0">
                        <div>
                            <p class="text-slate-300">{{ $act->ngay_giao_dich }} · {{ $act->tieu_de }}</p>
                            <p class="text-[10px] text-slate-500 mt-0.5">Hết hạn: {{ $act->het_han ?? '—' }}</p>
                        </div>
                        <span class="font-bold tabular-nums {{ $act->diem_thay_doi > 0 ? 'text-emerald-400' : 'text-slate-400' }}">
                            {{ $act->diem_thay_doi > 0 ? '+'.$act->diem_thay_doi : $act->diem_thay_doi }} điểm
                        </span>
                    </div>
                @endforeach
            </div>

            @if (! empty($customer->pending_email))
                <button type="button" onclick="window.cgvOpenModal('cgv-member-profile-modal')" class="w-full rounded-xl bg-amber-500/12 px-3.5 py-2.5 text-left text-[11px] text-amber-300 hover:bg-amber-500/18 transition-colors cursor-pointer">
                    Email mới chờ xác thực: <strong>{{ $customer->pending_email }}</strong> · Nhập mã OTP →
                </button>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-xs">
                <a href="{{ route('promotions.index') }}" class="inline-flex items-center gap-1 font-semibold text-[#D92D43] hover:underline">
                    Đổi điểm tại Ưu đãi
                    <x-icon name="arrow-right" class="size-3" />
                </a>
                <button type="button" onclick="window.cgvOpenModal('cgv-member-profile-modal')" class="inline-flex items-center gap-1 text-slate-400 hover:text-white cursor-pointer">
                    Cập nhật hồ sơ
                    <x-icon name="arrow-right" class="size-3" />
                </button>
            </div>
        </div>
    </div>
</div>

@if ($activeTicket)
<div id="cgv-ticket-support-modal" data-cgv-modal class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-black/70 backdrop-blur-[2px]">
    <div data-cgv-backdrop class="absolute inset-0"></div>
    <div class="relative z-10 w-full max-w-md max-h-[90vh] overflow-y-auto rounded-2xl bg-[#141620] text-white p-6 shadow-2xl space-y-4">
        <div id="ticket-support-policy" class="flex items-start justify-between gap-2">
            <div>
                <h3 class="text-base font-bold">Hỗ trợ &amp; Hoàn vé ({{ $activeTicket->ma_don }})</h3>
                <p class="text-[11px] text-slate-400 mt-0.5">Hoàn vé miễn phí trước giờ chiếu tối thiểu {{ $minRefundHours ?? 2 }} giờ khi chưa qua cổng soát QR.</p>
            </div>
            <button type="button" onclick="window.cgvCloseModal('cgv-ticket-support-modal')" class="text-slate-400 hover:text-white px-1 cursor-pointer" aria-label="Đóng">✕</button>
        </div>

        <div class="rounded-xl bg-[#1B1D27] p-3.5 space-y-2 text-xs">
            <div class="flex items-center justify-between gap-2">
                <span class="font-semibold text-white">Email xác nhận vé</span>
                <span class="text-[11px] {{ $activeTicket->email_gui_trang_thai === 'Đã gửi' ? 'text-emerald-400' : 'text-rose-400' }}">{{ $activeTicket->email_gui_trang_thai ?? 'Chưa gửi' }}</span>
            </div>
            <p class="text-[11px] text-slate-400">
                {{ $activeTicket->email_nhan_ve ?? $customer->email }}
                @if ($activeTicket->email_gui_luc)
                    · {{ \Carbon\Carbon::parse($activeTicket->email_gui_luc)->format('d/m/Y H:i') }}
                @endif
            </p>
            @if ($activeTicket->email_gui_trang_thai === 'Gửi lỗi' && $activeTicket->email_gui_loi)
                <p class="text-[11px] text-rose-300 break-words">{{ $activeTicket->email_gui_loi }}</p>
            @endif
            @if ($activeTicket->hasActiveTicketsStatus())
                <form method="POST" action="{{ route('tickets.resend_email', $activeTicket->ma_don) }}" class="space-y-2 pt-1">
                    @csrf
                    <div class="flex flex-col sm:flex-row gap-2">
                        <input
                            type="email"
                            name="recipient_email"
                            value="{{ $activeTicket->email_nhan_ve ?? $customer->email }}"
                            placeholder="Email nhận vé..."
                            class="flex-1 h-8 px-2.5 rounded-lg bg-[#141620] text-white text-[11px] outline-none"
                        />
                        <button type="submit" class="h-8 px-3 rounded-lg bg-[#242733] hover:bg-[#2f3344] text-white text-[11px] font-semibold cursor-pointer shrink-0">
                            Gửi lại email xác nhận
                        </button>
                    </div>
                </form>
            @endif
        </div>

        @if (! $activeTicket->ma_yeu_cau && ! $activeTicket->yeu_cau_ho_tro && in_array($activeTicket->trang_thai, ['Đã thanh toán', 'Hoàn tiền một phần', 'Cần hoàn tiền', 'Chờ cổng thanh toán', 'Chờ thanh toán'], true))
            <form method="POST" action="{{ route('tickets.support', $activeTicket->ma_don) }}" class="space-y-2.5 text-xs">
                @csrf
                <label class="text-[11px] text-slate-400 block">Gửi yêu cầu hỗ trợ / hoàn vé</label>
                <select name="support_reason" required class="w-full h-9 px-3 rounded-lg bg-[#1B1D27] text-white outline-none">
                    @foreach ($supportReasons ?? ['Hủy vé và hoàn tiền trước giờ chiếu', 'Bị trừ tiền nhưng chưa nhận được vé', 'Chưa nhận được email xác nhận vé', 'Sự cố ghế / phòng chiếu / lịch chiếu', 'Khác'] as $reasonOpt)
                        <option value="{{ $reasonOpt }}">{{ $reasonOpt }}</option>
                    @endforeach
                </select>
                <input name="support_note" placeholder="Mô tả chi tiết (không bắt buộc)..." class="w-full h-9 px-3 rounded-lg bg-[#1B1D27] text-white outline-none" />
                <button type="submit" class="w-full h-9 rounded-lg bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold cursor-pointer">
                    Gửi yêu cầu hỗ trợ
                </button>
            </form>
        @endif
    </div>
</div>
@endif

@if ($activeTicket && ! ($isNoQr ?? false) && ! empty($activeQrItem))
<div id="cgv-qr-zoom-modal" data-cgv-modal class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-black/70 backdrop-blur-[2px]">
    <div data-cgv-backdrop class="absolute inset-0"></div>
    <div class="relative z-10 w-full max-w-sm max-h-[90vh] overflow-y-auto rounded-2xl bg-[#141620] text-white p-6 text-center shadow-2xl space-y-3">
        <button type="button" onclick="window.cgvCloseModal('cgv-qr-zoom-modal')" class="absolute top-4 right-4 text-slate-400 hover:text-white px-1 cursor-pointer" aria-label="Đóng">✕</button>
        <div>
            <h3 class="text-base font-bold">{{ $activeTicket->suatChieu?->phim?->ten_phim ?? 'Đơn bắp nước F&B' }}</h3>
            <p class="text-slate-400 text-xs mt-1">Đưa mã QR này cho nhân viên soát vé tại {{ $activeTicket->suatChieu?->phongChieu?->ten_phong ?? 'Phòng 03' }}</p>
        </div>
        <div class="mx-auto rounded-2xl bg-white p-6 inline-flex flex-col items-center gap-2">
            <div id="zoom-qr-svg-box">{!! $activeQrItem['zoomSvg'] !!}</div>
            <span id="zoom-qr-seat-label" class="text-xs font-bold text-[#D92D43]">Ghế {{ $activeQrItem['seatCode'] }}</span>
            <span id="zoom-qr-code-text" class="text-sm font-extrabold text-[#141620]">{{ $activeQrItem['qrCode'] }}</span>
        </div>
        @if (($qrItems ?? collect())->count() > 1)
            <div class="flex items-center justify-center gap-2">
                @foreach ($qrItems as $idx => $item)
                    <button type="button" data-zoom-qr-switch="{{ $idx }}" onclick="window.cgvSelectTicketQr && window.cgvSelectTicketQr({{ $idx }})" class="px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer {{ $idx === $activeQrIndex ? 'bg-[#D92D43] text-white' : 'bg-[#1B1D27] text-slate-300 hover:text-white' }}">
                        Ghế {{ $item['seatCode'] }}
                    </button>
                @endforeach
            </div>
        @endif
    </div>
</div>
<script>
    (function () {
        const qrItems = @json($qrItems->values());
        window.cgvSelectTicketQr = function (index) {
            const item = qrItems[index];
            if (!item) return;

            const svgBox = document.getElementById('active-qr-svg-box');
            const seatLabel = document.getElementById('active-qr-seat-label');
            const codeText = document.getElementById('active-qr-code-text');
            if (svgBox) svgBox.innerHTML = item.svg;
            if (seatLabel) seatLabel.textContent = 'Ghế ' + item.seatCode;
            if (codeText) codeText.textContent = item.qrCode;

            const zoomSvg = document.getElementById('zoom-qr-svg-box');
            const zoomSeat = document.getElementById('zoom-qr-seat-label');
            const zoomCode = document.getElementById('zoom-qr-code-text');
            if (zoomSvg) zoomSvg.innerHTML = item.zoomSvg;
            if (zoomSeat) zoomSeat.textContent = 'Ghế ' + item.seatCode;
            if (zoomCode) zoomCode.textContent = item.qrCode;

            document.querySelectorAll('[data-qr-switch-index]').forEach((el) => {
                const isBtn = el.tagName === 'A';
                const active = Number(el.getAttribute('data-qr-switch-index')) === index;
                if (isBtn) {
                    el.className = 'px-2.5 py-1 rounded-lg text-[10px] font-bold transition-colors ' +
                        (active ? 'bg-[#141620] text-white' : 'bg-[#EFECE4] text-slate-700 hover:bg-[#E5E0D5]');
                } else {
                    el.className = 'rounded-xl p-3 flex items-center gap-3 cursor-pointer transition-colors ' +
                        (active ? 'bg-white shadow-sm ring-1 ring-[#D92D43]/40' : 'bg-[#F3EFE6] hover:bg-white');
                }
            });

            document.querySelectorAll('[data-zoom-qr-switch]').forEach((el) => {
                const active = Number(el.getAttribute('data-zoom-qr-switch')) === index;
                el.className = 'px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer ' +
                    (active ? 'bg-[#D92D43] text-white' : 'bg-[#1B1D27] text-slate-300 hover:text-white');
            });
        };
    })();
</script>
@endif
@endsection

@push('scripts')
<script>
    document.getElementById('tickets-points-select')?.addEventListener('change', (e) => {
        const btn = document.getElementById('tickets-redeem-btn');
        if (btn) btn.textContent = e.target.value === '1000' ? 'Đổi 1.000 điểm' : 'Đổi 500 điểm';
    });
</script>
@endpush
