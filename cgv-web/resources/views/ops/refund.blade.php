@extends('layouts.workspace', ['mode' => 'ops'])

@section('title', 'Hoàn vé có kiểm soát — CGV Workspace')

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#141620]">Hoàn vé &amp; Hoàn tiền có kiểm soát</h1>
            <p class="text-xs text-slate-500 mt-0.5">Hỗ trợ hoàn từng vé, hoàn toàn bộ đơn, xử lý thanh toán trễ quá giờ giữ ghế và hoàn qua Kênh chi payOS Payout.</p>
        </div>
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-bold {{ ! empty($payoutStatus['configured']) ? 'bg-[#EAF5EE] text-[#1F7A47]' : 'bg-[#FFF4E4] text-[#A86512]' }}">
                {{ ! empty($payoutStatus['configured']) ? 'payOS Kênh chi: Sẵn sàng' : 'payOS Kênh chi: Chưa cấu hình' }}
            </span>
        </div>
    </div>

    {{-- Hàng chờ ưu tiên: Đơn thanh toán trễ quá giờ giữ ghế Cần hoàn tiền --}}
    @if (($lateRefundQueue ?? collect())->isNotEmpty())
        <div id="ops-late-refund-queue" class="rounded-2xl bg-[#FFF1F3] border border-rose-200 p-4 sm:p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-[#C6283B]">
                        ⚠ Đơn thanh toán trễ quá giờ giữ ghế — Cần hoàn tiền ({{ $lateRefundQueue->count() }} đơn)
                    </h2>
                    <p class="text-[11px] text-rose-800">
                        Khách đã chuyển tiền sau khi hết hạn giữ chỗ hoặc ghế đã bị khách khác đặt. Cần hoàn trả tiền ngay (miễn giới hạn giờ chiếu).
                    </p>
                </div>
            </div>
            <div class="divide-y divide-rose-200/70 bg-white rounded-xl px-4">
                @foreach ($lateRefundQueue as $lo)
                    <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                        <div class="space-y-0.5">
                            <p class="font-bold text-[#141620]">
                                {{ $lo->ma_don }} · {{ $lo->suatChieu?->phim?->ten_phim ?? 'Đơn đặt vé' }}
                                @if ($lo->ghe_tom_tat)
                                    <span class="text-slate-500 font-medium">(Ghế: {{ $lo->ghe_tom_tat }})</span>
                                @endif
                            </p>
                            <p class="text-[11px] text-slate-600">
                                {{ $lo->ma_tra_cuu_cong ?: '—' }} · {{ $lo->ly_do_cong ?: $lo->ly_do_hoan_tien }}
                            </p>
                            @if ($lo->tai_khoan_hoan_so)
                                <p class="text-[11px] font-semibold text-[#1F7A47]">
                                    TK nhận hoàn: {{ \App\Services\PayosService::bankNameFromBin((string) $lo->tai_khoan_hoan_bin) }} · {{ $lo->tai_khoan_hoan_so }} {{ $lo->tai_khoan_hoan_ten ? '('.$lo->tai_khoan_hoan_ten.')' : '' }}
                                </p>
                            @endif
                        </div>
                        <div class="flex items-center gap-2.5 shrink-0">
                            <span class="font-extrabold text-[#C6283B] tabular-nums">
                                {{ \App\Support\CgvFormat::vnd($lo->so_tien_can_hoan ?: $lo->tong_thanh_toan) }}
                            </span>
                            <a href="{{ route('ops.refund', ['q' => $lo->ma_don]) }}" class="h-8 px-3.5 rounded-lg bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold inline-flex items-center">
                                Hoàn tiền ngay
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Lookup Bar --}}
    <form method="GET" action="{{ route('ops.refund') }}" class="flex flex-col sm:flex-row gap-3">
        <div class="relative flex-1">
            <input name="q" value="{{ $query }}" placeholder="Nhập mã đơn (DH...), mã vé (VE-...), mã QR từng ghế, mã hỗ trợ (HT-...) hoặc mã payOS..." class="w-full h-10 px-3.5 pr-9 bg-white rounded-xl text-xs shadow-xs outline-none" />
            <x-icon name="search" class="size-3.5 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2" />
        </div>
        <button type="submit" class="h-10 px-6 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs cursor-pointer">
            Tra cứu vé
        </button>
    </form>

    @if ($ticket)
    @php
        $isFullyRefunded = $ticket->isFullyRefunded();
        $isPartialRefund = $ticket->isPartiallyRefunded();
        $isLateNeedsRefund = $ticket->needsRefund();
        $bd = $breakdown ?? ['totalPaid' => (int) $ticket->tong_thanh_toan, 'items' => [], 'refundableCount' => 0, 'usedCount' => 0, 'comboRefundable' => 0, 'remainingPaid' => 0, 'ledgerAll' => collect()];
        $totalPaidDisplay = (int) ($bd['totalPaid'] ?? (((int) $ticket->tong_thanh_toan > 0 || (int) $ticket->tien_giam_gia > 0) ? (int) $ticket->tong_thanh_toan : (int) $ticket->tong_tien_ve));
        $refundedDisplayAmount = (int) ($ticket->so_tien_da_hoan ?: $totalPaidDisplay);
        $ticketItems = $bd['items'] ?? [];
        $hasUsedSeats = ((int) ($bd['usedCount'] ?? 0)) > 0;
        $defaultScope = $isLateNeedsRefund ? 'late_payment' : ($hasUsedSeats ? 'partial' : 'full');
        $approvalThreshold = (int) ($refundEval['approvalThreshold'] ?? 500000);
        $hasMgrPerm = ! empty($refundEval['hasManagerPermission']);
    @endphp
    <div class="grid grid-cols-1 lg:grid-cols-[1.5fr_1fr] gap-5 items-start">
        <div class="space-y-4">
            <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <div class="flex flex-wrap items-center gap-2">
                    @if ($isLateNeedsRefund)
                        <span class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-[11px] font-bold bg-[#FFF1F3] text-[#C6283B]">
                            ⚠ Thanh toán trễ · Cần hoàn tiền
                        </span>
                    @elseif ($isFullyRefunded)
                        <span class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-[11px] font-bold bg-[#EAF5EE] text-[#1F7A47]">
                            ✓ Đã hoàn tiền toàn bộ
                        </span>
                    @elseif ($isPartialRefund && $eligible)
                        <span class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-[11px] font-bold bg-sky-100 text-sky-800">
                            ↻ Hoàn tiền một phần · Còn vé có thể hoàn
                        </span>
                    @elseif ($eligible)
                        <span class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-[11px] font-bold bg-[#EAF5EE] text-[#1F7A47]">
                            ✓ Đủ điều kiện hoàn
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-[11px] font-bold bg-[#FFF1F3] text-[#C6283B]">
                            ✕ Không đủ điều kiện hoàn
                        </span>
                    @endif

                    <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-[11px] font-bold text-slate-700">
                        Trạng thái đơn: {{ $ticket->trang_thai }}
                    </span>

                    @if (! empty($ticket->yeu_cau_ho_tro) || ! empty($ticket->ma_yeu_cau))
                        <span class="inline-flex rounded-full bg-amber-100 px-3 py-1 text-[11px] font-bold text-amber-800">
                            {{ $ticket->ma_yeu_cau ? $ticket->ma_yeu_cau.' · ' : '' }}{{ $ticket->trang_thai_ho_tro ?? 'Đang chờ xử lý' }}: {{ $ticket->yeu_cau_ho_tro }}
                        </span>
                    @endif
                </div>

                @if ($isFullyRefunded)
                    <p class="text-xs font-semibold text-[#1F7A47]">
                        Đơn/vé này đã hoàn toàn bộ {{ \App\Support\CgvFormat::vnd($refundedDisplayAmount) }} (mỗi vé chỉ hoàn tối đa 1 lần).
                    </p>
                @elseif ($isLateNeedsRefund)
                    <div class="rounded-xl bg-[#FFF1F3] p-3 text-xs text-[#C6283B] space-y-1">
                        <p class="font-bold">Cảnh báo nhận tiền trễ / hủy chỗ:</p>
                        <p>{{ $ticket->ly_do_cong ?: $ticket->ly_do_hoan_tien ?: 'Tiền thanh toán đến sau khi hết hạn giữ ghế nên hệ thống không xuất vé.' }}</p>
                        <p class="text-[11px] text-rose-700">Hoàn tiền đơn thanh toán trễ được miễn giới hạn {{ $minRefundHours ?? 2 }} giờ trước suất chiếu và không ảnh hưởng ghế của khách khác.</p>
                    </div>
                @elseif (! empty($ineligibleReason))
                    <p class="text-xs font-semibold {{ $eligible ? 'text-amber-700' : 'text-[#C6283B]' }}">
                        {{ $eligible ? 'Lưu ý: ' : 'Lý do: ' }}{{ $ineligibleReason }}
                    </p>
                @endif

                <div class="space-y-1">
                    <h2 class="text-xl font-extrabold text-[#141620]">{{ $ticket->suatChieu?->phim?->ten_phim ?? 'Đơn đặt vé xem phim' }}</h2>
                    <p class="text-xs font-medium text-slate-500">
                        {{ $ticket->ma_don }}
                        @if ($ticket->ma_ve_hien_thi) · {{ $ticket->ma_ve_hien_thi }}@endif
                        @if ($ticket->ma_tra_cuu_cong) · Cổng: {{ $ticket->ma_tra_cuu_cong }}@endif
                    </p>
                    <p class="text-xs font-medium text-slate-700 pt-1">
                        {{ $ticket->suatChieu?->phongChieu?->rapChieu?->ten_rap ?? 'CGV Hùng Vương Plaza' }} · {{ $ticket->suatChieu?->ma_phong ?? 'P03' }} · {{ $ticket->suatChieu?->dinh_dang_chieu ?? 'IMAX' }}
                    </p>
                    <p class="text-xs text-slate-500">
                        {{ $ticket->suatChieu?->bat_dau?->format('H:i') ?? '—' }}, ngày {{ $ticket->suatChieu?->ngay_chieu?->format('d/m/Y') ?? '—' }} / Ghế ban đầu: {{ $ticket->ghe_tom_tat ?: '—' }}
                        @if (! empty($ticket->ghe_da_hoan))
                            · <span class="font-bold text-[#C6283B]">Đã hoàn ghế: {{ $ticket->ghe_da_hoan }}</span>
                        @endif
                    </p>
                </div>

                <div class="pt-2 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div>
                        <p class="text-slate-500">Trạng thái vé</p>
                        <p class="text-[11px] text-slate-400 mt-0.5">
                            Trước giờ chiếu tối thiểu {{ $minRefundHours ?? 2 }} giờ · Ngưỡng duyệt quản lý &gt; {{ \App\Support\CgvFormat::vnd($approvalThreshold) }}
                        </p>
                    </div>
                    <span class="font-bold {{ ($eligible || $isFullyRefunded) ? 'text-[#1F7A47]' : 'text-[#C6283B]' }}">
                        {{ $ticketStatus === 'Sắp chiếu' ? 'Chưa sử dụng' : $ticketStatus }}
                    </span>
                </div>
            </div>

            {{-- Danh sách từng vé trong đơn để kiểm soát trạng thái --}}
            @if (count($ticketItems) > 0 && ! $isLateNeedsRefund)
                <div class="rounded-2xl bg-white p-5 space-y-3 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-bold text-[#141620]">Danh sách vé còn hiệu lực trong đơn ({{ count($ticketItems) }} vé)</h3>
                        <span class="text-[11px] text-slate-400">Tích chọn ở form bên phải nếu hoàn từng vé</span>
                    </div>
                    <div class="divide-y divide-slate-100 text-xs">
                        @foreach ($ticketItems as $item)
                            <div class="py-2.5 flex items-center justify-between gap-3">
                                <div class="space-y-0.5">
                                    <p class="font-bold text-[#141620]">
                                        Ghế {{ $item['seat_code'] }}
                                        <span class="font-normal text-slate-400">· {{ $item['ma_ve'] }}</span>
                                    </p>
                                    <p class="text-[11px] text-slate-500">QR: {{ $item['ma_qr'] ?: '—' }} · Giá vé gốc: {{ \App\Support\CgvFormat::vnd($item['gia_ban']) }}</p>
                                </div>
                                <div class="text-right shrink-0 space-y-0.5">
                                    <p class="font-bold text-[#1F7A47] tabular-nums">Hoàn dự kiến: {{ \App\Support\CgvFormat::vnd($item['net_amount']) }}</p>
                                    @if ($item['is_used'])
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold bg-[#FFF1F3] text-[#C6283B]">Đã soát QR (Không hoàn)</span>
                                    @else
                                        <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold bg-[#EAF5EE] text-[#1F7A47]">Chưa sử dụng</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Sổ cái bảng giaodich của đơn hàng --}}
            @if (($bd['ledgerAll'] ?? collect())->isNotEmpty())
                <div id="refund-ledger-table" class="rounded-2xl bg-white p-5 space-y-3 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-bold text-[#141620]">Lịch sử giao dịch &amp; hoàn tiền chi tiết (bảng giaodich)</h3>
                        <span class="text-[11px] text-slate-400">{{ $bd['ledgerAll']->count() }} dòng</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse min-w-[520px] text-xs">
                            <thead>
                                <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                                    <th class="py-2 px-2.5 font-medium">Mã GD</th>
                                    <th class="py-2 px-2.5 font-medium">Loại / Phạm vi</th>
                                    <th class="py-2 px-2.5 font-medium">Ghế / QR</th>
                                    <th class="py-2 px-2.5 font-medium">Phương thức</th>
                                    <th class="py-2 px-2.5 font-medium text-right">Số tiền</th>
                                    <th class="py-2 px-2.5 font-medium text-right">Trạng thái</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($bd['ledgerAll'] as $gd)
                                    @php
                                        $isRefRow = str_contains(mb_strtolower((string) $gd->loai_giao_dich), 'hoàn');
                                        $isLateRow = $gd->loai_giao_dich === \App\Models\GiaoDich::TYPE_LATE_PAYMENT;
                                    @endphp
                                    <tr>
                                        <td class="py-2 px-2.5 font-semibold text-[#141620]">
                                            {{ $gd->ma_giao_dich }}
                                            <span class="block text-[10px] font-normal text-slate-400">{{ $gd->thoi_gian?->format('d/m H:i') }}</span>
                                        </td>
                                        <td class="py-2 px-2.5">
                                            <span class="font-semibold {{ $isRefRow ? 'text-[#C6283B]' : ($isLateRow ? 'text-amber-700' : 'text-[#1F7A47]') }}">{{ $gd->loai_giao_dich }}</span>
                                            <span class="block text-[10px] text-slate-400">{{ $gd->pham_vi }}</span>
                                        </td>
                                        <td class="py-2 px-2.5 text-slate-600">
                                            {{ $gd->so_ghe ?: 'Toàn đơn' }}
                                            @if ($gd->ma_qr_ve)
                                                <span class="block text-[10px] text-slate-400">{{ $gd->ma_qr_ve }}</span>
                                            @endif
                                        </td>
                                        <td class="py-2 px-2.5 text-slate-600">
                                            {{ $gd->phuong_thuc }}
                                            @if ($gd->payos_payout_id)
                                                <span class="block text-[10px] font-semibold text-sky-700">Payout: {{ $gd->payos_payout_id }}</span>
                                            @endif
                                            @if ($gd->so_tai_khoan_nhan)
                                                <span class="block text-[10px] text-slate-400">STK: {{ $gd->so_tai_khoan_nhan }}</span>
                                            @endif
                                        </td>
                                        <td class="py-2 px-2.5 text-right font-bold tabular-nums {{ $isRefRow ? 'text-[#C6283B]' : 'text-[#141620]' }}">
                                            {{ ($isRefRow ? '-' : '').\App\Support\CgvFormat::vnd($gd->so_tien) }}
                                        </td>
                                        <td class="py-2 px-2.5 text-right">
                                            <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold {{ $gd->trang_thai === 'Thành công' ? 'bg-[#EAF5EE] text-[#1F7A47]' : 'bg-amber-100 text-amber-800' }}">
                                                {{ $gd->trang_thai }}
                                            </span>
                                            @if ($gd->phan_hoi_cong && $gd->trang_thai !== 'Thành công')
                                                <span class="block text-[10px] text-rose-600 mt-0.5 max-w-[160px] truncate" title="{{ $gd->phan_hoi_cong }}">{{ $gd->phan_hoi_cong }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('ops.refund.support') }}" class="rounded-2xl bg-white p-5 space-y-3 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                @csrf
                <input type="hidden" name="code" value="{{ $ticket->ma_don }}" />
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-bold text-[#141620]">Cập nhật tiến độ yêu cầu hỗ trợ</h3>
                    @if ($ticket->ma_yeu_cau)
                        <span class="text-xs font-bold text-[#D92D43]">{{ $ticket->ma_yeu_cau }}</span>
                    @endif
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-[0.9fr_1.4fr_auto] gap-2.5">
                    <select name="trang_thai_ho_tro" class="h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        @foreach (['Đang chờ xử lý', 'Đang tiếp nhận', 'Cần hoàn tiền', 'Hoàn tiền một phần', 'Đã giải quyết', 'Đã hoàn tiền', 'Từ chối'] as $stOpt)
                            <option value="{{ $stOpt }}" @selected(($ticket->trang_thai_ho_tro ?? 'Đang chờ xử lý') === $stOpt)>{{ $stOpt }}</option>
                        @endforeach
                    </select>
                    <input name="phan_hoi_ho_tro" value="{{ $ticket->phan_hoi_ho_tro ?? '' }}" placeholder="Ghi chú phản hồi gửi khách..." class="h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    <button type="submit" class="h-9 px-4 rounded-lg bg-[#141620] hover:bg-slate-800 text-white text-xs font-semibold cursor-pointer">
                        Cập nhật hỗ trợ
                    </button>
                </div>
            </form>
        </div>

        {{-- Cột phải: Form hoàn tiền (Toàn đơn / Từng vé / Thanh toán trễ + payOS Payout) --}}
        <form id="ops-refund-form" method="POST" action="{{ route('ops.refund.post') }}" class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            @csrf
            <input type="hidden" name="ticket_code" value="{{ $ticket->ma_don }}" />
            <h2 class="text-base font-bold text-[#141620]">
                {{ $isLateNeedsRefund ? 'Xử lý hoàn tiền thanh toán trễ' : 'Chi tiết hoàn tiền' }}
            </h2>

            {{-- Phạm vi hoàn: Toàn bộ đơn vs Hoàn từng vé --}}
            @if (! $isLateNeedsRefund && ! $isFullyRefunded && count($ticketItems) > 0)
                <div class="space-y-2">
                    <span class="text-[11px] font-semibold text-slate-500 block">Phạm vi hoàn vé</span>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold cursor-pointer {{ $hasUsedSeats ? 'opacity-50' : '' }}">
                            <input type="radio" name="refund_scope" value="full" {{ $defaultScope === 'full' ? 'checked' : '' }} {{ $hasUsedSeats ? 'disabled' : '' }} class="accent-[#D92D43]" />
                            <span>Hoàn toàn bộ đơn</span>
                        </label>
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold cursor-pointer">
                            <input type="radio" name="refund_scope" value="partial" {{ $defaultScope === 'partial' ? 'checked' : '' }} class="accent-[#D92D43]" />
                            <span>Hoàn từng vé</span>
                        </label>
                    </div>

                    <div id="partial-tickets-picker" class="{{ $defaultScope === 'partial' ? '' : 'hidden' }} rounded-xl bg-[#F8F9FC] p-3 space-y-2">
                        <p class="text-[11px] font-semibold text-slate-600">Chọn vé (ghế) cần hoàn &amp; trả về sơ đồ:</p>
                        @foreach ($ticketItems as $item)
                            <label class="flex items-center justify-between gap-2 rounded-lg bg-white px-2.5 py-2 text-xs {{ $item['can_refund'] ? 'cursor-pointer' : 'opacity-50 cursor-not-allowed' }}">
                                <span class="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        name="ve_ids[]"
                                        value="{{ $item['ma_ve'] }}"
                                        data-ticket-refund-amount="{{ $item['net_amount'] }}"
                                        class="refund-ticket-checkbox accent-[#D92D43]"
                                        {{ $item['can_refund'] ? '' : 'disabled' }}
                                        {{ ($defaultScope === 'partial' && $item['can_refund']) ? 'checked' : '' }}
                                    />
                                    <span class="font-bold text-[#141620]">Ghế {{ $item['seat_code'] }}</span>
                                    @if ($item['is_used'])
                                        <span class="text-[10px] text-[#C6283B] font-semibold">(Đã soát QR)</span>
                                    @endif
                                </span>
                                <span class="font-bold text-[#1F7A47] tabular-nums">{{ \App\Support\CgvFormat::vnd($item['net_amount']) }}</span>
                            </label>
                        @endforeach

                        @if ((int) ($bd['comboRefundable'] ?? 0) > 0)
                            <label class="flex items-center justify-between gap-2 rounded-lg bg-amber-50 px-2.5 py-2 text-xs cursor-pointer">
                                <span class="flex items-center gap-2">
                                    <input type="checkbox" name="include_combo" value="1" id="refund-include-combo" data-combo-amount="{{ (int) $bd['comboRefundable'] }}" class="accent-[#D92D43]" />
                                    <span class="font-semibold text-amber-900">Hoàn kèm combo bắp nước</span>
                                </span>
                                <span class="font-bold text-amber-900 tabular-nums">{{ \App\Support\CgvFormat::vnd($bd['comboRefundable']) }}</span>
                            </label>
                        @endif
                    </div>
                </div>
            @elseif ($isLateNeedsRefund)
                <input type="hidden" name="refund_scope" value="late_payment" />
            @endif

            <div class="space-y-1.5">
                <span class="text-[11px] font-medium text-slate-500">Lý do hoàn tiền</span>
                <select name="reason" {{ $isFullyRefunded ? 'disabled' : '' }} class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer disabled:opacity-50">
                    @if ($isLateNeedsRefund)
                        <option value="Thanh toán trễ sau khi hết giờ giữ ghế (hủy chỗ)">Thanh toán trễ sau khi hết giờ giữ ghế (hủy chỗ)</option>
                    @endif
                    <option value="Khách đổi lịch / sai suất">Khách đổi lịch / sai suất</option>
                    <option value="Khách yêu cầu hoàn bớt vé trong đơn">Khách yêu cầu hoàn bớt vé trong đơn</option>
                    <option value="Lỗi thanh toán trùng đơn">Lỗi thanh toán trùng đơn</option>
                    <option value="Sự cố phòng chiếu">Sự cố phòng chiếu</option>
                </select>
            </div>

            <div class="space-y-1.5">
                <span class="text-[11px] font-medium text-slate-500">Hình thức hoàn</span>
                <select id="refund-method-select" name="refund_method" {{ $isFullyRefunded ? 'disabled' : '' }} class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer disabled:opacity-50">
                    <option value="Tiền mặt tại quầy">Tiền mặt tại quầy</option>
                    <option value="Chuyển khoản ngân hàng (thủ công)" @selected($isLateNeedsRefund && empty($payoutStatus['configured']))>Chuyển khoản ngân hàng (thủ công)</option>
                    <option value="payOS Payout (Tự động)" @selected($isLateNeedsRefund && ! empty($payoutStatus['configured']))>payOS Payout (Chuyển khoản tự động Kênh chi)</option>
                    <option value="Hoàn về ví MoMo / ZaloPay">Hoàn về ví MoMo / ZaloPay</option>
                </select>
            </div>

            {{-- Thông tin tài khoản nhận hoàn tiền (tự nhớ từ payOS & lịch sử giao dịch của khách) --}}
            @php
                $pfBin = (string) ($prefillBank['bin'] ?? $ticket->tai_khoan_hoan_bin ?? '');
                $pfAcc = (string) ($prefillBank['account'] ?? $ticket->tai_khoan_hoan_so ?? '');
                $pfName = (string) ($prefillBank['name'] ?? $ticket->tai_khoan_hoan_ten ?? '');
                $pfSource = $prefillBank['source'] ?? null;
                $hasPrefilledBank = $pfAcc !== '' || $pfBin !== '';
            @endphp
            <div id="refund-bank-fields" class="{{ ($isLateNeedsRefund || $hasPrefilledBank) ? '' : 'hidden' }} rounded-xl bg-[#F8F9FC] p-3 space-y-2.5 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-1.5">
                    <p class="text-[11px] font-bold text-[#141620]">Tài khoản ngân hàng nhận tiền hoàn</p>
                    @if ($pfSource)
                        <span class="rounded-full bg-[#EAF5EE] px-2 py-0.5 text-[10px] font-semibold text-[#1F7A47]">{{ $pfSource }}</span>
                    @endif
                </div>
                @if (! empty($payoutStatus['reason']))
                    <p class="text-[10px] text-amber-700 leading-relaxed">{{ $payoutStatus['reason'] }}</p>
                @elseif (! empty($payoutStatus['using_shared_keys']))
                    <p class="text-[10px] text-[#1F7A47] leading-relaxed">
                        ✓ Sẵn sàng gọi payOS Payout (đang dùng bộ key payOS hiện tại; nếu bạn tạo Kênh chi riêng trên my.payos.vn có thể điền thêm PAYOS_PAYOUT_* trong .env).
                    </p>
                @else
                    <p class="text-[10px] text-[#1F7A47] leading-relaxed">
                        ✓ Kênh chi payOS riêng đã sẵn sàng (POST /v1/payouts).
                    </p>
                @endif
                @if (($rememberedAccounts ?? collect())->isNotEmpty())
                    <div class="space-y-1">
                        <span class="text-[10px] text-slate-500 block">Chọn nhanh tài khoản khách vừa chuyển / đã nhớ:</span>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($rememberedAccounts as $accItem)
                                <button
                                    type="button"
                                    data-pick-bank-bin="{{ $accItem['bin'] }}"
                                    data-pick-bank-acc="{{ $accItem['account'] }}"
                                    data-pick-bank-name="{{ $accItem['name'] }}"
                                    class="cgv-pick-bank-btn rounded-lg border border-slate-200 bg-white hover:bg-slate-50 px-2 py-1 text-[10px] font-semibold text-[#141620] cursor-pointer"
                                >
                                    {{ $accItem['bank_name'] }} · {{ $accItem['account'] }}{{ $accItem['name'] ? ' ('.$accItem['name'].')' : '' }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="space-y-1">
                    <label class="text-[10px] text-slate-500 block">Ngân hàng (Mã BIN NAPAS)</label>
                    <select id="refund-bank-bin-select" name="bank_bin" class="w-full h-8 px-2.5 bg-white rounded-lg text-xs outline-none">
                        <option value="">-- Chọn ngân hàng --</option>
                        @foreach ($bankBins ?? [] as $binCode => $binLabel)
                            <option value="{{ $binCode }}" @selected($pfBin === (string) $binCode)>{{ $binLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <div class="space-y-1">
                        <label class="text-[10px] text-slate-500 block">Số tài khoản nhận</label>
                        <input id="refund-bank-account-input" name="bank_account" value="{{ $pfAcc }}" placeholder="VD: 0123456789" class="w-full h-8 px-2.5 bg-white rounded-lg text-xs outline-none" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[10px] text-slate-500 block">Tên chủ tài khoản</label>
                        <input id="refund-bank-name-input" name="bank_account_name" value="{{ $pfName }}" placeholder="VD: NGUYEN MINH ANH" class="w-full h-8 px-2.5 bg-white rounded-lg text-xs outline-none" />
                    </div>
                </div>
            </div>

            <div class="space-y-2 py-2 border-y border-slate-100 text-xs">
                <div class="flex justify-between">
                    <span class="text-slate-500">Tổng đã thu</span>
                    <span class="font-bold text-[#141620] tabular-nums">{{ \App\Support\CgvFormat::vnd($totalPaidDisplay) }}</span>
                </div>
                @if ((int) $ticket->so_tien_da_hoan > 0)
                    <div class="flex justify-between text-[#1F7A47]">
                        <span>Đã hoàn trước đó</span>
                        <span class="font-bold tabular-nums">{{ \App\Support\CgvFormat::vnd($ticket->so_tien_da_hoan) }}</span>
                    </div>
                @endif
                @if ((int) $ticket->so_tien_can_hoan > 0)
                    <div class="flex justify-between text-[#C6283B]">
                        <span>Cần hoàn (thanh toán trễ)</span>
                        <span class="font-bold tabular-nums">{{ \App\Support\CgvFormat::vnd($ticket->so_tien_can_hoan) }}</span>
                    </div>
                @endif
                <div class="flex justify-between">
                    <span class="text-slate-500">Phí hoàn vé</span>
                    <span class="font-bold text-[#141620]">0 đ</span>
                </div>
            </div>

            <div class="space-y-1">
                <p class="text-xs font-medium text-slate-500">{{ $isFullyRefunded ? 'Tổng số tiền đã hoàn' : 'Số tiền hoàn đợt này' }}</p>
                <p id="refund-computed-amount" class="text-3xl font-extrabold text-[#1F7A47] tabular-nums">
                    {{ \App\Support\CgvFormat::vnd($isFullyRefunded ? $refundedDisplayAmount : ($refundAmount ?? 0)) }}
                </p>
                @if (! $isFullyRefunded && (int) ($refundAmount ?? 0) > $approvalThreshold && ! $hasMgrPerm)
                    <p class="text-[11px] font-semibold text-amber-700">
                        ⚠ Số tiền vượt ngưỡng {{ \App\Support\CgvFormat::vnd($approvalThreshold) }} — cần tài khoản Quản lý rạp (QL01) xác nhận.
                    </p>
                @endif
            </div>

            <button type="submit" {{ $eligible ? '' : 'disabled' }} class="w-full h-11 rounded-xl bg-[#D92D43] hover:bg-[#be2438] disabled:opacity-50 text-white font-semibold text-xs cursor-pointer">
                {{ $isFullyRefunded ? 'Đã hoàn tiền toàn bộ' : ($isLateNeedsRefund ? 'Xác nhận hoàn tiền đơn trễ' : 'Xác nhận hoàn tiền') }}
            </button>

            <button type="button" onclick="window.print(); window.cgvToast(@js('Đang in phiếu hoàn vé '.($ticket->ma_ve_hien_thi ?: $ticket->ma_don)), 'success')" class="w-full h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] font-semibold text-xs cursor-pointer">
                In phiếu hoàn
            </button>
        </form>
    </div>
    @else
        <div class="rounded-2xl bg-white p-8 text-center space-y-2 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-sm font-bold text-[#141620]">Không tìm thấy mã đơn hoặc mã vé phù hợp</p>
            <p class="text-xs text-slate-500">Vui lòng kiểm tra lại mã đơn (VD: DH20261130-01), mã vé (VD: VE-88412) hoặc mã hỗ trợ (HT-...).</p>
        </div>
    @endif

    @if (($supportOrders ?? collect())->isNotEmpty())
        <div id="ops-support-queue" class="rounded-2xl bg-white p-5 space-y-3 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <h2 class="text-sm font-bold text-[#141620]">Yêu cầu hỗ trợ &amp; hoàn tiền gần đây</h2>
            <div class="divide-y divide-slate-100">
                @foreach ($supportOrders as $so)
                    <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                        <div class="space-y-0.5">
                            <p class="font-bold text-[#141620]">
                                {{ $so->ma_yeu_cau ?? 'HT-ĐƠN' }} · Đơn {{ $so->ma_don }} · {{ $so->khachHang?->ho_ten ?? $so->ten_nguoi_giu ?? 'Khách hàng' }}
                            </p>
                            <p class="text-slate-600">{{ $so->yeu_cau_ho_tro ?: $so->ly_do_hoan_tien }}</p>
                        </div>
                        <div class="flex items-center gap-2.5 shrink-0">
                            <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $so->needsRefund() ? 'bg-[#FFF1F3] text-[#C6283B]' : 'bg-amber-100 text-amber-800' }}">
                                {{ $so->trang_thai_ho_tro ?? $so->trang_thai }}
                            </span>
                            @if ((int) $so->so_tien_da_hoan > 0)
                                <span class="font-bold text-[#1F7A47]">{{ \App\Support\CgvFormat::vnd($so->so_tien_da_hoan) }}</span>
                            @elseif ((int) $so->so_tien_can_hoan > 0)
                                <span class="font-bold text-[#C6283B]">Cần hoàn {{ \App\Support\CgvFormat::vnd($so->so_tien_can_hoan) }}</span>
                            @endif
                            <a href="{{ route('ops.refund', ['q' => $so->ma_don]) }}" class="h-7 px-3 rounded-lg bg-[#F2F4F8] hover:bg-slate-200 text-[#141620] font-semibold inline-flex items-center">
                                Xử lý
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const fullAmount = {{ (int) ($refundEval['fullOrderRefundAmount'] ?? ($refundAmount ?? 0)) }};
        const remainingPaid = {{ (int) ($breakdown['remainingPaid'] ?? ($refundAmount ?? 0)) }};
        const formatVnd = (n) => `${Math.round(Number(n) || 0).toLocaleString('vi-VN')} đ`;

        const scopeRadios = document.querySelectorAll('input[name="refund_scope"]');
        const picker = document.getElementById('partial-tickets-picker');
        const amountEl = document.getElementById('refund-computed-amount');
        const checkboxes = document.querySelectorAll('.refund-ticket-checkbox');
        const comboCb = document.getElementById('refund-include-combo');
        const methodSelect = document.getElementById('refund-method-select');
        const bankFields = document.getElementById('refund-bank-fields');

        function recalcRefundPreview() {
            const checkedScope = document.querySelector('input[name="refund_scope"]:checked')?.value;
            if (!checkedScope || checkedScope === 'late_payment') return;

            const isPartial = checkedScope === 'partial';
            if (picker) picker.classList.toggle('hidden', !isPartial);

            // Khi chọn Hoàn toàn bộ đơn, disable checkbox ve_ids để server hiểu là full_order
            checkboxes.forEach((cb) => {
                if (!cb.hasAttribute('data-orig-disabled')) {
                    cb.setAttribute('data-orig-disabled', cb.disabled ? '1' : '0');
                }
                if (!isPartial) {
                    cb.disabled = true;
                } else {
                    cb.disabled = cb.getAttribute('data-orig-disabled') === '1';
                }
            });

            if (!amountEl) return;
            if (!isPartial) {
                amountEl.textContent = formatVnd(fullAmount);
                return;
            }

            let sum = 0;
            checkboxes.forEach((cb) => {
                if (cb.checked && !cb.disabled) {
                    sum += Number(cb.dataset.ticketRefundAmount || 0);
                }
            });
            if (comboCb && comboCb.checked) {
                sum += Number(comboCb.dataset.comboAmount || 0);
            }
            amountEl.textContent = formatVnd(Math.min(sum, remainingPaid));
        }

        function syncBankFields() {
            if (!methodSelect || !bankFields) return;
            const v = (methodSelect.value || '').toLowerCase();
            const showBank = v.includes('payos') || v.includes('chuyển khoản');
            bankFields.classList.toggle('hidden', !showBank);
        }

        document.querySelectorAll('.cgv-pick-bank-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const binEl = document.getElementById('refund-bank-bin-select');
                const accEl = document.getElementById('refund-bank-account-input');
                const nameEl = document.getElementById('refund-bank-name-input');
                if (binEl && btn.dataset.pickBankBin) binEl.value = btn.dataset.pickBankBin;
                if (accEl && btn.dataset.pickBankAcc) accEl.value = btn.dataset.pickBankAcc;
                if (nameEl && btn.dataset.pickBankName !== undefined) nameEl.value = btn.dataset.pickBankName;
            });
        });

        scopeRadios.forEach((r) => r.addEventListener('change', recalcRefundPreview));
        checkboxes.forEach((cb) => cb.addEventListener('change', recalcRefundPreview));
        comboCb?.addEventListener('change', recalcRefundPreview);
        methodSelect?.addEventListener('change', syncBankFields);

        recalcRefundPreview();
        syncBankFields();
    })();
</script>
@endpush
