@extends('layouts.workspace', ['mode' => 'ops'])

@section('title', 'Bàn giao ca — CGV Workspace')

@php
    $isMorning = ! empty($metrics['isMorning']);
    $tb = $metrics['ticketByMethod'] ?? ['cash' => 0, 'qr' => 0, 'card' => 0];
    $cb = $metrics['comboByMethod'] ?? ['cash' => 0, 'qr' => 0, 'card' => 0];
    $rf = $metrics['refundByMethod'] ?? ['cash' => 0, 'qr' => 0, 'card' => 0];
    $methodBreakdownRows = [
        ['group' => 'Tiền vé', 'cash' => $tb['cash'], 'qr' => $tb['qr'], 'card' => $tb['card'], 'total' => $metrics['ticketTotal'] ?? 0, 'bold' => false],
        ['group' => 'Combo bắp nước F&B', 'cash' => $cb['cash'], 'qr' => $cb['qr'], 'card' => $cb['card'], 'total' => $metrics['comboTotal'] ?? 0, 'bold' => false],
        ['group' => 'Hoàn vé tại quầy (-)', 'cash' => -$rf['cash'], 'qr' => -$rf['qr'], 'card' => -$rf['card'], 'total' => -($metrics['refundTotal'] ?? 0), 'bold' => false],
        ['group' => 'Doanh thu thuần thực tế', 'cash' => $tb['cash'] + $cb['cash'] - $rf['cash'], 'qr' => $tb['qr'] + $cb['qr'] - $rf['qr'], 'card' => $tb['card'] + $cb['card'] - $rf['card'], 'total' => $metrics['systemRevenue'] ?? 0, 'bold' => true],
    ];
    $denoms = [
        ['id' => 'cnt-500', 'sub' => 'sub-500', 'name' => 'n500', 'label' => '500.000 đ', 'value' => 500000],
        ['id' => 'cnt-200', 'sub' => 'sub-200', 'name' => 'n200', 'label' => '200.000 đ', 'value' => 200000],
        ['id' => 'cnt-100k', 'sub' => 'sub-100k', 'name' => 'n100', 'label' => '100.000 đ', 'value' => 100000],
        ['id' => 'cnt-100', 'sub' => 'sub-100', 'name' => 'n100_50', 'label' => '50.000 đ', 'value' => 50000],
        ['id' => 'cnt-20', 'sub' => 'sub-20', 'name' => 'n20', 'label' => '20.000 đ', 'value' => 20000],
        ['id' => 'cnt-10', 'sub' => 'sub-10', 'name' => 'n10', 'label' => '10.000 đ', 'value' => 10000],
        ['id' => 'cnt-5', 'sub' => 'sub-5', 'name' => 'n5', 'label' => '5.000 đ', 'value' => 5000],
        ['id' => 'cnt-2', 'sub' => 'sub-2', 'name' => 'n2', 'label' => '2.000 đ', 'value' => 2000],
        ['id' => 'cnt-1', 'sub' => 'sub-1', 'name' => 'n1', 'label' => '1.000 đ', 'value' => 1000],
    ];
    $remCash = max(0, (int) ($metrics['cashExpected'] ?? 0));
    foreach ($denoms as $idx => $d) {
        $cnt = intdiv($remCash, $d['value']);
        $denoms[$idx]['default'] = $cnt;
        $remCash -= $cnt * $d['value'];
    }
    $oddRemainder = $remCash;
