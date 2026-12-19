@extends('layouts.workspace', ['mode' => 'ops'])

@section('title', 'Quầy bắp nước (F&B) — CGV Workspace')

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-[#141620]">Quầy bắp nước</h1>
        <p class="text-xs text-slate-500 mt-0.5">Bán combo mới hoặc quét phiếu F&amp;B đã thanh toán.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-[1.55fr_0.95fr] gap-5 items-start">
        {{-- Left Column --}}
        <div class="space-y-4">
            <form method="GET" action="{{ route('ops.concessions') }}" class="relative">
                <input id="fb-search-input" name="q" value="{{ $search }}" placeholder="Quét phiếu nhận F&B / tìm tên combo..." class="w-full h-10 px-3.5 pr-9 bg-white rounded-xl text-xs shadow-xs outline-none" />
                <button type="submit" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-[#141620] cursor-pointer">
                    <x-icon name="search" class="size-3.5" />
                </button>
            </form>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                @foreach ($combos as $combo)
                    <div class="rounded-2xl bg-white p-4 space-y-3.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                        <div class="flex items-center gap-3.5">
                            <img src="{{ $combo->hinh_anh }}" alt="{{ $combo->ten_combo }}" class="size-20 rounded-xl object-cover shrink-0" />
                            <div class="space-y-1 min-w-0">
                                <p class="text-[10px] font-bold text-slate-400">{{ $combo->ma_combo }}</p>
                                <h3 class="text-sm font-bold text-[#141620] truncate">{{ $combo->ten_combo }}</h3>
                                <p class="text-[11px] text-slate-500">{{ $combo->mo_ta }}</p>
                                <p class="text-sm font-extrabold text-[#141620] pt-0.5">{{ \App\Support\CgvFormat::vnd($combo->don_gia) }}</p>
                            </div>
                        </div>

                        <button type="button" data-fb-add="{{ $combo->ma_combo }}" data-name="{{ $combo->ten_combo }}" data-price="{{ (int) $combo->don_gia }}" class="w-full h-9 rounded-xl bg-[#F2F4F8] hover:bg-[#e4e8f0] text-[#141620] font-semibold text-xs cursor-pointer">
                            + Thêm vào đơn
                        </button>
                    </div>
                @endforeach
            </div>

            {{-- Online F&B Pickup Card --}}
            <form method="POST" action="{{ route('ops.concessions.post') }}" id="fb-pickup-form" class="rounded-2xl bg-[#EAF5EE] p-5 space-y-3">
                @csrf
                <input type="hidden" name="pickup_code" id="fb-pickup-code" value="{{ $search }}" />
                <div>
                    <h3 class="text-sm font-bold text-[#1F7A47]">Khách đã thanh toán trực tuyến?</h3>
                    <p class="text-xs text-[#2E6F4B] mt-0.5">Quét mã phiếu F&amp;B, kiểm tra trạng thái rồi xác nhận giao bắp.</p>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 sm:gap-3">
                    <button type="submit" name="action" value="check_pickup" class="h-9 rounded-xl bg-white hover:bg-emerald-50/70 text-xs font-semibold text-[#141620] shadow-2xs cursor-pointer">
                        Kiểm tra phiếu
                    </button>
                    <button type="submit" name="action" value="deliver_pickup" class="h-9 rounded-xl bg-white hover:bg-emerald-50/70 text-xs font-semibold text-[#141620] shadow-2xs cursor-pointer">
                        Xác nhận giao bắp
                    </button>
                </div>
            </form>
        </div>

        {{-- Right F&B Receipt --}}
        <form method="POST" action="{{ route('ops.concessions.post') }}" id="fb-receipt-form" class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            @csrf
            <input type="hidden" name="action" value="create" />
            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-base font-bold text-[#141620]">Hóa đơn bắp nước</h2>
                    @if (! empty($lastFbOrderModel))
                        <span class="rounded-full bg-[#EAF5EE] px-2.5 py-0.5 text-[10px] font-bold text-[#1F7A47]">
                            Đã lập {{ $lastFbOrderModel->ma_fb_hien_thi ?: $lastFbOrderModel->ma_don }}
                        </span>
                    @endif
                </div>
                <p id="fb-receipt-subtitle" class="text-[11px] text-slate-400">
                    @if (! empty($lastFbOrderModel))
                        Đơn vừa lập: {{ $lastFbOrderModel->ma_don }} · {{ \App\Support\CgvFormat::vnd($lastFbOrderModel->tong_tien_combo) }} (bấm In phiếu F&amp;B để in)
                    @else
                        Đơn mới (chưa lập hóa đơn)
                    @endif
                </p>
                <select id="fb-paid-select" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                    <option value="unpaid" {{ empty($lastFbOrder) ? 'selected' : '' }}>Chưa thanh toán (Mua mới)</option>
                    <option value="paid" {{ !empty($lastFbOrder) ? 'selected' : '' }}>Đã thanh toán (Nhận tại quầy)</option>
                </select>
            </div>

            <div id="fb-cart-lines" class="space-y-3 py-3"></div>
            <div id="fb-hidden-inputs"></div>

            <div class="space-y-1.5">
                <span class="text-[11px] font-medium text-slate-500">Phương thức thu</span>
                <select id="fb-payment-method" name="payment_method" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                    <option value="Tiền mặt tại quầy F&B">Tiền mặt tại quầy F&amp;B</option>
                    <option value="QR / Ví điện tử">VietQR / Ngân hàng (payOS)</option>
                </select>
            </div>

            <x-payos-workspace-panel
                prefix="fb"
                title="VietQR payOS F&amp;B"
                hint='Bấm "Tạo mã QR" để hiển thị VietQR nhận tiền bắp nước.'
            />

            <div class="flex items-center justify-between text-xs pt-1">
                <span class="text-slate-500">Tổng thanh toán</span>
                <span id="fb-grand-total" class="text-base font-extrabold text-[#141620] tabular-nums">0 đ</span>
            </div>

            <button type="submit" class="w-full h-10 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs cursor-pointer">
                Lập hóa đơn &amp; thu tiền
            </button>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <button type="button" id="fb-print-receipt-btn" class="h-9 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">
                    In phiếu F&amp;B
                </button>
                <button type="button" id="fb-reset-btn" class="h-9 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">
                    Làm mới
                </button>
            </div>
        </form>
    </div>

    {{-- VH05 · Kiểm kê combo & kho nguyên liệu (Lab CNPM) --}}
    @if (! empty($inventory))
    <section id="vh05-inventory-section" class="space-y-4 pt-3">
        <div>
            <h2 class="text-lg font-bold tracking-tight text-[#141620]">Kho nguyên liệu &amp; Kiểm kê combo cuối ca</h2>
            <p class="text-xs text-slate-500">Định lượng theo combo, nhập kho, xuất tự động theo đơn bán và đối chiếu tồn sổ (= Tồn đầu + Nhập − Xuất) với tồn thực tế.</p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-[1.45fr_1fr] gap-5 items-start">
            <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <h3 class="text-sm font-bold text-[#141620]">Bảng tồn kho theo ca</h3>
                <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[520px]">
                    <thead>
                        <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                            <th class="py-2 px-3 font-medium">Mã / Nguyên liệu</th>
                            <th class="py-2 px-3 font-medium text-right">Tồn đầu</th>
                            <th class="py-2 px-3 font-medium text-right">Nhập</th>
                            <th class="py-2 px-3 font-medium text-right">Xuất bán</th>
                            <th class="py-2 px-3 font-medium text-right">Tồn sổ cuối ca</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($inventory['materials'] as $nl)
                            <tr data-inventory-material="{{ $nl->ma_nl }}">
                                <td class="py-2.5 px-3 text-xs font-semibold text-[#141620]">{{ $nl->ma_nl }} · {{ $nl->ten_nl }} ({{ $nl->don_vi }})</td>
                                <td class="py-2.5 px-3 text-xs text-right tabular-nums">{{ $nl->ton_dau_ca }}</td>
                                <td class="py-2.5 px-3 text-xs text-right tabular-nums text-[#1F7A47]">+{{ $nl->nhap_trong_ca }}</td>
                                <td class="py-2.5 px-3 text-xs text-right tabular-nums text-[#C6283B]">-{{ $nl->xuat_trong_ca }}</td>
                                <td class="py-2.5 px-3 text-xs font-extrabold text-right tabular-nums text-[#141620]">{{ $nl->ton_so_cuoi_ca }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>

                <div class="pt-2 space-y-2">
                    <h4 class="text-xs font-bold text-[#141620]">Biên bản kiểm kê cuối ca gần nhất</h4>
                    <div class="divide-y divide-slate-100 text-xs">
                        @forelse ($inventory['audits'] as $au)
                            <div class="py-2 flex flex-wrap items-center justify-between gap-2">
                                <span><strong>{{ $au->ma_kiem_ke }}</strong> · {{ $au->nguyenLieu?->ten_nl }} · Sổ {{ $au->ton_so_cuoi_ca }} / Thực tế {{ $au->ton_thuc_te }}</span>
                                <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ (int) $au->chenh_lech === 0 ? 'bg-[#EAF5EE] text-[#1F7A47]' : 'bg-[#FFF1F3] text-[#C6283B]' }}">
                                    {{ $au->trang_thai }} ({{ $au->chenh_lech > 0 ? '+'.$au->chenh_lech : $au->chenh_lech }})
                                </span>
                            </div>
                        @empty
                            <p class="text-[11px] text-slate-400">Chưa có biên bản kiểm kê kho cuối ca nào.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="space-y-4">
                {{-- Nhập kho --}}
                <form method="POST" action="{{ route('ops.concessions.stock_in') }}" class="rounded-2xl bg-white p-4 space-y-2.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                    @csrf
                    <h3 class="text-xs font-bold text-[#141620]">1. Nhập kho nguyên liệu trong ca</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <select name="ma_nl" class="h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none w-full min-w-0">
                            @foreach ($inventory['materials'] as $nl)
                                <option value="{{ $nl->ma_nl }}">{{ $nl->ma_nl }} · {{ $nl->ten_nl }}</option>
                            @endforeach
                        </select>
                        <input name="so_luong" type="number" min="1" value="500" placeholder="Số lượng nhập" class="h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                    <input name="ghi_chu" placeholder="Ghi chú phiếu nhập..." class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    <button type="submit" class="w-full h-9 rounded-lg bg-[#141620] hover:bg-slate-800 text-white text-xs font-semibold cursor-pointer">
                        Ghi nhận nhập kho
                    </button>
                </form>

                {{-- Định lượng combo --}}
                <form method="POST" action="{{ route('ops.concessions.recipe') }}" class="rounded-2xl bg-white p-4 space-y-2.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                    @csrf
                    <h3 class="text-xs font-bold text-[#141620]">2. Định lượng nguyên liệu theo combo</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <select name="ma_combo" class="h-9 px-2 bg-[#F3F5F9] rounded-lg text-xs outline-none w-full min-w-0">
                            @foreach ($inventory['combos'] as $cb)
                                <option value="{{ $cb->ma_combo }}">{{ $cb->ten_combo }}</option>
                            @endforeach
                        </select>
                        <select name="ma_nl" class="h-9 px-2 bg-[#F3F5F9] rounded-lg text-xs outline-none w-full min-w-0">
                            @foreach ($inventory['materials'] as $nl)
                                <option value="{{ $nl->ma_nl }}">{{ $nl->ma_nl }} ({{ $nl->don_vi }})</option>
                            @endforeach
                        </select>
                        <input name="so_luong_can" type="number" min="1" value="150" class="h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                    <button type="submit" class="w-full h-9 rounded-lg bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">
                        Lưu định lượng combo
                    </button>
                </form>

                {{-- Kiểm kê thực tế cuối ca --}}
                <form method="POST" action="{{ route('ops.concessions.audit') }}" class="rounded-2xl bg-white p-4 space-y-2.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                    @csrf
                    <h3 class="text-xs font-bold text-[#141620]">3. Kiểm kê thực tế cuối ca</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <select name="ma_nl" class="h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none w-full min-w-0">
                            @foreach ($inventory['materials'] as $nl)
                                <option value="{{ $nl->ma_nl }}">{{ $nl->ma_nl }} · Tồn sổ {{ $nl->ton_so_cuoi_ca }}</option>
                            @endforeach
                        </select>
                        <input name="ton_thuc_te" type="number" min="0" value="{{ $inventory['materials']->first()?->ton_so_cuoi_ca ?? 0 }}" placeholder="Tồn thực tế" class="h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                    <input name="ghi_chu" placeholder="Ghi chú kiểm kê / nguyên nhân chênh lệch..." class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    <button type="submit" class="w-full h-9 rounded-lg bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">
                        Chốt kiểm kê cuối ca
                    </button>
                </form>
            </div>
        </div>
    </section>
    @endif
</div>
<x-fb-receipt-printer />
@endsection

@push('scripts')
<script>
    const catalog = @json($combos->mapWithKeys(fn ($c) => [$c->ma_combo => ['name' => $c->ten_combo, 'price' => (int) $c->don_gia]]));
    const lastPaidFbReceipt = @json($lastFbReceipt ?? null);
    const fbCinemaName = @json($selectedCinema ?? 'CGV Hùng Vương Plaza');
    const fbStaffName = @json($staffName ?? 'Nhân viên quầy');
    let fbCart = {};
    let fbCartDirty = false;

    function renderFbCart() {
        const entries = Object.entries(fbCart).filter(([, qty]) => qty > 0);
        const linesEl = document.getElementById('fb-cart-lines');
        const hiddenEl = document.getElementById('fb-hidden-inputs');
        let total = 0;

        if (entries.length === 0) {
            linesEl.innerHTML = '<p class="text-xs text-slate-400 text-center py-4">Chưa có combo trong hóa đơn.</p>';
            hiddenEl.innerHTML = '';
        } else {
            hiddenEl.innerHTML = entries.map(([id, qty]) => `<input type="hidden" name="combo_quantities[${id}]" value="${qty}" />`).join('');
            linesEl.innerHTML = entries.map(([id, qty]) => {
                const item = catalog[id];
                if (!item) return '';
                const sub = item.price * qty;
                total += sub;
                return `
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <div class="space-y-1">
                            <p class="font-bold text-[#141620]">${item.name}</p>
                            <div class="inline-flex items-center gap-2 text-[11px] text-slate-500">
                                <span>Số lượng</span>
                                <button type="button" onclick="window.fbUpdateQty('${id}', -1)" class="size-5 rounded inline-flex items-center justify-center bg-slate-100 hover:bg-slate-200 cursor-pointer">-</button>
                                <span class="font-bold text-[#141620]">${qty}</span>
                                <button type="button" onclick="window.fbUpdateQty('${id}', 1)" class="size-5 rounded inline-flex items-center justify-center bg-slate-100 hover:bg-slate-200 cursor-pointer">+</button>
                            </div>
                        </div>
                        <span class="font-bold text-[#141620] tabular-nums">${window.cgvFormatVnd(sub)}</span>
                    </div>
                `;
            }).join('');
        }
        document.getElementById('fb-grand-total').textContent = window.cgvFormatVnd(total);
    }

    window.fbUpdateQty = function (id, delta) {
        fbCartDirty = true;
        fbCart[id] = Math.max(0, (fbCart[id] || 0) + delta);
        renderFbCart();
    };

    document.querySelectorAll('[data-fb-add]').forEach((btn) => {
        btn.addEventListener('click', () => {
            window.fbUpdateQty(btn.dataset.fbAdd, 1);
        });
    });
    document.getElementById('fb-reset-btn')?.addEventListener('click', () => {
        fbCart = {};
        fbCartDirty = true;
        document.getElementById('fb-paid-select').value = 'unpaid';
        window.cgvStopPayosPoll();
        document.getElementById('fb-payos-result')?.classList.add('hidden');
        renderFbCart();
    });

    document.getElementById('fb-print-receipt-btn')?.addEventListener('click', () => {
        if (lastPaidFbReceipt && !fbCartDirty) {
            window.cgvPrintFbReceipt(lastPaidFbReceipt);
            return;
        }

        const items = Object.entries(fbCart)
            .filter(([id, qty]) => qty > 0 && catalog[id])
            .map(([id, qty]) => ({
                name: catalog[id].name,
                qty,
                unitPrice: catalog[id].price,
                subtotal: catalog[id].price * qty,
            }));

        const total = items.reduce((acc, it) => acc + it.subtotal, 0);
        const isMarkedPaid = document.getElementById('fb-paid-select')?.value === 'paid';
        const nowStr = new Date().toLocaleString('vi-VN', { hour12: false });

        window.cgvPrintFbReceipt({
            paid: isMarkedPaid,
            orderId: isMarkedPaid && lastPaidFbReceipt ? lastPaidFbReceipt.orderId : 'Đơn nháp chưa lập',
            pickupCode: isMarkedPaid && lastPaidFbReceipt ? lastPaidFbReceipt.pickupCode : 'PHIẾU NHÁP',
            cinemaName: fbCinemaName,
            staffName: fbStaffName,
            createdAt: nowStr,
            paymentMethod: document.getElementById('fb-payment-method')?.value || 'Tiền mặt tại quầy F&B',
            items,
            total,
        });
    });

    const fbSearchInput = document.getElementById('fb-search-input');
    const fbPickupCode = document.getElementById('fb-pickup-code');
    fbSearchInput?.addEventListener('input', () => {
        if (fbPickupCode) fbPickupCode.value = fbSearchInput.value.trim();
    });
    document.getElementById('fb-pickup-form')?.addEventListener('submit', () => {
        if (fbPickupCode && fbSearchInput) fbPickupCode.value = fbSearchInput.value.trim();
    });

    document.addEventListener('DOMContentLoaded', () => {
        window.cgvBindPayosWorkspace({
            prefix: 'fb',
            selectId: 'fb-payment-method',
            createUrl: @json(route('payos.create')),
            statusUrlTemplate: @json(route('payos.status', ['orderCode' => '__ORDER__'])),
            waitingHint: 'Đang tự động kiểm tra chuyển khoản VietQR mỗi 4 giây... Hóa đơn tự xác nhận ngay khi nhận tiền.',
            onPaidMessage: 'Đã nhận chuyển khoản F&B qua payOS!',
            buildPayload: () => ({
                flow: 'concessions',
                combo_quantities: fbCart,
                payment_method: 'QR / Ví điện tử',
            }),
        });
        renderFbCart();
    });
</script>
@endpush
