@extends('layouts.workspace', ['mode' => 'admin'])

@section('title', 'Phim & lịch chiếu — CGV Management')

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#141620]">Phim hay. Lịch chiếu tối ưu.</h1>
            <p class="text-xs text-slate-500 mt-0.5">Quản lý danh mục phim và kiểm tra xung đột trước khi công bố.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <form method="POST" action="{{ route('admin.movies.post') }}">
                @csrf
                <input type="hidden" name="action" value="toggle_auto_classify_movies" />
                <input type="hidden" name="movie" value="{{ $selectedMovie?->ma_phim }}" />
                <input type="hidden" name="q" value="{{ $search }}" />
                <input type="hidden" name="status" value="{{ $statusFilter }}" />
                <input type="hidden" name="format" value="{{ $formatFilter }}" />
                <button
                    id="toggle-auto-classify-btn"
                    type="submit"
                    class="h-10 px-4 rounded-xl text-xs font-semibold inline-flex items-center gap-2 transition-colors cursor-pointer {{ ($autoClassifyEnabled ?? false) ? 'bg-[#EAF5EE] text-[#1F7A47] hover:bg-[#dcf0e3]' : 'bg-white text-slate-600 hover:bg-slate-100 shadow-xs' }}"
                    title="Tự động phân loại Đang chiếu / Sắp chiếu theo ngày khởi chiếu (trừ phim đã loại bỏ)"
                >
                    <span class="size-2 rounded-full {{ ($autoClassifyEnabled ?? false) ? 'bg-[#1F7A47]' : 'bg-slate-300' }}"></span>
                    <span>Tự phân loại theo ngày: {{ ($autoClassifyEnabled ?? false) ? 'Bật' : 'Tắt' }}</span>
                </button>
            </form>

            <form method="POST" action="{{ route('admin.movies.post') }}">
                @csrf
                <input type="hidden" name="action" value="add_movie" />
                <button type="submit" class="h-10 px-5 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs cursor-pointer">
                    + Thêm phim mới
                </button>
            </form>
        </div>
    </div>

    <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
        <form method="GET" action="{{ route('admin.movies') }}" class="grid grid-cols-1 md:grid-cols-[1.6fr_0.7fr_0.7fr] gap-3">
            <div class="relative">
                <input name="q" value="{{ $search }}" placeholder="Tìm tên phim hoặc mã phim..." class="w-full h-10 px-3.5 pr-9 bg-[#F3F5F9] rounded-xl text-xs outline-none" />
                <button type="submit" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 cursor-pointer"><x-icon name="search" class="size-3.5" /></button>
            </div>
            <select name="status" onchange="this.form.submit()" class="h-10 px-3 bg-[#F3F5F9] rounded-xl text-xs outline-none cursor-pointer">
                <option value="Đang chiếu" {{ $statusFilter === 'Đang chiếu' ? 'selected' : '' }}>Đang chiếu</option>
                <option value="Sắp chiếu" {{ $statusFilter === 'Sắp chiếu' ? 'selected' : '' }}>Sắp chiếu</option>
                <option value="Tất cả" {{ $statusFilter === 'Tất cả' ? 'selected' : '' }}>Tất cả trạng thái</option>
            </select>
            <select name="format" onchange="this.form.submit()" class="h-10 px-3 bg-[#F3F5F9] rounded-xl text-xs outline-none cursor-pointer">
                <option value="Tất cả định dạng" {{ $formatFilter === 'Tất cả định dạng' ? 'selected' : '' }}>Tất cả định dạng</option>
                <option value="2D" {{ $formatFilter === '2D' ? 'selected' : '' }}>2D</option>
                <option value="3D" {{ $formatFilter === '3D' ? 'selected' : '' }}>3D</option>
                <option value="IMAX" {{ $formatFilter === 'IMAX' ? 'selected' : '' }}>IMAX</option>
                <option value="4DX" {{ $formatFilter === '4DX' ? 'selected' : '' }}>4DX</option>
            </select>
        </form>

        <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[650px]">
            <thead>
                <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                    <th class="py-2.5 px-3 font-medium">Mã phim</th>
                    <th class="py-2.5 px-3 font-medium">Tên phim</th>
                    <th class="py-2.5 px-3 font-medium">Thể loại</th>
                    <th class="py-2.5 px-3 font-medium">Thời lượng</th>
                    <th class="py-2.5 px-3 font-medium">Nhãn tuổi</th>
                    <th class="py-2.5 px-3 font-medium">Khởi chiếu</th>
                    <th class="py-2.5 px-3 font-medium">Trạng thái</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($movies as $mv)
                    @php
                        $active = $selectedMovie && $mv->ma_phim === $selectedMovie->ma_phim;
                        $mvUrl = route('admin.movies', ['movie' => $mv->ma_phim, 'q' => $search, 'status' => $statusFilter, 'format' => $formatFilter]);
                    @endphp
                    <tr onclick="window.cgvSelectAdminMovie(@js($mvUrl))" class="cursor-pointer {{ $active ? 'bg-[#FFF1F3]' : 'hover:bg-slate-50' }}">
                        <td class="py-2.5 px-3 text-xs text-slate-500">{{ $mv->ma_phim }}</td>
                        <td class="py-2.5 px-3 text-xs font-bold text-[#141620]">
                            {{ $mv->ten_phim }}
                            @if (($pinnedHeroCode ?? 'AUTO') === strtoupper($mv->ma_phim))
                                <span class="ml-1 text-[10px] font-semibold text-[#D92D43]">· Hero #1</span>
                            @endif
                        </td>
                        <td class="py-2.5 px-3 text-xs text-slate-600">{{ $mv->the_loai }}</td>
                        <td class="py-2.5 px-3 text-xs text-slate-600">{{ $mv->thoi_luong }} phút</td>
                        <td class="py-2.5 px-3 text-xs font-semibold text-slate-700">{{ $mv->nhan_do_tuoi }}</td>
                        <td class="py-2.5 px-3 text-xs text-slate-600">{{ $mv->ngay_khoi_chieu->format('d/m/Y') }}</td>
                        <td class="py-2.5 px-3 text-xs">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-semibold {{ $mv->trang_thai === 'Ngừng chiếu' ? 'text-slate-500' : ($mv->trang_thai === 'Sắp chiếu' ? 'text-amber-700' : 'text-[#1F7A47]') }}">
                                    {{ $mv->trang_thai }}
                                </span>
                                @if (($autoClassifyEnabled ?? false) || $mv->loai_bo_tu_phan_loai)
                                    @php $mvExcluded = $mv->isExcludedFromAutoClassify(); @endphp
                                    <form method="POST" action="{{ route('admin.movies.post') }}" onclick="event.stopPropagation()" class="inline-flex items-center gap-1">
                                        @csrf
                                        <input type="hidden" name="action" value="toggle_movie_auto_exclude" />
                                        <input type="hidden" name="ma_phim" value="{{ $mv->ma_phim }}" />
                                        <input type="hidden" name="q" value="{{ $search }}" />
                                        <input type="hidden" name="status" value="{{ $statusFilter }}" />
                                        <input type="hidden" name="format" value="{{ $formatFilter }}" />
                                        <button
                                            type="submit"
                                            title="{{ $mvExcluded ? 'Đang chỉ định riêng — bấm để bật lại tự phân loại theo ngày' : 'Đang tự phân loại theo ngày — bấm để loại bỏ khỏi tự phân loại' }}"
                                            class="rounded-full px-2 py-0.5 text-[10px] font-semibold cursor-pointer transition-colors {{ $mvExcluded ? 'bg-amber-100 text-amber-800 hover:bg-amber-200' : 'bg-[#F2F4F8] text-slate-600 hover:bg-slate-200' }}"
                                        >
                                            {{ $mvExcluded ? 'Chỉ định riêng ↺' : 'Tự động · Loại bỏ' }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="py-6 text-center text-xs text-slate-400">Không tìm thấy phim phù hợp bộ lọc.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-[1.35fr_0.95fr] gap-5 items-start">
        {{-- Lập lịch chiếu & Trạng thái mở bán (VH01) --}}
        <div class="rounded-2xl bg-white p-5 space-y-3.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-bold text-[#141620]">Lập lịch chiếu</h2>
                    <span id="sched-count-badge" class="rounded-full bg-[#F3F5F9] px-2.5 py-0.5 text-[10px] font-bold text-slate-600">
                        {{ $scheduleRows->count() }} suất
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    @if ($selectedMovie)
                        <button
                            type="button"
                            id="sched-only-selected-btn"
                            data-movie-code="{{ $selectedMovie->ma_phim }}"
                            class="h-7 px-2.5 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer {{ ($schedMovieFilter ?? 'ALL') === $selectedMovie->ma_phim ? 'bg-[#FFF1F3] text-[#D92D43]' : 'bg-[#F3F5F9] text-slate-600 hover:bg-slate-200' }}"
                        >
                            Chỉ phim {{ $selectedMovie->ma_phim }}
                        </button>
                    @endif
                    <button
                        type="button"
                        id="sched-reset-filters-btn"
                        class="hidden h-7 px-2.5 rounded-lg bg-[#F3F5F9] hover:bg-slate-200 text-[11px] font-semibold text-slate-600 cursor-pointer"
                    >
                        Xóa lọc
                    </button>
                </div>
            </div>

            {{-- Thanh tìm kiếm & lọc đa chiều (Phim / Rạp / Phòng / Ngày / Trạng thái) --}}
            <div class="space-y-2 rounded-xl bg-[#F8F9FC] p-3">
                <div class="relative">
                    <input
                        id="sched-search-input"
                        value="{{ $schedSearch ?? '' }}"
                        placeholder="Tìm nhanh mã suất (SC-...), tên phim, phòng, rạp..."
                        class="w-full h-9 px-3 pr-8 bg-white rounded-lg text-xs outline-none"
                    />
                    <x-icon name="search" class="size-3.5 text-slate-400 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
                    <select id="sched-filter-movie" aria-label="Lọc suất theo phim" class="w-full h-8 px-2.5 bg-white rounded-lg text-[11px] outline-none cursor-pointer">
                        <option value="ALL" @selected(($schedMovieFilter ?? 'ALL') === 'ALL')>Tất cả phim</option>
                        @foreach ($allMovies ?? $movies as $mvOpt)
                            <option value="{{ $mvOpt->ma_phim }}" @selected(($schedMovieFilter ?? 'ALL') === $mvOpt->ma_phim)>{{ $mvOpt->ma_phim }} · {{ $mvOpt->ten_phim }}</option>
                        @endforeach
                    </select>

                    <select id="sched-filter-cinema" aria-label="Lọc suất theo rạp" class="w-full h-8 px-2.5 bg-white rounded-lg text-[11px] outline-none cursor-pointer">
                        <option value="ALL" @selected(($cinemaFilter ?? 'ALL') === 'ALL')>Tất cả rạp</option>
                        @foreach ($cinemas ?? [] as $rap)
                            <option value="{{ $rap->ma_rap }}" @selected(($cinemaFilter ?? 'ALL') === $rap->ma_rap || ($cinemaFilter ?? 'ALL') === $rap->ten_rap)>{{ str_replace('CGV ', '', $rap->ten_rap) }}</option>
                        @endforeach
                    </select>

                    <select id="sched-filter-room" aria-label="Lọc suất theo phòng" class="w-full h-8 px-2.5 bg-white rounded-lg text-[11px] outline-none cursor-pointer">
                        <option value="ALL" @selected(($schedRoomFilter ?? 'ALL') === 'ALL')>Tất cả phòng</option>
                        @foreach ($rooms as $rm)
                            <option value="{{ $rm->ma_phong }}" @selected(($schedRoomFilter ?? 'ALL') === $rm->ma_phong)>{{ $rm->ma_phong }} · {{ $rm->dinh_dang_phong }}</option>
                        @endforeach
                    </select>

                    <select id="sched-filter-date" aria-label="Lọc suất theo ngày" class="w-full h-8 px-2.5 bg-white rounded-lg text-[11px] outline-none cursor-pointer">
                        <option value="ALL" @selected(($schedDateFilter ?? 'ALL') === 'ALL')>Tất cả ngày</option>
                        @foreach ($scheduleDates ?? [] as $ymd)
                            <option value="{{ $ymd }}" @selected(($schedDateFilter ?? 'ALL') === $ymd)>{{ \Carbon\Carbon::parse($ymd)->format('d/m/Y') }}</option>
                        @endforeach
                    </select>

                    <select id="sched-filter-status" aria-label="Lọc suất theo trạng thái" class="w-full h-8 px-2.5 bg-white rounded-lg text-[11px] outline-none cursor-pointer col-span-2 sm:col-span-1">
                        <option value="ALL" @selected(($showStatusFilter ?? 'ALL') === 'ALL')>Mọi trạng thái</option>
                        <option value="Mở bán" @selected(($showStatusFilter ?? 'ALL') === 'Mở bán')>Đang mở bán</option>
                        <option value="Ngừng mở bán" @selected(($showStatusFilter ?? 'ALL') === 'Ngừng mở bán')>Ngừng mở bán</option>
                    </select>
                </div>
            </div>

            <div id="sched-rows-list" class="divide-y divide-black/[0.04] max-h-[300px] overflow-y-auto">
                @forelse ($scheduleRows as $st)
                    @php
                        $sel = $st->ma_suat === $selectedScheduleId;
                        $searchBlob = mb_strtolower(implode(' ', array_filter([
                            $st->ma_suat,
                            $st->ma_phim,
                            $st->phim?->ten_phim,
                            $st->phongChieu?->rapChieu?->ten_rap,
                            $st->phongChieu?->ten_phong,
                            $st->ma_phong,
                            $st->dinh_dang_chieu,
                            $st->ngay_chieu?->format('d/m/Y'),
                        ])));
                    @endphp
                    <div
                        data-sched-item="1"
                        data-movie="{{ $st->ma_phim }}"
                        data-cinema="{{ $st->phongChieu?->ma_rap ?? '' }}"
                        data-cinema-name="{{ $st->phongChieu?->rapChieu?->ten_rap ?? '' }}"
                        data-room="{{ $st->ma_phong }}"
                        data-date="{{ $st->ngay_chieu?->format('Y-m-d') ?? '' }}"
                        data-status="{{ $st->trang_thai }}"
                        data-search="{{ $searchBlob }}"
                        class="rounded-lg px-3 py-2.5 flex items-center justify-between gap-3 transition-colors {{ $sel ? 'bg-[#FFF1F3]' : 'hover:bg-[#F7F8FC]' }}"
                    >
                        <a href="{{ route('admin.movies', ['movie' => $st->ma_phim, 'schedule' => $st->ma_suat, 'cinema' => $cinemaFilter ?? 'ALL', 'sched_status_filter' => $showStatusFilter ?? 'ALL']) }}" class="flex items-center gap-3 flex-1 min-w-0">
                            <div class="shrink-0">
                                <p class="text-sm font-extrabold text-[#141620]">{{ $st->bat_dau->format('H:i') }}</p>
                                <p class="text-[10px] text-slate-400">{{ $st->ket_thuc->format('H:i') }} · {{ $st->ngay_chieu->format('d/m') }}</p>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-[#141620] truncate">{{ $st->ma_suat }} · {{ $st->phim?->ten_phim }}</p>
                                <p class="text-[11px] text-slate-500 truncate">{{ $st->phongChieu?->rapChieu?->ten_rap }} · {{ $st->phongChieu?->ten_phong }} · {{ $st->dinh_dang_chieu }}</p>
                            </div>
                        </a>
                        <form method="POST" action="{{ route('admin.movies.post') }}" class="shrink-0 flex items-center gap-2">
                            @csrf
                            <input type="hidden" name="action" value="toggle_showtime_status" />
                            <input type="hidden" name="ma_suat" value="{{ $st->ma_suat }}" />
                            <button type="submit" class="rounded-full px-2.5 py-1 text-[10px] font-bold cursor-pointer {{ $st->trang_thai === 'Mở bán' ? 'bg-[#EAF5EE] text-[#1F7A47]' : 'bg-slate-200 text-slate-600' }}">
                                {{ $st->trang_thai }}
                            </button>
                        </form>
                    </div>
                @empty
                    <p class="py-6 text-center text-xs text-slate-400">Chưa có suất chiếu nào.</p>
                @endforelse
                <p id="sched-empty-filtered" class="hidden py-6 text-center text-xs text-slate-400">Không tìm thấy suất chiếu phù hợp bộ lọc.</p>
            </div>

            @php
                $formSchedMovie = request()->filled('schedule') && $selectedSchedule
                    ? $selectedSchedule->ma_phim
                    : ($selectedMovie?->ma_phim ?? $selectedSchedule?->ma_phim ?? 'PH01');
            @endphp
            <form method="POST" action="{{ route('admin.movies.post') }}" class="space-y-3 pt-2">
                @csrf
                @if (! empty($selectedSchedule))
                    <input type="hidden" name="edit_ma_suat" value="{{ $selectedSchedule->ma_suat }}" />
                    <input type="hidden" name="ma_suat" value="{{ $selectedSchedule->ma_suat }}" />
                @endif

                <div class="space-y-1">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="text-[11px] text-slate-500 block">Phim lập lịch</label>
                        @if (! empty($selectedSchedule))
                            <span class="text-[10px] text-slate-400">Đang chọn sửa: <strong class="text-[#141620]">{{ $selectedSchedule->ma_suat }}</strong></span>
                        @endif
                    </div>
                    <select name="sched_movie" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        @foreach ($allMovies ?? $movies as $mvOpt)
                            <option value="{{ $mvOpt->ma_phim }}" @selected(old('sched_movie', $formSchedMovie) === $mvOpt->ma_phim)>
                                {{ $mvOpt->ma_phim }} · {{ $mvOpt->ten_phim }} ({{ $mvOpt->thoi_luong }} phút · {{ $mvOpt->trang_thai }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Phòng chiếu (Rạp)</label>
                        <select name="sched_room" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                            @foreach ($rooms as $r)
                                <option value="{{ $r->ma_phong }}" {{ old('sched_room', $selectedSchedule?->ma_phong ?? 'P03') === $r->ma_phong ? 'selected' : '' }}>
                                    {{ $r->ma_phong }} · {{ $r->dinh_dang_phong }} ({{ str_replace('CGV ', '', $r->rapChieu?->ten_rap ?? 'Hùng Vương') }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Ngày chiếu</label>
                        <input name="sched_date" value="{{ old('sched_date', $selectedSchedule?->ngay_chieu?->format('d/m/Y') ?? now('Asia/Ho_Chi_Minh')->addDay()->format('d/m/Y')) }}" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Giờ bắt đầu</label>
                        <input name="sched_time" value="{{ old('sched_time', $selectedSchedule?->bat_dau?->format('H:i') ?? '22:15') }}" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Định dạng suất chiếu</label>
                        <select name="sched_format" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                            @foreach (['2D Phụ đề', '3D', 'IMAX', '4DX'] as $fmtOpt)
                                <option value="{{ $fmtOpt }}" @selected(old('sched_format', $selectedSchedule?->dinh_dang_chieu ?? '') === $fmtOpt)>{{ $fmtOpt }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Trạng thái mở bán</label>
                        <select name="sched_status" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                            <option value="Mở bán" @selected(old('sched_status', $selectedSchedule?->trang_thai ?? 'Mở bán') === 'Mở bán')>Mở bán</option>
                            <option value="Ngừng mở bán" @selected(old('sched_status', $selectedSchedule?->trang_thai ?? 'Mở bán') === 'Ngừng mở bán')>Ngừng mở bán</option>
                        </select>
                    </div>
                </div>

                @php $okSched = $conflictStatus['ok'] ?? true; @endphp
                <div class="rounded-lg px-3 py-2 text-[11px] font-semibold {{ $okSched ? 'bg-[#EAF5EE] text-[#1F7A47]' : 'bg-[#FFF4E4] text-[#A86512]' }}">
                    {{ $conflictStatus['message'] ?? '✓ Kiểm tra xung đột RB1 (+'.($siteSettings['cleanupMinutes'] ?? 15).' phút dọn phòng) & tương thích thiết bị' }}
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-2.5">
                    <button type="submit" name="action" value="check_schedule" class="h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">
                        Kiểm tra xung đột
                    </button>
                    @if (! empty($selectedSchedule))
                        <button type="submit" name="action" value="update_schedule" class="h-10 rounded-xl bg-[#141620] hover:bg-slate-800 text-white text-xs font-semibold cursor-pointer">
                            Cập nhật {{ $selectedSchedule->ma_suat }}
                        </button>
                        <button type="submit" name="action" value="delete_schedule" class="h-10 rounded-xl bg-[#FFF1F3] hover:bg-[#ffe1e6] text-[#C6283B] text-xs font-semibold cursor-pointer">
                            Xóa {{ $selectedSchedule->ma_suat }}
                        </button>
                    @endif
                    <button type="submit" name="action" value="publish_schedule" class="h-10 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">
                        Công bố lịch mới
                    </button>
                </div>
            </form>
        </div>

        {{-- Hồ sơ phim --}}
        @if ($selectedMovie)
        <form id="admin-movie-form" method="POST" action="{{ route('admin.movies.post') }}" enctype="multipart/form-data" class="rounded-2xl bg-white p-5 space-y-3.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            @csrf
            <input type="hidden" name="ma_phim" value="{{ $selectedMovie->ma_phim }}" />
            @php $isPinnedHero = ($pinnedHeroCode ?? 'AUTO') === strtoupper($selectedMovie->ma_phim); @endphp
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-bold text-[#141620]">Hồ sơ phim · {{ $selectedMovie->ma_phim }}</h2>
                <button
                    type="submit"
                    name="action"
                    value="{{ $isPinnedHero ? 'unpin_hero_movie' : 'pin_hero_movie' }}"
                    class="h-8 px-3 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer {{ $isPinnedHero ? 'bg-[#FFF1F3] text-[#D92D43]' : 'bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620]' }}"
                >
                    {{ $isPinnedHero ? '★ Đang đứng đầu Hero (Bỏ ghim)' : 'Ghim lên đầu Hero' }}
                </button>
            </div>

            <div class="space-y-1">
                <label class="text-[11px] text-slate-500 block">Tên phim</label>
                <input name="ten_phim" value="{{ $selectedMovie->ten_phim }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
            </div>

            <div class="space-y-1">
                <label class="text-[11px] text-slate-500 block">Khẩu hiệu Hero (Tagline)</label>
                <input name="tagline" value="{{ $selectedMovie->tagline }}" placeholder="Câu giới thiệu ngắn trên banner..." class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Thể loại</label>
                    <input name="the_loai" list="cgv-genre-suggestions" value="{{ $selectedMovie->the_loai }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    <datalist id="cgv-genre-suggestions">
                        <option value="Tâm lý, Hành động" />
                        <option value="Hoạt hình, Gia đình" />
                        <option value="Khoa học viễn tưởng" />
                        <option value="Hài, Tình cảm" />
                        <option value="Kinh dị, Bí ẩn" />
                    </datalist>
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Ngôn ngữ / Phụ đề</label>
                    <input name="ngon_ngu" value="{{ $selectedMovie->ngon_ngu ?? 'Phụ đề Tiếng Việt' }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Thời lượng</label>
                    <input name="thoi_luong" value="{{ $selectedMovie->thoi_luong }} phút" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Nhãn tuổi</label>
                    <select name="nhan_do_tuoi" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                        @foreach (['P', 'K', 'T13', 'T16', 'T18', 'C13', 'C16', 'C18', 'C'] as $age)
                            <option value="{{ $age }}" {{ $selectedMovie->nhan_do_tuoi === $age ? 'selected' : '' }}>{{ $age }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Đạo diễn</label>
                    <input name="dao_dien" value="{{ $selectedMovie->dao_dien }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Ngày khởi chiếu</label>
                    <input name="ngay_khoi_chieu" value="{{ $selectedMovie->ngay_khoi_chieu->format('d/m/Y') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>
            </div>

            <div class="space-y-1">
                <label class="text-[11px] text-slate-500 block">Diễn viên</label>
                <input name="dien_vien" value="{{ $selectedMovie->dien_vien }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
            </div>

            <div class="space-y-1">
                <label class="text-[11px] text-slate-500 block">Tóm tắt nội dung</label>
                <textarea name="tom_tat" rows="2" class="w-full px-3 py-2 bg-[#F3F5F9] rounded-lg text-xs outline-none resize-none">{{ $selectedMovie->tom_tat }}</textarea>
            </div>

            <div class="space-y-1.5">
                <label class="text-[11px] text-slate-500 block">Định dạng hỗ trợ (ảnh hưởng RB1 &amp; hiển thị web)</label>
                @php $mvFmts = $selectedMovie->dinh_dang_ho_tro ?? []; @endphp
                <div class="flex flex-wrap gap-3 text-xs text-slate-700">
                    @foreach (['2D Phụ đề', '3D', 'IMAX', '4DX'] as $fmtOpt)
                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                            <input type="checkbox" name="dinh_dang_ho_tro[]" value="{{ $fmtOpt }}" {{ in_array($fmtOpt, $mvFmts, true) ? 'checked' : '' }} class="size-3.5 rounded accent-[#D92D43] cursor-pointer" />
                            <span>{{ $fmtOpt }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 rounded-xl bg-[#F8F9FC] p-3">
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Ảnh Poster (URL / Tải lên)</label>
                    <input name="poster" value="{{ $selectedMovie->poster }}" class="w-full h-8 px-2.5 bg-white rounded-lg text-[11px] outline-none" />
                    <input type="file" name="poster_file" accept="image/*" class="w-full text-[11px] text-slate-500 file:mr-2 file:h-7 file:px-2.5 file:rounded-md file:border-0 file:bg-white file:text-[11px] file:font-semibold file:text-[#141620] cursor-pointer" />
                </div>
                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Ảnh nền Hero (URL / Tải lên)</label>
                    <input name="hero" value="{{ $selectedMovie->hero }}" class="w-full h-8 px-2.5 bg-white rounded-lg text-[11px] outline-none" />
                    <input type="file" name="hero_file" accept="image/*" class="w-full text-[11px] text-slate-500 file:mr-2 file:h-7 file:px-2.5 file:rounded-md file:border-0 file:bg-white file:text-[11px] file:font-semibold file:text-[#141620] cursor-pointer" />
                </div>
            </div>

            @php
                $hasLocalVideo = \App\Support\CgvFormat::trailerEmbed($selectedMovie->trailer_url)['kind'] === 'video';
            @endphp
            <input type="hidden" name="trailer_poster_data" id="admin-trailer-poster-data" value="" />

            <div class="space-y-2 rounded-xl bg-[#F8F9FC] p-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Chế độ nền trang chủ</label>
                        <select name="hero_media_mode" class="w-full h-9 px-3 bg-white rounded-lg text-xs outline-none cursor-pointer">
                            <option value="image" {{ ($selectedMovie->hero_media_mode ?? 'image') === 'image' ? 'selected' : '' }}>Ảnh nền phim</option>
                            <option value="video" {{ ($selectedMovie->hero_media_mode ?? 'image') === 'video' ? 'selected' : '' }}>Video gốc (tải lên)</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Tải video gốc (.mp4 / .webm)</label>
                        <input id="admin-trailer-file-input" type="file" name="trailer_file" accept="video/mp4,video/webm,video/ogg" class="w-full text-[11px] text-slate-600 file:mr-2 file:h-9 file:px-3 file:rounded-lg file:border-0 file:bg-white file:text-xs file:font-semibold file:text-[#141620] hover:file:bg-slate-100 cursor-pointer" />
                    </div>
                </div>

                @if ($hasLocalVideo)
                    <div class="flex items-center justify-between gap-2 pt-1 text-[11px]">
                        <span class="text-emerald-700 font-medium truncate">Đã có video: {{ basename((string) $selectedMovie->trailer_url) }}</span>
                        <button type="submit" name="action" value="remove_trailer_video" class="text-[#D92D43] hover:underline font-semibold shrink-0 cursor-pointer">
                            Xóa video
                        </button>
                    </div>
                @else
                    <p id="admin-trailer-file-hint" class="text-[10px] text-slate-400">Hỗ trợ tải video MP4/WebM trực tiếp; hệ thống tự lấy khung hình đầu tiên làm thumbnail.</p>
                @endif
            </div>

            <div class="space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="text-[11px] text-slate-500 block">Trạng thái</label>
                    <label class="inline-flex items-center gap-1.5 text-[11px] font-medium text-slate-600 cursor-pointer">
                        <input type="hidden" name="loai_bo_tu_phan_loai" value="0" />
                        <input
                            id="movie-exclude-auto-checkbox"
                            type="checkbox"
                            name="loai_bo_tu_phan_loai"
                            value="1"
                            {{ ($selectedMovie->loai_bo_tu_phan_loai ?? false) ? 'checked' : '' }}
                            class="size-3.5 rounded accent-[#D92D43] cursor-pointer"
                        />
                        <span>Loại bỏ khỏi tự phân loại (chỉ định riêng)</span>
                    </label>
                </div>
                <select id="movie-status-select" name="trang_thai" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                    <option value="Đang chiếu (Mở bán)" {{ $selectedMovie->trang_thai === 'Đang chiếu' ? 'selected' : '' }}>Đang chiếu (Mở bán)</option>
                    <option value="Sắp chiếu" {{ $selectedMovie->trang_thai === 'Sắp chiếu' ? 'selected' : '' }}>Sắp chiếu</option>
                    <option value="Ngừng chiếu" {{ $selectedMovie->trang_thai === 'Ngừng chiếu' ? 'selected' : '' }}>Ngừng chiếu</option>
                </select>
                <p class="text-[10px] text-slate-400">
                    @if (($autoClassifyEnabled ?? false) && ! $selectedMovie->isExcludedFromAutoClassify())
                        Đang tự phân loại theo ngày khởi chiếu ({{ $selectedMovie->computeStatusByReleaseDate() }}). Nếu đổi trạng thái thủ công, phim sẽ tự chuyển sang chỉ định riêng.
                    @elseif ($selectedMovie->loai_bo_tu_phan_loai ?? false)
                        Phim đang được loại bỏ khỏi tự phân loại — giữ nguyên trạng thái bạn chỉ định.
                    @else
                        Chế độ tự phân loại đang Tắt — áp dụng trực tiếp trạng thái bạn chọn.
                    @endif
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-[1.4fr_0.8fr] gap-2 pt-1">
                <button type="submit" name="action" value="save_movie" class="h-10 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">
                    Lưu phim
                </button>
                <button type="submit" name="action" value="delete_movie" class="h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">
                    Xóa
                </button>
            </div>
        </form>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    let movieDirty = false;
    const movieForm = document.getElementById('admin-movie-form');
    movieForm?.querySelectorAll('input, select, textarea').forEach((el) => {
        el.addEventListener('change', () => { movieDirty = true; });
        el.addEventListener('input', () => { movieDirty = true; });
    });

    // Chụp khung hình đầu tiên (first frame) của video tải lên làm thumbnail mượt mà
    document.getElementById('admin-trailer-file-input')?.addEventListener('change', (e) => {
        const file = e.target.files?.[0];
        const hidden = document.getElementById('admin-trailer-poster-data');
        const hint = document.getElementById('admin-trailer-file-hint');
        if (!file || !hidden) return;
        hidden.value = '';

        const url = URL.createObjectURL(file);
        const probe = document.createElement('video');
        probe.muted = true;
        probe.playsInline = true;
        probe.preload = 'auto';
        probe.src = url;

        const finish = () => URL.revokeObjectURL(url);
        probe.addEventListener('loadeddata', () => {
            try {
                probe.currentTime = Math.min(0.05, (probe.duration || 1) * 0.05);
            } catch (_) {
                finish();
            }
        });
        probe.addEventListener('seeked', () => {
            try {
                const w = probe.videoWidth || 1280;
                const h = probe.videoHeight || 720;
                const canvas = document.createElement('canvas');
                canvas.width = Math.min(1280, w);
                canvas.height = Math.round(canvas.width * (h / Math.max(1, w)));
                const ctx = canvas.getContext('2d');
                if (ctx) {
                    ctx.drawImage(probe, 0, 0, canvas.width, canvas.height);
                    hidden.value = canvas.toDataURL('image/jpeg', 0.88);
                    if (hint) hint.textContent = `✓ Đã trích xuất first-frame từ "${file.name}" làm thumbnail.`;
                }
            } catch (_) {}
            finish();
        }, { once: true });
        probe.addEventListener('error', finish, { once: true });
    });

    const movieAutoClassifyEnabled = @json((bool) ($autoClassifyEnabled ?? false));
    document.getElementById('movie-status-select')?.addEventListener('change', () => {
        if (!movieAutoClassifyEnabled) return;
        const cb = document.getElementById('movie-exclude-auto-checkbox');
        if (cb && !cb.checked) {
            cb.checked = true;
            window.cgvToast?.('Đã tự đánh dấu chỉ định riêng cho phim này.', 'info');
        }
    });

    // Lọc & tìm kiếm suất chiếu tức thì trong card Lập lịch chiếu
    (function initScheduleFilters() {
        const searchEl = document.getElementById('sched-search-input');
        const movieEl = document.getElementById('sched-filter-movie');
        const cinemaEl = document.getElementById('sched-filter-cinema');
        const roomEl = document.getElementById('sched-filter-room');
        const dateEl = document.getElementById('sched-filter-date');
        const statusEl = document.getElementById('sched-filter-status');
        const onlyBtn = document.getElementById('sched-only-selected-btn');
        const resetBtn = document.getElementById('sched-reset-filters-btn');
        const badgeEl = document.getElementById('sched-count-badge');
        const emptyEl = document.getElementById('sched-empty-filtered');
        const items = Array.from(document.querySelectorAll('[data-sched-item="1"]'));
        if (!items.length) return;

        const applyScheduleFilters = () => {
            const q = (searchEl?.value || '').trim().toLowerCase();
            const mv = movieEl?.value || 'ALL';
            const cinema = cinemaEl?.value || 'ALL';
            const room = roomEl?.value || 'ALL';
            const date = dateEl?.value || 'ALL';
            const st = statusEl?.value || 'ALL';

            let visible = 0;
            items.forEach((row) => {
                const okQ = !q || (row.dataset.search || '').includes(q);
                const okMv = mv === 'ALL' || row.dataset.movie === mv;
                const okCin = cinema === 'ALL' || row.dataset.cinema === cinema || row.dataset.cinemaName === cinema;
                const okRoom = room === 'ALL' || row.dataset.room === room;
                const okDate = date === 'ALL' || row.dataset.date === date;
                const okSt = st === 'ALL' || row.dataset.status === st;
                const show = okQ && okMv && okCin && okRoom && okDate && okSt;
                row.classList.toggle('hidden', !show);
                if (show) visible++;
            });

            const hasFilter = Boolean(q || mv !== 'ALL' || cinema !== 'ALL' || room !== 'ALL' || date !== 'ALL' || st !== 'ALL');
            if (badgeEl) {
                badgeEl.textContent = hasFilter ? `${visible} / ${items.length} suất` : `${items.length} suất`;
            }
            if (emptyEl) {
                emptyEl.classList.toggle('hidden', visible > 0);
            }
            if (resetBtn) {
                resetBtn.classList.toggle('hidden', !hasFilter);
            }
            if (onlyBtn) {
                const targetMv = onlyBtn.dataset.movieCode;
                const activeOnly = mv === targetMv;
                onlyBtn.className = `h-7 px-2.5 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer ${
                    activeOnly ? 'bg-[#FFF1F3] text-[#D92D43]' : 'bg-[#F3F5F9] text-slate-600 hover:bg-slate-200'
                }`;
            }
        };

        searchEl?.addEventListener('input', applyScheduleFilters);
        [movieEl, cinemaEl, roomEl, dateEl, statusEl].forEach((el) => {
            el?.addEventListener('change', applyScheduleFilters);
        });

        onlyBtn?.addEventListener('click', () => {
            if (!movieEl) return;
            const code = onlyBtn.dataset.movieCode;
            movieEl.value = movieEl.value === code ? 'ALL' : code;
            movieEl.dispatchEvent(new Event('change', { bubbles: true }));
        });

        resetBtn?.addEventListener('click', () => {
            if (searchEl) searchEl.value = '';
            [movieEl, cinemaEl, roomEl, dateEl, statusEl].forEach((el) => {
                if (el) {
                    el.value = 'ALL';
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
            applyScheduleFilters();
        });

        document.addEventListener('DOMContentLoaded', applyScheduleFilters);
    })();

    window.cgvSelectAdminMovie = function (url) {
        if (!movieDirty) {
            window.location.href = url;
            return;
        }
        window.cgvOpenSystemModal('unsaved-changes', () => {
            if (!movieForm) {
                window.location.href = url;
                return;
            }
            const hiddenAction = document.createElement('input');
            hiddenAction.type = 'hidden';
            hiddenAction.name = 'action';
            hiddenAction.value = 'save_movie';
            movieForm.appendChild(hiddenAction);
            movieForm.submit();
        });
    };
</script>
@endpush
