@extends('layouts.workspace', ['mode' => 'admin'])

@section('title', 'Phòng chiếu & sơ đồ ghế — CGV Management')

@php
    $letters = str_split(substr('ABCDEFGHIJ', 0, $room?->so_hang ?? 10));
    $cols = range(1, $room?->so_cot ?? 12);
@endphp

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#141620]">Không gian chuẩn. Trải nghiệm tốt.</h1>
            <p class="text-xs text-slate-500 mt-0.5">Quản lý phòng chiếu và gán loại ghế trực quan.</p>
        </div>
        <div class="flex items-center gap-2.5">
            <button type="button" onclick="window.cgvOpenModal('cgv-cinema-manager-modal')" class="h-10 px-4 rounded-xl bg-white hover:bg-slate-50 shadow-xs text-[#141620] font-semibold text-xs cursor-pointer">
                Quản lý cụm rạp
            </button>
            <form method="POST" action="{{ route('admin.rooms.post') }}">
                @csrf
                <input type="hidden" name="action" value="add_room" />
                <input type="hidden" name="cinema_filter" value="{{ $cinemaFilter }}" />
                @if ($cinemaFilter !== 'ALL')
                    <input type="hidden" name="ma_rap" value="{{ $cinemaFilter }}" />
                @endif
                <button type="submit" class="h-10 px-5 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs cursor-pointer">
                    + Thêm phòng
                </button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-[0.75fr_1.65fr] gap-4">
        <form method="GET" action="{{ route('admin.rooms') }}" class="relative">
            <input type="hidden" name="cinema" value="{{ $cinemaFilter }}" />
            <input name="q" value="{{ $roomSearch }}" placeholder="Tìm mã / tên phòng..." class="w-full h-10 px-3.5 pr-9 bg-white rounded-xl text-xs shadow-xs outline-none" />
            <button type="submit" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 cursor-pointer"><x-icon name="search" class="size-3.5" /></button>
        </form>
        <form method="GET" action="{{ route('admin.rooms') }}">
            <input type="hidden" name="q" value="{{ $roomSearch }}" />
            <select name="cinema" onchange="this.form.submit()" class="w-full h-10 px-3 bg-white rounded-xl text-xs shadow-xs outline-none cursor-pointer">
                <option value="ALL" {{ $cinemaFilter === 'ALL' ? 'selected' : '' }}>Tất cả cụm rạp ({{ ($cinemas ?? collect())->count() }} rạp)</option>
                @foreach ($cinemas ?? [] as $cn)
                    <option value="{{ $cn->ma_rap }}" {{ $cinemaFilter === $cn->ma_rap ? 'selected' : '' }}>{{ $cn->ten_rap }} ({{ $cn->thanh_pho }})</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-[0.75fr_1.65fr] gap-5 items-start">
        <div class="space-y-4">
            <div class="rounded-2xl bg-white p-4 space-y-2 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <h2 class="text-sm font-bold text-[#141620] px-1">Phòng chiếu</h2>
                <div class="divide-y divide-black/[0.04]">
                    @foreach ($rooms as $r)
                        @php $active = $room && $r->ma_phong === $room->ma_phong; @endphp
                        <a href="{{ route('admin.rooms', ['room' => $r->ma_phong, 'q' => $roomSearch, 'cinema' => $cinemaFilter]) }}" class="block w-full text-left rounded-lg px-2.5 py-2.5 transition-colors {{ $active ? 'bg-[#FFF1F3]' : 'hover:bg-[#F7F8FC]' }}">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-bold text-[#141620]">{{ $r->ma_phong }} · {{ str_replace('CGV ', '', $r->rapChieu?->ten_rap ?? '') }}</span>
                                <span class="text-slate-500">{{ $r->dinh_dang_phong }} · {{ $r->so_ghe }} ghế</span>
                            </div>
                            <p class="text-[11px] font-medium mt-1 {{ $active ? 'text-[#D92D43]' : (str_contains($r->trang_thai, 'Bảo trì') ? 'text-amber-600' : 'text-[#1F7A47]') }}">
                                {{ $active ? 'Đang chọn' : $r->trang_thai }}
                            </p>
                        </a>
                    @endforeach
                </div>
            </div>

            @if ($room)
            <form method="POST" action="{{ route('admin.rooms.post') }}" class="rounded-2xl bg-white p-5 space-y-3.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                @csrf
                <input type="hidden" name="action" value="save_room" />
                <input type="hidden" name="cinema_filter" value="{{ $cinemaFilter }}" />
                <input type="hidden" name="cinema" value="{{ $cinemaFilter ?? 'ALL' }}" />
                <h2 class="text-sm font-bold text-[#141620]">Chi tiết phòng {{ $room->ma_phong }}</h2>

                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Cụm rạp</label>
                    <select name="ma_rap" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        @foreach ($cinemas ?? [] as $cn)
                            <option value="{{ $cn->ma_rap }}" {{ $room->ma_rap === $cn->ma_rap ? 'selected' : '' }}>{{ $cn->ten_rap }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Mã phòng</label>
                    <input name="ma_phong" value="{{ $room->ma_phong }}" readonly class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Tên phòng</label>
                    <input name="ten_phong" value="{{ $room->ten_phong }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Định dạng</label>
                    <select name="dinh_dang_phong" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        @foreach (['2D', '3D', 'IMAX', '4DX'] as $f)
                            <option value="{{ $f }}" {{ $room->dinh_dang_phong === $f ? 'selected' : '' }}>{{ $f }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Trạng thái</label>
                    <select name="trang_thai" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        @foreach (['Hoạt động', 'Bảo trì ghế E3', 'Tạm đóng'] as $s)
                            <option value="{{ $s }}" {{ $room->trang_thai === $s ? 'selected' : '' }}>{{ $s }}</option>
                        @endforeach
                    </select>
                </div>
                <p class="text-[11px] text-slate-400">{{ $room->so_ghe }} ghế / {{ $room->so_hang }} hàng × {{ $room->so_cot }} cột</p>

                <div class="grid grid-cols-1 sm:grid-cols-[1.5fr_0.75fr] gap-2.5 pt-1">
                    <button type="submit" name="action" value="save_room" class="h-10 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">Lưu phòng</button>
                    <button type="button" onclick="window.cgvOpenSystemModal('delete-room', () => document.getElementById('admin-delete-room-form')?.submit())" class="h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">Xóa</button>
                </div>
            </form>
            <form id="admin-delete-room-form" method="POST" action="{{ route('admin.rooms.post') }}" class="hidden">
                @csrf
                <input type="hidden" name="action" value="delete_room" />
                <input type="hidden" name="ma_phong" value="{{ $room->ma_phong }}" />
            </form>
            @endif
        </div>

        @if ($room)
        <div class="rounded-2xl bg-white p-5 space-y-5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-bold text-[#141620]">Sơ đồ ghế · {{ $room->ten_phong }}</h2>
                <span class="text-xs text-slate-400">{{ $room->so_hang }} hàng × {{ $room->so_cot }} cột</span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @foreach ([
                    ['id' => 'regular', 'label' => 'Thường', 'chip' => 'bg-[#F3F5F9] text-[#141620]', 'dot' => 'bg-white'],
                    ['id' => 'vip', 'label' => 'VIP', 'chip' => 'bg-[#FFF4E4] text-[#9A5D10]', 'dot' => 'bg-[#F7DCAA]'],
                    ['id' => 'sweetbox', 'label' => 'Sweetbox', 'chip' => 'bg-[#FFF1F3] text-[#C6283B]', 'dot' => 'bg-[#FAD1D8]'],
                    ['id' => 'maintenance', 'label' => '× Bảo trì', 'chip' => 'bg-[#F2F4F8] text-slate-600', 'dot' => 'bg-slate-200'],
                ] as $b)
                    <button type="button" data-brush-btn="{{ $b['id'] }}" class="h-8 px-3.5 rounded-full text-xs font-semibold inline-flex items-center gap-1.5 transition-all cursor-pointer {{ $b['chip'] }} {{ $brush === $b['id'] ? 'ring-2 ring-[#D92D43]/40' : 'opacity-80 hover:opacity-100' }}">
                        <span class="size-2.5 rounded-sm {{ $b['dot'] }}"></span>
                        {{ $b['label'] }}
                    </button>
                @endforeach
                <button type="button" id="paint-active-row-btn" class="ml-auto h-8 px-4 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">
                    Tô hàng D
                </button>
            </div>

            <div class="h-[3px] w-full rounded-full bg-slate-200"></div>

            <form method="POST" action="{{ route('admin.rooms.post') }}" id="paint-seat-form" class="space-y-1.5 overflow-x-auto pb-1">
                @csrf
                <input type="hidden" name="action" value="paint_seat" />
                <input type="hidden" name="ma_phong" value="{{ $room->ma_phong }}" />
                <input type="hidden" name="cinema_filter" value="{{ $cinemaFilter }}" />
                <input type="hidden" name="brush" id="active-brush-input" value="{{ $brush }}" />
                <input type="hidden" name="seat_code" id="paint-seat-code-input" value="" />

                @foreach ($letters as $row)
                    <div class="flex items-center gap-1.5 min-w-[540px]">
                        <button type="button" data-row-letter="{{ $row }}" onclick="window.cgvPaintRow('{{ $row }}')" title="Tô cả hàng {{ $row }}" class="w-5 h-7 rounded text-[11px] font-bold text-slate-500 hover:bg-[#FFF1F3] hover:text-[#D92D43] text-center cursor-pointer transition-colors">{{ $row }}</button>
                        <div class="grid gap-1.5 flex-1" style="grid-template-columns: repeat({{ count($cols) }}, minmax(0, 1fr));">
                            @foreach ($cols as $col)
                                @php
                                    $code = $row.$col;
                                    $cell = $seatMap[$code] ?? ['type' => 'Thường', 'status' => 'Hoạt động'];
                                    $isMaint = $cell['status'] === 'Bảo trì';
                                    $cls = $isMaint
                                        ? 'bg-[#E9ECF3] text-slate-500'
                                        : ($cell['type'] === 'VIP'
                                            ? 'bg-[#FFF4E4] text-[#8E5611]'
                                            : ($cell['type'] === 'Sweetbox' ? 'bg-[#FFF1F3] text-[#B92A3D]' : 'bg-[#F8FAFC] hover:bg-[#EEF2F7] text-slate-600'));
                                @endphp
                                <button type="button" onclick="document.getElementById('paint-seat-code-input').value='{{ $code }}'; document.getElementById('paint-seat-form').submit();" class="h-7 rounded-md text-[10px] font-semibold transition-colors cursor-pointer {{ $cls }}">
                                    {{ $isMaint ? '×' : $code }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </form>

            <p class="text-[11px] text-slate-400">Chọn cọ loại ghế phía trên rồi nhấp vào từng ghế (hoặc chữ cái hàng) để cập nhật ngay vào CSDL.</p>

            <form method="POST" action="{{ route('admin.rooms.post') }}" class="pt-2 space-y-2">
                @csrf
                <input type="hidden" name="ma_phong" value="{{ $room->ma_phong }}" />
                <input type="hidden" name="cinema_filter" value="{{ $cinemaFilter }}" />
                <span class="text-[11px] text-slate-500 block">Cấu hình kích thước lưới thực tế (A–J · tối đa 10 hàng × 16 cột)</span>
                <div class="grid grid-cols-1 sm:grid-cols-[1fr_1fr_auto_auto] gap-2.5">
                    <select name="so_hang" class="h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs font-medium text-[#141620] outline-none cursor-pointer">
                        @foreach (range(4, 10) as $rc)
                            <option value="{{ $rc }}" {{ (int) $room->so_hang === $rc ? 'selected' : '' }}>{{ $rc }} hàng (A–{{ substr('ABCDEFGHIJ', $rc - 1, 1) }})</option>
                        @endforeach
                    </select>
                    <select name="so_cot" class="h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs font-medium text-[#141620] outline-none cursor-pointer">
                        @foreach (range(6, 16) as $cc)
                            <option value="{{ $cc }}" {{ (int) $room->so_cot === $cc ? 'selected' : '' }}>{{ $cc }} cột</option>
                        @endforeach
                    </select>
                    <button type="submit" name="action" value="resize_grid" class="h-9 px-4 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">
                        Cập nhật lưới
                    </button>
                    <button type="submit" name="action" value="reset_grid" class="h-9 px-4 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">
                        Mặc định 10×12
                    </button>
                </div>
            </form>
        </div>
        @endif
    </div>
</div>

{{-- Cinema CRUD Modal --}}
<div id="cgv-cinema-manager-modal" data-cgv-modal class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-black/45">
    <div data-cgv-backdrop class="absolute inset-0"></div>
    <div class="relative z-10 w-full max-w-2xl rounded-2xl bg-white text-[#141620] p-6 shadow-2xl space-y-4 max-h-[85vh] overflow-y-auto">
        <div class="flex items-start justify-between gap-2">
            <div>
                <h3 class="text-base font-bold">Quản lý cụm rạp trên hệ thống</h3>
                <p class="text-xs text-slate-500 mt-0.5">Thêm, sửa địa chỉ, thành phố và phụ thu rạp (VNĐ/vé: số dương tăng giá, số âm giảm giá, 0 không phụ thu).</p>
            </div>
            <button type="button" onclick="window.cgvCloseModal('cgv-cinema-manager-modal')" class="text-slate-400 hover:text-slate-700 px-1 cursor-pointer">✕</button>
        </div>

        <div class="space-y-3">
            @foreach ($cinemas as $cn)
                <form method="POST" action="{{ route('admin.rooms.post') }}" class="rounded-xl bg-[#F8F9FC] p-3.5 space-y-2.5">
                    @csrf
                    <input type="hidden" name="ma_rap" value="{{ $cn->ma_rap }}" />
                    <div class="grid grid-cols-1 sm:grid-cols-[0.55fr_1fr_0.9fr] gap-2">
                        <div class="space-y-1">
                            <label class="block text-[10px] font-medium text-slate-500">Mã rạp</label>
                            <input value="{{ $cn->ma_rap }}" readonly class="w-full h-9 px-2.5 bg-white rounded-lg text-xs font-bold text-slate-500 outline-none" />
                        </div>
                        <div class="space-y-1">
                            <label class="block text-[10px] font-medium text-slate-500">Tên cụm rạp</label>
                            <input name="ten_rap" value="{{ $cn->ten_rap }}" class="w-full h-9 px-2.5 bg-white rounded-lg text-xs font-semibold outline-none" />
                        </div>
                        <div class="space-y-1">
                            <label class="block text-[10px] font-medium text-slate-500">Thành phố</label>
                            <input name="thanh_pho" value="{{ $cn->thanh_pho }}" class="w-full h-9 px-2.5 bg-white rounded-lg text-xs outline-none" />
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-[1.25fr_0.65fr_0.6fr_auto_auto] gap-2 items-end">
                        <div class="space-y-1">
                            <label class="block text-[10px] font-medium text-slate-500">Địa chỉ rạp</label>
                            <input name="dia_chi" value="{{ $cn->dia_chi }}" placeholder="Địa chỉ rạp" class="w-full h-9 px-2.5 bg-white rounded-lg text-xs outline-none" />
                        </div>
                        <div class="space-y-1">
                            <label class="block text-[10px] font-medium text-slate-500">Hotline</label>
                            <input name="so_dien_thoai" value="{{ $cn->so_dien_thoai }}" placeholder="Hotline" class="w-full h-9 px-2.5 bg-white rounded-lg text-xs outline-none" />
                        </div>
                        <div class="space-y-1">
                            <label class="block text-[10px] font-medium text-slate-500">Phụ thu rạp (đ/vé)</label>
                            <input name="phu_thu_rap" type="number" value="{{ (int) $cn->phu_thu_rap }}" placeholder="0" title="Phụ thu rạp (VNĐ/vé)" class="w-full h-9 px-2.5 bg-white rounded-lg text-xs font-semibold outline-none tabular-nums" />
                        </div>
                        <button type="submit" name="action" value="save_cinema" class="h-9 px-3.5 rounded-lg bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">Lưu</button>
                        <button type="submit" name="action" value="delete_cinema" class="h-9 px-3 rounded-lg bg-[#FFF1F3] hover:bg-[#ffe1e6] text-[#C6283B] text-xs font-semibold cursor-pointer">Xóa</button>
                    </div>
                </form>
            @endforeach
        </div>

        <form method="POST" action="{{ route('admin.rooms.post') }}" class="flex justify-end pt-1">
            @csrf
            <input type="hidden" name="action" value="add_cinema" />
            <button type="submit" class="h-10 px-5 rounded-xl bg-[#141620] hover:bg-[#23273a] text-white text-xs font-semibold cursor-pointer">
                + Thêm cụm rạp mới
            </button>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const brushBtns = document.querySelectorAll('[data-brush-btn]');
    function selectBrush(id) {
        document.getElementById('active-brush-input').value = id;
        brushBtns.forEach((b) => {
            const active = b.dataset.brushBtn === id;
            b.classList.toggle('ring-2', active);
            b.classList.toggle('ring-[#D92D43]/40', active);
            b.classList.toggle('opacity-80', !active);
        });
    }
    brushBtns.forEach((b) => b.addEventListener('click', () => selectBrush(b.dataset.brushBtn)));
    window.cgvPaintRow = function (rowLetter) {
        document.getElementById('paint-seat-code-input').value = rowLetter;
        document.getElementById('paint-seat-form').submit();
    };
    document.getElementById('paint-active-row-btn')?.addEventListener('click', () => {
        window.cgvPaintRow('D');
    });
</script>
@endpush
