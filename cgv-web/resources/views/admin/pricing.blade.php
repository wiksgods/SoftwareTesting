@extends('layouts.workspace', ['mode' => 'admin'])

@section('title', 'Giá vé & ưu đãi — CGV Management')

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-[#141620]">Giá hợp lý. Ưu đãi đúng lúc.</h1>
        <p class="text-xs text-slate-500 mt-0.5">Quản lý bảng giá, combo và mã giảm giá tại một nơi.</p>
    </div>

    {{-- Top 2 Columns: Ticket Price Table + Edit Form --}}
    <div class="grid grid-cols-1 lg:grid-cols-[1.45fr_0.9fr] gap-5 items-start">
        <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)] overflow-x-auto">
            <h2 class="text-base font-bold text-[#141620]">Bảng giá vé ({{ $pricingRules->count() }} mức giá)</h2>
            <form method="GET" action="{{ route('admin.pricing') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <input type="hidden" name="rule" value="{{ $activeRule?->ma_bang_gia }}" />
                <input type="hidden" name="combo" value="{{ $activeCombo?->ma_combo }}" />
                <input type="hidden" name="voucher" value="{{ $activeVoucher?->ma_voucher }}" />
                <select name="day_type" onchange="this.form.submit()" class="h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                    <option value="ALL" @selected(in_array($dayFilter ?? 'ALL', ['ALL', 'Tất cả ngày'], true))>Loại ngày: Tất cả</option>
                    <option value="Cuối tuần" @selected(($dayFilter ?? 'ALL') === 'Cuối tuần')>Cuối tuần</option>
                    <option value="Ngày thường" @selected(($dayFilter ?? 'ALL') === 'Ngày thường')>Ngày thường</option>
                    <option value="Ngày lễ" @selected(($dayFilter ?? 'ALL') === 'Ngày lễ')>Ngày lễ</option>
                </select>
                <select name="format" onchange="this.form.submit()" class="h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                    <option value="ALL" @selected(in_array($formatFilter ?? 'ALL', ['ALL', 'Tất cả định dạng'], true))>Tất cả định dạng</option>
                    @foreach (['2D', '3D', 'IMAX', '4DX'] as $fmtOpt)
                        <option value="{{ $fmtOpt }}" @selected(($formatFilter ?? 'ALL') === $fmtOpt)>{{ $fmtOpt }}</option>
                    @endforeach
                </select>
                <select name="seat_type" onchange="this.form.submit()" class="h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                    <option value="ALL" @selected(in_array($seatTypeFilter ?? 'ALL', ['ALL', 'Tất cả loại ghế'], true))>Loại ghế: Tất cả</option>
                    @foreach (['Thường', 'VIP', 'Sweetbox'] as $stOpt)
                        <option value="{{ $stOpt }}" @selected(($seatTypeFilter ?? 'ALL') === $stOpt)>{{ $stOpt }}</option>
                    @endforeach
                </select>
            </form>

            <div class="overflow-x-auto">
            <table class="w-full min-w-[560px] text-left border-collapse">
                <thead>
                    <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                        <th class="py-2 px-3 font-medium">Mã</th>
                        <th class="py-2 px-3 font-medium">Ghế / Định dạng</th>
                        <th class="py-2 px-3 font-medium">Loại ngày / Giờ</th>
                        <th class="py-2 px-3 font-medium">Hiệu lực</th>
                        <th class="py-2 px-3 font-medium text-right">Giá vé</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($pricingRules as $rule)
                        @php $selected = $activeRule && $rule->ma_bang_gia === $activeRule->ma_bang_gia; @endphp
                        <tr onclick="window.location='{{ route('admin.pricing', ['rule' => $rule->ma_bang_gia, 'day_type' => $dayFilter ?? 'ALL', 'format' => $formatFilter ?? 'ALL', 'seat_type' => $seatTypeFilter ?? 'ALL', 'combo' => $activeCombo?->ma_combo, 'voucher' => $activeVoucher?->ma_voucher]) }}'" class="cursor-pointer {{ $selected ? 'bg-[#FFF1F3]' : 'hover:bg-slate-50' }}">
                            <td class="py-2.5 px-3 text-xs text-slate-500">{{ $rule->ma_bang_gia }}</td>
                            <td class="py-2.5 px-3 text-xs font-semibold text-[#141620]">{{ $rule->loai_ghe }} · {{ $rule->dinh_dang }}</td>
                            <td class="py-2.5 px-3 text-xs text-slate-600">{{ $rule->loai_ngay }} / {{ str_replace(':00', 'h', $rule->khung_gio) }}</td>
                            <td class="py-2.5 px-3 text-[11px] text-slate-500">
                                @if ($rule->hieu_luc_tu || $rule->hieu_luc_den)
                                    {{ $rule->hieu_luc_tu?->format('d/m') ?? '—' }} → {{ $rule->hieu_luc_den?->format('d/m/Y') ?? '∞' }}
                                @else
                                    Mặc định · {{ $rule->trang_thai ?? 'Đang áp dụng' }}
                                @endif
                            </td>
                            <td class="py-2.5 px-3 text-xs font-bold text-right text-[#141620] tabular-nums">{{ \App\Support\CgvFormat::vnd($rule->gia_co_ban) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-6 text-center text-xs text-slate-400">Không có mức giá nào khớp bộ lọc.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>

        @if ($activeRule)
        <form method="POST" action="{{ route('admin.pricing.post') }}" class="rounded-2xl bg-white p-5 space-y-3.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            @csrf
            <h2 class="text-base font-bold text-[#141620]">Chỉnh sửa {{ $activeRule->ma_bang_gia }}</h2>
            <p class="text-[11px] text-slate-400">Thay đổi chỉ tác động đơn mới, không làm sai lệch đơn đã thanh toán.</p>
            <input name="ma_bang_gia" value="{{ $activeRule->ma_bang_gia }}" readonly class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs font-semibold text-slate-700 outline-none" />

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Loại ghế</label>
                    <select name="loai_ghe" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        @foreach (['Thường', 'VIP', 'Sweetbox'] as $st)
                            <option value="{{ $st }}" {{ $activeRule->loai_ghe === $st ? 'selected' : '' }}>{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Định dạng</label>
                    <select name="dinh_dang" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        @foreach (['2D', '3D', 'IMAX', '4DX'] as $f)
                            <option value="{{ $f }}" {{ $activeRule->dinh_dang === $f ? 'selected' : '' }}>{{ $f }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Loại ngày</label>
                    <select name="loai_ngay" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        @foreach (['Ngày thường', 'Cuối tuần', 'Ngày lễ'] as $d)
                            <option value="{{ $d }}" {{ $activeRule->loai_ngay === $d ? 'selected' : '' }}>{{ $d }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Khung giờ</label>
                    <select name="khung_gio" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        @foreach (['Trước 17:00', 'Sau 17:00', 'Cả ngày'] as $t)
                            <option value="{{ $t }}" {{ $activeRule->khung_gio === $t ? 'selected' : '' }}>{{ $t }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Áp dụng từ ngày</label>
                    <input type="date" name="hieu_luc_tu" value="{{ $activeRule->hieu_luc_tu?->format('Y-m-d') ?? '' }}" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Đến ngày</label>
                    <input type="date" name="hieu_luc_den" value="{{ $activeRule->hieu_luc_den?->format('Y-m-d') ?? '' }}" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Giá cơ bản (VNĐ)</label>
                    <input name="gia_co_ban" value="{{ (int) $activeRule->gia_co_ban }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs font-semibold outline-none" />
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Trạng thái áp dụng</label>
                    <select name="trang_thai_gia" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        <option value="Đang áp dụng" @selected(($activeRule->trang_thai ?? 'Đang áp dụng') === 'Đang áp dụng')>Đang áp dụng</option>
                        <option value="Ngừng áp dụng" @selected(($activeRule->trang_thai ?? 'Đang áp dụng') === 'Ngừng áp dụng')>Ngừng áp dụng</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-[1.2fr_0.8fr_0.6fr] gap-2 pt-1">
                <button type="submit" name="action" value="save_rule" class="h-10 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">Lưu giá vé</button>
                <button type="submit" name="action" value="add_rule" class="h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">+ Thêm</button>
                <button type="submit" name="action" value="delete_rule" class="h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">Xóa</button>
            </div>
        </form>
        @endif
    </div>

    {{-- Bottom 2 Columns: Combos + Discount Vouchers --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
        <form method="POST" action="{{ route('admin.pricing.post') }}" enctype="multipart/form-data" class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            @csrf
            <input type="hidden" name="ma_combo" value="{{ $activeCombo?->ma_combo }}" />
            <h2 class="text-base font-bold text-[#141620]">Combo bắp nước</h2>

            <div class="overflow-x-auto">
            <table class="w-full min-w-[420px] text-left border-collapse">
                <thead>
                    <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                        <th class="py-2 px-3 font-medium">Mã</th>
                        <th class="py-2 px-3 font-medium">Combo</th>
                        <th class="py-2 px-3 font-medium text-right">Đơn giá</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($combos as $c)
                        <tr onclick="window.location='{{ route('admin.pricing', ['rule' => $activeRule?->ma_bang_gia, 'combo' => $c->ma_combo, 'voucher' => $activeVoucher?->ma_voucher]) }}'" class="cursor-pointer {{ $activeCombo && $c->ma_combo === $activeCombo->ma_combo ? 'bg-[#FFF1F3]/60' : 'hover:bg-slate-50' }}">
                            <td class="py-2 px-3 text-xs text-slate-500">{{ $c->ma_combo }}</td>
                            <td class="py-2 px-3 text-xs font-medium text-[#141620]">{{ $c->ten_combo }} · {{ $c->mo_ta }}</td>
                            <td class="py-2 px-3 text-xs font-bold text-right">{{ \App\Support\CgvFormat::vnd($c->don_gia) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            @if ($activeCombo)
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Tên combo</label>
                    <input name="ten_combo" value="{{ $activeCombo->ten_combo }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Đơn giá</label>
                    <input name="don_gia" value="{{ (int) $activeCombo->don_gia }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
            </div>

            <div class="space-y-1">
                <label class="text-[11px] text-slate-500 block">Mô tả</label>
                <input name="mo_ta" value="{{ $activeCombo->mo_ta }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 rounded-xl bg-[#F8F9FC] p-3 items-center">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Ảnh combo (URL)</label>
                    <input name="hinh_anh" value="{{ $activeCombo->hinh_anh }}" class="w-full h-8 px-2.5 bg-white rounded-lg text-[11px] outline-none" />
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Hoặc tải ảnh mới</label>
                    <input type="file" name="combo_image_file" accept="image/*" class="w-full text-[11px] text-slate-500 file:mr-2 file:h-8 file:px-2.5 file:rounded-lg file:border-0 file:bg-white file:text-[11px] file:font-semibold file:text-[#141620] cursor-pointer" />
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                @php $comboOn = $activeCombo->trang_thai === 'Đang bán'; @endphp
                <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-bold {{ $comboOn ? 'bg-[#EAF5EE] text-[#1F7A47]' : 'bg-slate-100 text-slate-500' }}">
                    <span class="size-1.5 rounded-full bg-current"></span>
                    {{ $activeCombo->trang_thai }}
                </span>
                <select name="trang_thai" class="h-8 px-2.5 bg-[#F3F5F9] rounded-lg text-xs font-semibold text-[#D92D43] outline-none cursor-pointer">
                    <option value="Đang bán" {{ $comboOn ? 'selected' : '' }}>Đang bán</option>
                    <option value="Ngừng bán" {{ !$comboOn ? 'selected' : '' }}>Ngừng bán</option>
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-[1.2fr_0.8fr_0.6fr] gap-2">
                <button type="submit" name="action" value="save_combo" class="h-10 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">Lưu combo</button>
                <button type="submit" name="action" value="add_combo" class="h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">+ Thêm</button>
                <button type="submit" name="action" value="delete_combo" class="h-10 rounded-xl bg-[#FFF1F3] hover:bg-[#ffe1e6] text-[#C6283B] text-xs font-semibold cursor-pointer">Xóa</button>
            </div>
            @endif
        </form>

        <form method="POST" action="{{ route('admin.pricing.post') }}" class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            @csrf
            <h2 class="text-base font-bold text-[#141620]">Mã giảm giá</h2>

            <div class="overflow-x-auto">
            <table class="w-full min-w-[420px] text-left border-collapse">
                <thead>
                    <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                        <th class="py-2 px-3 font-medium">Mã voucher</th>
                        <th class="py-2 px-3 font-medium">Giảm · Hạng áp dụng</th>
                        <th class="py-2 px-3 font-medium text-right">Hạn dùng</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($vouchers as $v)
                        <tr onclick="window.location='{{ route('admin.pricing', ['rule' => $activeRule?->ma_bang_gia, 'combo' => $activeCombo?->ma_combo, 'voucher' => $v->ma_voucher]) }}'" class="cursor-pointer {{ $activeVoucher && $v->ma_voucher === $activeVoucher->ma_voucher ? 'bg-[#FFF1F3]/60' : 'hover:bg-slate-50' }}">
                            <td class="py-2 px-3 text-xs font-semibold text-[#141620]">{{ $v->ma_voucher }}</td>
                            <td class="py-2 px-3 text-xs text-slate-600">{{ $v->hien_thi_giam }} · <span class="font-semibold">{{ $v->requiredTierLabel() }}</span></td>
                            <td class="py-2 px-3 text-xs font-semibold text-right">{{ $v->han_su_dung->format('d/m/Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            @if ($activeVoucher)
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Mã voucher</label>
                    <input name="ma_voucher" value="{{ $activeVoucher->ma_voucher }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs font-semibold outline-none" />
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Giá trị giảm</label>
                    <input name="hien_thi_giam" value="{{ $activeVoucher->hien_thi_giam }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Tiêu đề hiển thị</label>
                    <input name="tieu_de" value="{{ $activeVoucher->tieu_de }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Nhãn / Hạng áp dụng (Badge)</label>
                    <input name="badge" value="{{ $activeVoucher->badge }}" placeholder="VD: GOLD MEMBER, U22..." class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Loại giảm</label>
                    <select name="loai_giam" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        <option value="fixed" {{ $activeVoucher->loai_giam === 'fixed' ? 'selected' : '' }}>Số tiền cố định</option>
                        <option value="percent" {{ $activeVoucher->loai_giam === 'percent' ? 'selected' : '' }}>Phần trăm (%)</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Hạng tài khoản yêu cầu</label>
                    @php $reqTierVal = $activeVoucher->requiredTierCode(); @endphp
                    <select name="hang_yeu_cau" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        <option value="ALL" {{ $reqTierVal === 'ALL' ? 'selected' : '' }}>Mọi thành viên</option>
                        <option value="VIP" {{ $reqTierVal === 'VIP' ? 'selected' : '' }}>Chỉ dành riêng VIP</option>
                        <option value="GOLD" {{ $reqTierVal === 'GOLD' ? 'selected' : '' }}>Từ Gold Member / VIP</option>
                        <option value="U22" {{ $reqTierVal === 'U22' ? 'selected' : '' }}>Chỉ hội viên U22</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Hạn sử dụng</label>
                    <input name="han_su_dung" value="{{ $activeVoucher->han_su_dung->format('d/m/Y') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Đơn vé tối thiểu (VNĐ)</label>
                    <input name="don_toi_thieu" value="{{ (int) $activeVoucher->don_toi_thieu }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Số lượt còn lại</label>
                    <input name="so_luot_con_lai" value="{{ (int) $activeVoucher->so_luot_con_lai }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                </div>
            </div>

            <div class="space-y-1">
                <label class="text-[11px] text-slate-500 block">Điều kiện áp dụng (mỗi dòng 1 ý)</label>
                <textarea name="quy_tac_text" rows="2" class="w-full px-3 py-2 bg-[#F3F5F9] rounded-lg text-xs outline-none resize-none">{{ implode("\n", $activeVoucher->quy_tac ?? []) }}</textarea>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                @php $vOn = $activeVoucher->trang_thai === 'Còn hiệu lực'; @endphp
                <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-bold {{ $vOn ? 'bg-[#EAF5EE] text-[#1F7A47]' : 'bg-[#FFF1F3] text-[#C6283B]' }}">
                    <span class="size-1.5 rounded-full bg-current"></span>
                    {{ $activeVoucher->trang_thai }}
                </span>
                <select name="trang_thai" class="h-8 px-2.5 bg-[#F3F5F9] rounded-lg text-xs font-semibold text-[#D92D43] outline-none cursor-pointer">
                    <option value="Còn hiệu lực" {{ $vOn ? 'selected' : '' }}>Còn hiệu lực</option>
                    <option value="Ngừng áp dụng" {{ !$vOn ? 'selected' : '' }}>Ngừng áp dụng</option>
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-[1.2fr_0.8fr_0.6fr] gap-2">
                <button type="submit" name="action" value="save_voucher" class="h-10 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">Lưu voucher</button>
                <button type="submit" name="action" value="add_voucher" class="h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">+ Tạo mới</button>
                <button type="submit" name="action" value="delete_voucher" class="h-10 rounded-xl bg-[#FFF1F3] hover:bg-[#ffe1e6] text-[#C6283B] text-xs font-semibold cursor-pointer">Xóa</button>
            </div>
            @endif
        </form>
    </div>
</div>
@endsection
