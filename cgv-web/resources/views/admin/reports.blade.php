@extends('layouts.workspace', ['mode' => 'admin'])

@section('title', 'Báo cáo & đối soát — CGV Management')

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#141620]">Nắm số liệu. Ra quyết định.</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Đối soát thực tế từ CSDL · {{ $cinemaFilter === 'ALL' ? 'Tất cả rạp' : $cinemaFilter }} · {{ $shiftFilter }} · {{ $channelFilter === 'ALL' ? 'Mọi kênh bán' : $channelFilter }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('admin.reports', ['cinema' => $cinemaFilter, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'shift' => $shiftFilter, 'channel' => $channelFilter, 'pending_q' => $pendingQuery ?? '']) }}" class="h-9 px-4 rounded-lg bg-white hover:bg-slate-50 shadow-xs text-xs font-semibold inline-flex items-center">
                Làm mới đối soát
            </a>
            <a href="{{ route('admin.reports.export', ['cinema' => $cinemaFilter, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'shift' => $shiftFilter, 'channel' => $channelFilter]) }}" class="h-9 px-4 rounded-lg bg-white hover:bg-slate-50 shadow-xs text-xs font-semibold inline-flex items-center">
                Xuất CSV / Excel
                <x-icon name="download" class="size-3.5 ml-1.5" />
            </a>
            <button type="button" onclick="window.print(); window.cgvToast('Đang tạo bản in PDF báo cáo...', 'success')" class="h-9 px-4 rounded-lg bg-white hover:bg-slate-50 shadow-xs text-xs font-semibold inline-flex items-center cursor-pointer">
                Xuất PDF
                <x-icon name="download" class="size-3.5 ml-1.5" />
            </button>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.reports') }}" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-2.5">
        <select name="cinema" class="h-10 px-3 bg-white rounded-xl text-xs shadow-xs outline-none cursor-pointer">
            <option value="ALL" @selected($cinemaFilter === 'ALL')>Tất cả rạp</option>
            @foreach ($cinemas ?? [] as $rap)
                <option value="{{ $rap->ten_rap }}" @selected($cinemaFilter === $rap->ten_rap || $cinemaFilter === $rap->ma_rap)>{{ $rap->ten_rap }}</option>
            @endforeach
        </select>
        <input type="date" name="date_from" value="{{ $dateFrom }}" class="h-10 px-3 bg-white rounded-xl text-xs shadow-xs outline-none" />
        <input type="date" name="date_to" value="{{ $dateTo }}" class="h-10 px-3 bg-white rounded-xl text-xs shadow-xs outline-none" />
        <select name="shift" class="h-10 px-3 bg-white rounded-xl text-xs shadow-xs outline-none cursor-pointer">
            <option value="Tất cả các ca" @selected($shiftFilter === 'Tất cả các ca')>Tất cả các ca</option>
            <option value="Ca sáng" @selected($shiftFilter === 'Ca sáng')>Ca sáng (&lt; 14:00)</option>
            <option value="Ca tối" @selected($shiftFilter === 'Ca tối')>Ca tối (≥ 14:00)</option>
        </select>
        <select name="channel" class="h-10 px-3 bg-white rounded-xl text-xs shadow-xs outline-none cursor-pointer">
            <option value="ALL" @selected($channelFilter === 'ALL')>Tất cả kênh bán</option>
            <option value="Trực tuyến" @selected($channelFilter === 'Trực tuyến')>Trực tuyến (Online)</option>
            <option value="Quầy" @selected($channelFilter === 'Quầy')>Tại quầy (POS)</option>
        </select>
        <button type="submit" class="h-10 px-4 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">
            Lọc báo cáo
        </button>
    </form>

    {{-- 4 KPI Cards từ CSDL thực --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl bg-white p-5 space-y-1 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-[11px] text-slate-400">Doanh thu thuần (Gross − Hoàn)</p>
            <p id="report-net-revenue" class="text-2xl font-extrabold text-[#141620] tabular-nums">{{ \App\Support\CgvFormat::vnd($kpis['netRevenue']) }}</p>
            <p class="text-[11px] text-slate-400">Thu gộp {{ \App\Support\CgvFormat::vnd($kpis['grossRevenue']) }}</p>
        </div>
        <div class="rounded-2xl bg-white p-5 space-y-1 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-[11px] text-slate-400">Tổng số vé đã bán</p>
            <p class="text-2xl font-extrabold text-[#141620] tabular-nums">{{ number_format($kpis['ticketsSold'], 0, ',', '.') }} vé</p>
            <p class="text-[11px] text-slate-400">Online {{ $kpis['onlineCount'] }} đơn · Quầy {{ $kpis['posCount'] }} đơn</p>
        </div>
        <div class="rounded-2xl bg-white p-5 space-y-1 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-[11px] text-slate-400">Online vs Quầy (POS)</p>
            <p class="text-sm font-extrabold text-[#141620] tabular-nums">Online: {{ \App\Support\CgvFormat::vnd($kpis['onlineRevenue']) }}</p>
            <p class="text-sm font-extrabold text-[#1F7A47] tabular-nums">Quầy: {{ \App\Support\CgvFormat::vnd($kpis['posRevenue']) }}</p>
        </div>
        <div class="rounded-2xl bg-white p-5 space-y-1 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-[11px] text-slate-400">Hoàn tiền &amp; Lấp đầy</p>
            <p class="text-xl font-extrabold text-[#C6283B] tabular-nums">-{{ \App\Support\CgvFormat::vnd($kpis['refundTotal']) }}</p>
            <p class="text-[11px] text-slate-400">
                {{ $kpis['refundCount'] }} lượt hoàn · {{ str_replace('.', ',', number_format($kpis['avgOccupancy'], 1)) }}% lấp đầy
            </p>
            @if (($kpis['pendingRefundCount'] ?? 0) > 0)
                <p class="text-[11px] font-bold text-amber-700 pt-0.5">
                    ⚠ {{ $kpis['pendingRefundCount'] }} đơn Cần hoàn tiền ({{ \App\Support\CgvFormat::vnd($kpis['pendingRefundTotal'] ?? 0) }})
                </p>
            @endif
        </div>
    </div>

    {{-- Charts Row --}}
    <div class="grid grid-cols-1 lg:grid-cols-[1.35fr_0.95fr] gap-5 items-stretch">
        <div class="rounded-2xl bg-white p-5 flex flex-col justify-between gap-5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-[#141620]">Doanh thu theo phim &amp; F&amp;B</h2>
                <span class="text-[11px] text-slate-400">Nghìn đồng</span>
            </div>

            @php $maxChart = max(1, collect($chartBars)->max('value') ?? 1); @endphp
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 sm:gap-6 items-end auto-rows-[130px] sm:auto-rows-auto sm:h-[210px] pt-6 px-2">
                @foreach ($chartBars as $bar)
                    @php $heightPct = max(8, round(($bar['value'] / $maxChart) * 100)); @endphp
                    <div class="flex flex-col items-center justify-end h-full gap-2 group">
                        <span class="text-xs font-bold text-[#141620] tabular-nums">{{ $bar['value'] }}</span>
                        <div style="height: {{ $heightPct }}%" class="w-full max-w-[78px] rounded-xl transition-opacity group-hover:opacity-90 {{ $bar['color'] }}"></div>
                        <span class="text-[11px] text-slate-500 text-center truncate w-full">{{ $bar['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="rounded-2xl bg-white p-5 space-y-5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <h2 class="text-base font-bold text-[#141620]">Lấp đầy theo phòng</h2>
            <div class="space-y-4">
                @foreach ($roomOccupancy as $rm)
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-bold text-[#141620]">{{ $rm['name'] }}</span>
                            <span class="font-extrabold tabular-nums {{ $rm['highlight'] ? 'text-[#D92D43]' : 'text-[#141620]' }}">
                                {{ str_replace('.', ',', number_format($rm['percent'], 1)) }}%
                            </span>
                        </div>
                        <div class="h-2 w-full rounded-full bg-[#F2F4F8] overflow-hidden">
                            <div class="h-full rounded-full {{ $rm['highlight'] ? 'bg-[#D92D43]' : 'bg-[#A9B2C6]' }}" style="width: {{ $rm['percent'] }}%"></div>
                        </div>
                        <p class="text-[11px] text-slate-400">{{ $rm['detail'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Reconciliation Row --}}
    <div class="grid grid-cols-1 lg:grid-cols-[1.35fr_0.95fr] gap-5 items-start">
        <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-bold text-[#141620]">Đối soát doanh thu ca</h2>
                <span class="rounded-full bg-[#FFF4E4] px-3 py-1 text-[10px] font-bold text-[#A86512]">
                    {{ $reconciliations->where('trang_thai', '!=', 'Đã phê duyệt')->count() }} ca cần kiểm tra
                </span>
            </div>

            <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[540px]">
                <thead>
                    <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                        <th class="py-2 px-3 font-medium">Ca / Mã BB</th>
                        <th class="py-2 px-3 font-medium">Nhân viên</th>
                        <th class="py-2 px-3 font-medium">Hệ thống</th>
                        <th class="py-2 px-3 font-medium">Thực tế</th>
                        <th class="py-2 px-3 font-medium text-right">Lệch</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($reconciliations as $rec)
                        @php
                            $neg = $rec->chenh_lech < 0;
                            $sel = $selectedRecon && $rec->ma_bb === $selectedRecon->ma_bb;
                        @endphp
                        <tr onclick="window.location='{{ route('admin.reports', ['bb' => $rec->ma_bb, 'cinema' => $cinemaFilter, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'shift' => $shiftFilter, 'channel' => $channelFilter, 'pending_q' => $pendingQuery ?? '', 'oq' => $orderQuery ?? '', 'ostatus' => $orderStatus ?? 'ALL']) }}'" class="cursor-pointer {{ $neg ? 'bg-[#FFF1F3]' : ($sel ? 'bg-[#F8F9FC]' : 'hover:bg-slate-50') }}">
                            <td class="py-2.5 px-3 text-xs font-medium text-[#141620]">{{ str_contains($rec->ca_lam_viec, 'tối') ? 'Tối' : 'Sáng' }} · {{ $rec->ma_bb }}</td>
                            <td class="py-2.5 px-3 text-xs text-slate-600">{{ $rec->nhanVienLap?->ho_ten ?? $rec->ma_nv }}</td>
                            <td class="py-2.5 px-3 text-xs font-semibold tabular-nums">{{ \App\Support\CgvFormat::vnd($rec->doanh_thu_he_thong) }}</td>
                            <td class="py-2.5 px-3 text-xs font-semibold tabular-nums">{{ \App\Support\CgvFormat::vnd($rec->tien_mat_thuc_te) }}</td>
                            <td class="py-2.5 px-3 text-xs font-bold text-right tabular-nums {{ (int) $rec->chenh_lech === 0 ? 'text-[#1F7A47]' : 'text-[#C6283B]' }}">
                                {{ \App\Support\CgvFormat::vnd($rec->chenh_lech) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="space-y-1.5 pt-2 text-xs">
                <div class="flex justify-between text-slate-500">
                    <span>Doanh thu vé (quầy + online)</span>
                    <span class="font-bold text-[#141620]">{{ \App\Support\CgvFormat::vnd($kpis['ticketRevenue']) }}</span>
                </div>
                <div class="flex justify-between text-slate-500">
                    <span>Doanh thu F&amp;B trong bộ lọc</span>
                    <span class="font-bold text-[#141620]">{{ \App\Support\CgvFormat::vnd($kpis['comboRevenue']) }}</span>
                </div>
            </div>
        </div>

        @if ($selectedRecon)
        <form method="POST" action="{{ route('admin.reports.approve') }}" class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            @csrf
            <input type="hidden" name="ma_bb" value="{{ $selectedRecon->ma_bb }}" />
            <div class="space-y-2">
                <h2 class="text-base font-bold text-[#141620]">{{ $selectedRecon->ca_lam_viec }}</h2>
                @php
                    $stBadge = $selectedRecon->trang_thai === 'Đã phê duyệt'
                        ? 'bg-[#EAF5EE] text-[#1F7A47]'
                        : ($selectedRecon->chenh_lech < 0 ? 'bg-[#FFF1F3] text-[#C6283B]' : 'bg-[#FFF4E4] text-[#A86512]');
                @endphp
                <span class="inline-flex rounded-full px-3 py-1 text-[10px] font-bold {{ $stBadge }}">
                    {{ $selectedRecon->trang_thai }}
                </span>
            </div>

            <div class="space-y-2 text-xs py-2">
                <div class="flex justify-between">
                    <span class="text-slate-500">Tổng thu thực tế</span>
                    <span class="font-extrabold text-[#141620] tabular-nums">{{ \App\Support\CgvFormat::vnd($selectedRecon->tien_mat_thuc_te) }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Chênh lệch</span>
                    <span class="font-bold tabular-nums {{ (int) $selectedRecon->chenh_lech === 0 ? 'text-[#141620]' : 'text-[#C6283B]' }}">
                        {{ \App\Support\CgvFormat::vnd($selectedRecon->chenh_lech) }}
                    </span>
                </div>
            </div>

            <p class="text-xs text-slate-500 leading-relaxed">
                {{ (int) $selectedRecon->chenh_lech === 0
                    ? 'Không phát sinh chênh lệch. Số liệu ca đã khớp với hệ thống.'
                    : 'Phát hiện chênh lệch tiền mặt. Vui lòng kiểm tra biên bản thu ngân trước khi duyệt.' }}
            </p>

            <div class="space-y-1">
                <label class="text-[11px] text-slate-500 block">Giải trình chênh lệch</label>
                <input name="recon_note" value="{{ $selectedRecon->ghi_chu ?? 'Không phát sinh chênh lệch' }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
            </div>

            <div class="space-y-2.5">
                <button type="submit" class="w-full h-11 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs cursor-pointer">
                    {{ $selectedRecon->trang_thai === 'Đã phê duyệt' ? 'Đã chốt kết quả ✓' : 'Chốt kết quả đối soát' }}
                </button>
                <button type="submit" class="w-full h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] font-semibold text-xs cursor-pointer">
                    Quản lý duyệt báo cáo
                </button>
                <p class="text-[11px] text-slate-400">Dành cho quản lý rạp</p>
            </div>
        </form>
        @endif
    </div>

    {{-- Tra cứu đơn chờ thanh toán / chờ đối soát cổng + Chi tiết giao dịch thực tế (VH04) --}}
    <div class="grid grid-cols-1 lg:grid-cols-[1.45fr_1fr] gap-5 items-start">
        <div id="report-transactions-table" class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-bold text-[#141620]">Chi tiết giao dịch &amp; đơn hàng ({{ $transactions->count() }} đơn)</h2>
                <form method="GET" action="{{ route('admin.reports') }}" class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                    <input type="hidden" name="cinema" value="{{ $cinemaFilter }}" />
                    <input type="hidden" name="date_from" value="{{ $dateFrom }}" />
                    <input type="hidden" name="date_to" value="{{ $dateTo }}" />
                    <input type="hidden" name="shift" value="{{ $shiftFilter }}" />
                    <input type="hidden" name="channel" value="{{ $channelFilter }}" />
                    <input type="hidden" name="pending_q" value="{{ $pendingQuery ?? '' }}" />
                    <input name="oq" value="{{ $orderQuery ?? '' }}" placeholder="Tìm mã đơn / mã vé..." class="h-9 w-full sm:w-44 min-w-0 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    <select name="ostatus" onchange="this.form.submit()" class="h-9 w-full sm:w-auto px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        <option value="ALL" {{ ($orderStatus ?? 'ALL') === 'ALL' ? 'selected' : '' }}>Tất cả trạng thái</option>
                        <option value="Sắp chiếu" {{ ($orderStatus ?? '') === 'Sắp chiếu' ? 'selected' : '' }}>Sắp chiếu</option>
                        <option value="Đã sử dụng" {{ ($orderStatus ?? '') === 'Đã sử dụng' ? 'selected' : '' }}>Đã sử dụng</option>
                        <option value="Hoàn tiền" {{ in_array($orderStatus ?? '', ['Hoàn tiền', 'Đã hoàn vé'], true) ? 'selected' : '' }}>Hoàn tiền</option>
                        <option value="Hoàn tiền một phần" {{ ($orderStatus ?? '') === 'Hoàn tiền một phần' ? 'selected' : '' }}>Hoàn tiền một phần</option>
                        <option value="Cần hoàn tiền" {{ ($orderStatus ?? '') === 'Cần hoàn tiền' ? 'selected' : '' }}>Cần hoàn tiền (Thanh toán trễ)</option>
                    </select>
                </form>
            </div>
            <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[640px]">
                <thead>
                    <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                        <th class="py-2 px-3 font-medium">Mã đơn / Vé</th>
                        <th class="py-2 px-3 font-medium">Phim / Kênh / Rạp</th>
                        <th class="py-2 px-3 font-medium">Khách / Ghế</th>
                        <th class="py-2 px-3 font-medium">Phương thức</th>
                        <th class="py-2 px-3 font-medium text-right">Thực thu / Hoàn</th>
                        <th class="py-2 px-3 font-medium text-right">Trạng thái</th>
                        <th class="py-2 px-3 font-medium text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($transactions->take(25) as $tx)
                        @php
                            $isFullRef = $tx->isFullyRefunded();
                            $isPartRef = $tx->isPartiallyRefunded();
                            $isNeedsRef = $tx->needsRefund();
                            $statusColor = match (true) {
                                $isNeedsRef => 'text-amber-700',
                                $isFullRef => 'text-rose-600',
                                $isPartRef => 'text-sky-700',
                                default => 'text-[#1F7A47]',
                            };
                        @endphp
                        <tr>
                            <td class="py-2.5 px-3 text-xs font-bold text-[#141620]">
                                {{ $tx->ma_don }}
                                @if ($tx->ma_ve_hien_thi)
                                    <span class="block text-[11px] font-normal text-slate-400">{{ $tx->ma_ve_hien_thi }}</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-xs text-slate-600">
                                {{ $tx->suatChieu?->phim?->ten_phim ?? 'Đơn F&B' }}
                                <span class="block text-[11px] text-slate-400">{{ $tx->kenh_ban }} · {{ $tx->suatChieu?->phongChieu?->rapChieu?->ten_rap ?? 'CGV Hùng Vương Plaza' }}</span>
                            </td>
                            <td class="py-2.5 px-3 text-xs text-slate-600">
                                {{ $tx->ten_nguoi_giu ?? 'Khách lẻ' }}
                                <span class="block text-[11px] text-slate-400">{{ $tx->ghe_tom_tat ?: $tx->combo_tom_tat }}</span>
                                @if (! empty($tx->ghe_da_hoan))
                                    <span class="block text-[10px] font-semibold text-[#C6283B]">Đã hoàn ghế: {{ $tx->ghe_da_hoan }}</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-xs text-slate-600">{{ $tx->phuong_thuc }}</td>
                            <td class="py-2.5 px-3 text-xs font-bold text-right tabular-nums {{ ($isFullRef || $isNeedsRef) ? 'text-[#C6283B]' : 'text-[#141620]' }}">
                                @if ($isNeedsRef)
                                    Cần hoàn {{ \App\Support\CgvFormat::vnd($tx->so_tien_can_hoan ?: $tx->tong_thanh_toan) }}
                                @elseif ($isFullRef)
                                    -{{ \App\Support\CgvFormat::vnd($tx->so_tien_da_hoan ?: $tx->tong_thanh_toan) }}
                                @elseif ($isPartRef)
                                    {{ \App\Support\CgvFormat::vnd($tx->tong_thanh_toan) }}
                                    <span class="block text-[10px] font-semibold text-[#C6283B]">Đã hoàn -{{ \App\Support\CgvFormat::vnd($tx->so_tien_da_hoan) }}</span>
                                @else
                                    {{ \App\Support\CgvFormat::vnd($tx->tong_thanh_toan) }}
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-[11px] font-semibold text-right {{ $statusColor }}">{{ $tx->display_status }}</td>
                            <td class="py-2.5 px-3 text-right">
                                @if ($isNeedsRef)
                                    <a href="{{ route('ops.refund', ['q' => $tx->ma_don]) }}" class="h-8 px-3 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 text-[11px] font-semibold inline-flex items-center">
                                        Xử lý hoàn
                                    </a>
                                @elseif (($tx->display_status === 'Sắp chiếu' || $isPartRef) && (int) $tx->tong_tien_ve > 0)
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="{{ route('ops.refund', ['q' => $tx->ma_don]) }}" class="h-8 px-2.5 rounded-lg bg-[#F2F4F8] hover:bg-slate-200 text-[#141620] text-[11px] font-semibold inline-flex items-center">
                                            Từng vé
                                        </a>
                                        @if (! $isPartRef)
                                            <form method="POST" action="{{ route('admin.reports.refund') }}">
                                                @csrf
                                                <input type="hidden" name="ticket_code" value="{{ $tx->ma_ve_hien_thi ?: $tx->ma_don }}" />
                                                <button type="submit" class="h-8 px-3 rounded-lg bg-[#FFF1F3] hover:bg-[#ffe1e6] text-[#C6283B] text-[11px] font-semibold cursor-pointer">
                                                    Hoàn đơn
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-[11px] text-slate-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-6 text-center text-xs text-slate-400">Không tìm thấy giao dịch phù hợp.</td></tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>

        <div id="pending-order-lookup" class="rounded-2xl bg-white p-5 space-y-3 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <h2 class="text-base font-bold text-[#141620]">Tra mã đơn chờ thanh toán / đối soát cổng</h2>
            <form method="GET" action="{{ route('admin.reports') }}" class="flex flex-col sm:flex-row gap-2">
                <input type="hidden" name="cinema" value="{{ $cinemaFilter }}" />
                <input type="hidden" name="shift" value="{{ $shiftFilter }}" />
                <input type="hidden" name="channel" value="{{ $channelFilter }}" />
                <input name="pending_q" value="{{ $pendingQuery ?? '' }}" placeholder="Nhập mã đơn (DH...) hoặc mã tra cứu cổng..." class="flex-1 min-w-0 h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                <button type="submit" class="h-9 px-3.5 shrink-0 rounded-lg bg-[#141620] text-white text-xs font-semibold cursor-pointer">Tra cứu</button>
            </form>
            <div class="divide-y divide-slate-100 max-h-[260px] overflow-y-auto text-xs">
                @forelse ($pendingOrders ?? [] as $po)
                    <div class="py-2.5 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="font-bold text-[#141620]">{{ $po->ma_don }} · {{ $po->ten_nguoi_giu }}</p>
                            <p class="text-[11px] text-slate-500">
                                Cổng: {{ $po->ma_tra_cuu_cong ?: 'Chưa tạo' }} · Ghế: {{ $po->ghe_tom_tat ?: '—' }}
                            </p>
                        </div>
                        <div class="text-right shrink-0 space-y-1">
                            <p class="font-bold text-[#141620]">{{ \App\Support\CgvFormat::vnd($po->needsRefund() ? ($po->so_tien_can_hoan ?: $po->tong_thanh_toan) : $po->tong_thanh_toan) }}</p>
                            <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold {{ $po->needsRefund() ? 'bg-[#FFF1F3] text-[#C6283B]' : 'bg-amber-100 text-amber-800' }}">{{ $po->trang_thai }}</span>
                            @if ($po->needsRefund())
                                <a href="{{ route('ops.refund', ['q' => $po->ma_don]) }}" class="block text-[10px] font-bold text-[#D92D43] hover:underline">Hoàn tiền →</a>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-slate-400 py-3">Không có đơn chờ phù hợp từ khóa.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
        <h2 class="text-base font-bold text-[#141620]">Doanh thu &amp; tỷ lệ lấp đầy theo phòng chiếu</h2>
        <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[540px]">
            <thead>
                <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                    <th class="py-2.5 px-3 font-medium">Phòng chiếu</th>
                    <th class="py-2.5 px-3 font-medium">Số suất</th>
                    <th class="py-2.5 px-3 font-medium">Vé bán ra</th>
                    <th class="py-2.5 px-3 font-medium">Lấp đầy (%)</th>
                    <th class="py-2.5 px-3 font-medium text-right">Doanh thu</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($roomOccupancy as $rm)
                    <tr>
                        <td class="py-2.5 px-3 text-xs font-medium text-[#141620]">{{ $rm['name'] }}</td>
                        <td class="py-2.5 px-3 text-xs text-slate-600">{{ $rm['shows'] }}</td>
                        <td class="py-2.5 px-3 text-xs text-slate-600 tabular-nums">{{ $rm['sold'] }}</td>
                        <td class="py-2.5 px-3 text-xs text-slate-600">{{ str_replace('.', ',', number_format($rm['percent'], 1)) }}%</td>
                        <td class="py-2.5 px-3 text-xs font-semibold text-right tabular-nums">{{ $rm['revenue'] }}</td>
                    </tr>
                @endforeach
                <tr class="bg-[#F8F9FC]">
                    <td class="py-2.5 px-3 text-xs font-bold text-[#141620]">Tổng cộng (theo bộ lọc)</td>
                    <td class="py-2.5 px-3 text-xs font-bold text-[#141620]">{{ $kpis['showtimeCount'] }} suất</td>
                    <td class="py-2.5 px-3 text-xs font-bold text-[#141620] tabular-nums">{{ $kpis['ticketsSold'] }}</td>
                    <td class="py-2.5 px-3 text-xs font-bold text-[#141620]">{{ str_replace('.', ',', number_format($kpis['avgOccupancy'], 1)) }}%</td>
                    <td class="py-2.5 px-3 text-xs font-extrabold text-right text-[#141620] tabular-nums">{{ \App\Support\CgvFormat::vnd($kpis['netRevenue']) }}</td>
                </tr>
            </tbody>
        </table>
        </div>
    </div>
</div>
@endsection