@endphp

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#141620]">Bàn giao ca, rõ từng khoản.</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                {{ $isMorning ? "Ca sáng 08:00 – 14:00 · {$staffName}" : "Ca tối 14:00 – 22:00 · {$staffName}" }}
            </p>
        </div>
        <span class="inline-flex items-center gap-1.5 rounded-full bg-[#EAF5EE] px-3 py-1 text-[11px] font-bold text-[#1F7A47]">
            <span class="size-1.5 rounded-full bg-[#1F7A47]"></span>
            {{ $isMorning ? 'Ca sáng đã bàn giao 14:00' : 'Ca đang mở từ 14:00' }}
        </span>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('ops.shift') }}" class="w-full sm:w-auto">
            <select name="shift" onchange="this.form.submit()" class="h-9 w-full sm:w-52 px-3 bg-white rounded-lg text-xs shadow-xs outline-none cursor-pointer">
                <option value="Tất cả ca hôm nay" @selected($shiftSelect === 'Tất cả ca hôm nay')>Tất cả ca hôm nay</option>
                <option value="Ca tối" @selected(str_contains($shiftSelect, 'Ca tối'))>Ca tối (Từ 14:00)</option>
                <option value="Ca sáng" @selected(str_contains($shiftSelect, 'Ca sáng'))>Ca sáng (Trước 14:00)</option>
            </select>
        </form>

        <div class="flex items-center gap-2.5">
            <a href="{{ route('ops.shift', ['shift' => $shiftSelect]) }}" class="h-9 px-4 rounded-lg bg-white hover:bg-slate-50 text-xs font-semibold shadow-xs inline-flex items-center">
                <x-icon name="refresh-cw" class="size-3.5 mr-1.5" />
                Làm mới số liệu
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <div class="rounded-2xl bg-white p-4 space-y-1 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-[11px] text-slate-400">Doanh thu hệ thống</p>
            <p class="text-xl font-extrabold text-[#141620] tabular-nums">{{ \App\Support\CgvFormat::vnd($metrics['systemRevenue']) }}</p>
        </div>
        <div class="rounded-2xl bg-white p-4 space-y-1 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-[11px] text-slate-400">Tiền mặt phải nộp</p>
            <p class="text-xl font-extrabold text-[#141620] tabular-nums">{{ \App\Support\CgvFormat::vnd($metrics['cashExpected']) }}</p>
        </div>
        <div class="rounded-2xl bg-white p-4 space-y-1 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-[11px] text-slate-400">QR / Ví điện tử</p>
            <p class="text-xl font-extrabold text-[#141620] tabular-nums">{{ \App\Support\CgvFormat::vnd($metrics['qrExpected']) }}</p>
        </div>
        <div id="shift-diff-kpi-card" class="rounded-2xl p-4 space-y-1 bg-[#EAF5EE]">
            <p id="shift-diff-kpi-label" class="text-[11px] font-medium text-[#1F7A47]">Chênh lệch</p>
            <p id="shift-diff-kpi-val" class="text-xl font-extrabold tabular-nums text-[#1F7A47]">0 đ</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-[1.4fr_1fr] gap-5 items-start">
        <div class="space-y-3">
            <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <div>
                    <h2 class="text-base font-bold text-[#141620]">Đối chiếu tiền vé, combo và hoàn theo phương thức</h2>
                    <p class="text-[11px] text-slate-400">
                        {{ $metrics['totalTicketsToday'] }} vé ({{ $metrics['posTicketsCount'] }} quầy · {{ $metrics['onlineTicketsCount'] }} online) · {{ $metrics['comboOrdersCount'] }} đơn combo · {{ $metrics['refundCount'] }} lượt hoàn
                    </p>
                </div>

                <div class="overflow-x-auto">
                <table id="shift-method-breakdown" class="w-full min-w-[520px] text-left border-collapse">
                    <thead>
                        <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                            <th class="py-2 px-3 font-medium">Khoản mục</th>
                            <th class="py-2 px-3 font-medium text-right">Tiền mặt</th>
                            <th class="py-2 px-3 font-medium text-right">QR / Ví</th>
                            <th class="py-2 px-3 font-medium text-right">Thẻ POS</th>
                            <th class="py-2 px-3 font-medium text-right">Tổng</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($methodBreakdownRows as $row)
                            <tr>
                                <td class="py-2.5 px-3 text-xs {{ $row['bold'] ? 'font-bold text-[#141620]' : 'text-slate-700' }}">{{ $row['group'] }}</td>
                                <td class="py-2.5 px-3 text-xs text-right tabular-nums {{ $row['cash'] < 0 ? 'text-[#C6283B]' : '' }}">{{ $row['cash'] < 0 ? '-'.\App\Support\CgvFormat::vnd(abs($row['cash'])) : \App\Support\CgvFormat::vnd($row['cash']) }}</td>
                                <td class="py-2.5 px-3 text-xs text-right tabular-nums {{ $row['qr'] < 0 ? 'text-[#C6283B]' : '' }}">{{ $row['qr'] < 0 ? '-'.\App\Support\CgvFormat::vnd(abs($row['qr'])) : \App\Support\CgvFormat::vnd($row['qr']) }}</td>
                                <td class="py-2.5 px-3 text-xs text-right tabular-nums {{ $row['card'] < 0 ? 'text-[#C6283B]' : '' }}">{{ $row['card'] < 0 ? '-'.\App\Support\CgvFormat::vnd(abs($row['card'])) : \App\Support\CgvFormat::vnd($row['card']) }}</td>
                                <td class="py-2.5 px-3 text-xs text-right tabular-nums {{ $row['bold'] ? 'font-extrabold text-[#141620]' : 'font-semibold' }}">
                                    {{ $row['total'] < 0 ? '-'.\App\Support\CgvFormat::vnd(abs($row['total'])) : \App\Support\CgvFormat::vnd($row['total']) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>

                <div class="flex items-center justify-between pt-2 text-xs">
                    <span class="text-slate-500">Quỹ tiền lẻ đầu ca (tiền mặt cộng thêm)</span>
                    <span class="font-bold text-[#141620]">{{ \App\Support\CgvFormat::vnd($metrics['openingCashFloat'] ?? 2000000) }}</span>
                </div>

                <button type="button" onclick="window.cgvOpenModal('cgv-shift-detail-modal')" class="w-full h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] font-semibold text-xs cursor-pointer">
                    Xem chi tiết hóa đơn ca
                </button>
            </div>
        </div>

        <form method="POST" action="{{ route('ops.shift.post') }}" class="space-y-3">
            @csrf
            <input type="hidden" name="shift_select" value="{{ $shiftSelect }}" />
            <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <h2 class="text-base font-bold text-[#141620]">Kiểm đếm tiền mặt</h2>

                <div class="overflow-x-auto">
                <table class="w-full min-w-[300px] text-left border-collapse">
                    <thead>
                        <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                            <th class="py-2 px-3 font-medium">Mệnh giá</th>
                            <th class="py-2 px-3 font-medium">Số tờ</th>
                            <th class="py-2 px-3 font-medium text-right">Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($denoms as $d)
                            <tr>
                                <td class="py-1.5 px-3 text-xs text-slate-700">{{ $d['label'] }}</td>
                                <td class="py-1.5 px-3">
                                    <input id="{{ $d['id'] }}" name="{{ $d['name'] }}" type="number" min="0" value="{{ $d['default'] }}" data-denom="{{ $d['value'] }}" data-sub="{{ $d['sub'] }}" class="shift-denom-input h-7 w-16 text-xs px-2 rounded bg-[#F8F9FC] outline-none" />
                                </td>
                                <td id="{{ $d['sub'] }}" class="py-1.5 px-3 text-xs font-semibold text-right tabular-nums">0 đ</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td class="py-1.5 px-3 text-xs text-slate-700">Tiền lẻ khác (đ)</td>
                            <td class="py-1.5 px-3">
                                <input id="cnt-odd" name="n_odd" type="number" min="0" value="{{ $oddRemainder }}" data-denom="1" data-sub="sub-odd" class="shift-denom-input h-7 w-16 text-xs px-2 rounded bg-[#F8F9FC] outline-none" />
                            </td>
                            <td id="sub-odd" class="py-1.5 px-3 text-xs font-semibold text-right tabular-nums">0 đ</td>
                        </tr>
                    </tbody>
                </table>
                </div>

                <div class="flex items-center justify-between text-xs pt-1">
                    <span class="font-medium text-slate-500">Thực đếm</span>
                    <span id="shift-actual-counted" class="font-extrabold text-[#141620] tabular-nums">28.300.000 đ</span>
                </div>

                <div id="shift-diff-banner" class="rounded-lg px-3 py-1.5 text-[11px] font-bold flex items-center gap-1.5 bg-[#EAF5EE] text-[#1F7A47]">
                    <x-icon name="check" class="size-3.5" />
                    <span id="shift-diff-banner-text">Khớp số liệu hệ thống</span>
                </div>

                <div class="space-y-1.5">
                    <span class="text-[11px] font-medium text-slate-500">Quản lý nhận ca</span>
                    <select name="receiver_manager" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        <option value="Lê Thị Mai">Lê Thị Mai</option>
                        <option value="Phạm Tuấn">Phạm Tuấn</option>
                    </select>
                    <p class="text-[10px] text-slate-400">Mã biên bản: {{ $metrics['maBb'] }}</p>
                </div>

                <div class="space-y-1.5">
                    <span class="text-[11px] font-medium text-slate-500">Giải trình chênh lệch</span>
                    <input name="diff_explanation" value="{{ $metrics['savedNote'] }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>

                <button type="submit" class="w-full h-11 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs inline-flex items-center justify-center cursor-pointer">
                    Chốt ca &amp; gửi kế toán
                    <x-icon name="arrow-right" class="size-3.5 ml-1.5" />
                </button>
            </div>

            <div class="flex justify-end">
                <button type="button" onclick="window.print(); window.cgvToast(@js('Đang tải biên bản giao ca '.$metrics['maBb'].'.pdf'), 'success')" class="inline-flex items-center gap-1 text-xs font-semibold text-slate-600 hover:text-[#141620] cursor-pointer">
                    In biên bản giao ca
                    <x-icon name="download" class="size-3.5" />
                </button>
            </div>
        </form>
    </div>
</div>

<div id="cgv-shift-detail-modal" data-cgv-modal class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-black/45">
    <div data-cgv-backdrop class="absolute inset-0"></div>
    <div class="relative z-10 w-full max-w-md max-h-[90vh] overflow-y-auto rounded-2xl bg-white text-[#141620] p-6 shadow-2xl">
        <div class="flex items-start justify-between">
            <div>
                <h3 class="text-base font-bold">Chi tiết hóa đơn {{ $isMorning ? 'ca sáng' : 'ca tối' }} ({{ $metrics['maBb'] }})</h3>
                <p class="text-xs text-slate-500 mt-0.5">Tổng hợp giao dịch từ {{ $isMorning ? '08:00 đến 14:00' : '14:00 đến 22:00' }}</p>
            </div>
            <button type="button" onclick="window.cgvCloseModal('cgv-shift-detail-modal')" class="text-slate-400 hover:text-slate-700 px-1 cursor-pointer">✕</button>
        </div>
        <div class="space-y-2 text-xs mt-4 max-h-64 overflow-y-auto">
            @forelse ($metrics['shiftOrders'] ?? [] as $so)
                @php
                    $isFullRef = $so->isFullyRefunded();
                    $isPartRef = $so->isPartiallyRefunded();
                    $isNeedsRef = $so->needsRefund();
                    $statusSuffix = $isPartRef ? ' · Hoàn 1 phần' : ($isNeedsRef ? ' · Cần hoàn tiền' : '');
                @endphp
                <div class="flex justify-between p-2.5 rounded-lg bg-[#F8F9FC]">
                    <span>{{ $so->ma_don }} ({{ $so->kenh_ban }} · {{ $so->phuong_thuc }}{{ $statusSuffix }})</span>
                    <span class="font-bold {{ ($isFullRef || $isNeedsRef) ? 'text-[#C6283B]' : '' }}">
                        @if ($isNeedsRef)
                            Cần hoàn {{ \App\Support\CgvFormat::vnd($so->so_tien_can_hoan ?: $so->tong_thanh_toan) }}
                        @elseif ($isFullRef)
                            -{{ \App\Support\CgvFormat::vnd($so->so_tien_da_hoan ?: $so->tong_thanh_toan) }}
                        @elseif ($isPartRef)
                            {{ \App\Support\CgvFormat::vnd($so->tong_thanh_toan) }} (-{{ \App\Support\CgvFormat::vnd($so->so_tien_da_hoan) }})
                        @else
                            {{ \App\Support\CgvFormat::vnd($so->tong_thanh_toan) }}
                        @endif
                    </span>
                </div>
            @empty
                <p class="text-slate-400">Chưa có giao dịch trong ca này.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const expectedCash = {{ (int) $metrics['cashExpected'] }};
    const formatShiftVnd = (n) => (window.cgvFormatVnd ? window.cgvFormatVnd(n) : `${Math.round(Number(n) || 0).toLocaleString('vi-VN')} đ`);
    function recalcShift() {
        let total = 0;
        document.querySelectorAll('.shift-denom-input').forEach((el) => {
            const count = Math.max(0, Number(el.value || 0));
            const denom = Number(el.dataset.denom || 0);
            const sub = count * denom;
            total += sub;
            const subEl = document.getElementById(el.dataset.sub);
            if (subEl) subEl.textContent = formatShiftVnd(sub);
        });
        const diff = total - expectedCash;

        document.getElementById('shift-actual-counted').textContent = formatShiftVnd(total);
        document.getElementById('shift-diff-kpi-val').textContent = formatShiftVnd(diff);

        const ok = diff === 0;
        const kpiCard = document.getElementById('shift-diff-kpi-card');
        const kpiLabel = document.getElementById('shift-diff-kpi-label');
        const kpiVal = document.getElementById('shift-diff-kpi-val');
        const banner = document.getElementById('shift-diff-banner');
        const bannerTxt = document.getElementById('shift-diff-banner-text');

        kpiCard.className = `rounded-2xl p-4 space-y-1 ${ok ? 'bg-[#EAF5EE]' : 'bg-[#FFF1F3]'}`;
        kpiLabel.className = `text-[11px] font-medium ${ok ? 'text-[#1F7A47]' : 'text-[#C6283B]'}`;
        kpiVal.className = `text-xl font-extrabold tabular-nums ${ok ? 'text-[#1F7A47]' : 'text-[#C6283B]'}`;
        banner.className = `rounded-lg px-3 py-1.5 text-[11px] font-bold flex items-center gap-1.5 ${ok ? 'bg-[#EAF5EE] text-[#1F7A47]' : 'bg-[#FFF1F3] text-[#C6283B]'}`;
        bannerTxt.textContent = ok ? 'Khớp số liệu hệ thống' : `Chênh lệch ${formatShiftVnd(diff)} — cần ghi chú lý do`;
    }

    document.querySelectorAll('.shift-denom-input').forEach((el) => {
        el.addEventListener('input', recalcShift);
    });
    document.addEventListener('DOMContentLoaded', recalcShift);
</script>
@endpush
