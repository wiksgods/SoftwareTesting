@extends('layouts.customer')

@section('title', 'Tìm rạp & So sánh suất chiếu — CGV Cinemas')

@section('content')
@php
    $selectedFormatted = \Carbon\Carbon::parse($selectedDate, 'Asia/Ho_Chi_Minh')->format('d/m/Y');
    $baseFilterParams = [
        'city' => $cityFilter,
        'cinema_q' => $cinemaSearch,
        'date' => $selectedDate,
        'movie' => $movieFilter,
        'format' => $formatFilter,
    ];
    $hasCinemaFilter = $cityFilter !== 'ALL' || $cinemaSearch !== '';
@endphp

<div class="space-y-6">
    {{-- Header + Inline Filters (31547ba style, zero wrapper card) --}}
    <form id="schedule-filter-form" method="GET" action="{{ route('customer.schedule') }}" class="space-y-5">
        <input type="hidden" name="date" id="schedule-date-input" value="{{ $selectedDate }}" />
        <input type="hidden" name="cinema" id="schedule-cinema-input" value="{{ $selectedCinema }}" />

        <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4">
            <div class="space-y-1 min-w-0">
                <h1 class="text-[26px] sm:text-[28px] font-bold tracking-tight text-white">
                    @if ($compareAllCinemas)
                        So sánh rạp {{ $cityFilter !== 'ALL' ? '· '.$cityFilter : '' }}
                    @elseif ($selectedCinemaObj)
                        {{ $selectedCinemaObj->ten_rap }}
                    @else
                        Lịch chiếu theo rạp
                    @endif
                </h1>
                <p class="text-xs text-slate-400">
                    @if ($selectedCinemaObj && ! $compareAllCinemas)
                        {{ $selectedCinemaObj->thanh_pho }} · {{ $selectedCinemaObj->dia_chi }}
                    @else
                        Chọn cụm rạp hoặc so sánh giờ chiếu theo từng rạp và định dạng.
                    @endif
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-[150px_180px_170px_140px] gap-2.5 w-full lg:w-auto">
                <select id="sched-city" name="city" aria-label="Khu vực" onchange="document.getElementById('schedule-cinema-input').value = ''; this.form.submit()" class="h-10 w-full bg-[#1B1D27] text-white rounded-xl text-xs px-3 outline-none cursor-pointer">
                    <option value="ALL" {{ $cityFilter === 'ALL' ? 'selected' : '' }}>Tất cả khu vực</option>
                    @foreach ($citiesList as $city)
                        <option value="{{ $city }}" {{ $cityFilter === $city ? 'selected' : '' }}>
                            {{ $city }}
                        </option>
                    @endforeach
                </select>

                <div class="relative">
                    <input id="sched-cinema-search" name="cinema_q" value="{{ $cinemaSearch }}" aria-label="Tìm rạp hoặc địa chỉ" placeholder="Tìm rạp, địa chỉ..." class="h-10 w-full bg-[#1B1D27] text-white rounded-xl text-xs pl-3 pr-8 placeholder:text-slate-500 outline-none focus:ring-2 focus:ring-[#D92D43]/40" />
                    <button type="submit" aria-label="Tìm rạp" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white cursor-pointer">
                        <x-icon name="search" class="size-3.5" />
                    </button>
                </div>

                <select id="sched-movie" name="movie" aria-label="Chọn phim" onchange="this.form.submit()" class="h-10 w-full bg-[#1B1D27] text-white rounded-xl text-xs px-3 outline-none cursor-pointer">
                    <option value="ALL" {{ $movieFilter === 'ALL' ? 'selected' : '' }}>Tất cả phim</option>
                    @foreach ($moviesList as $mv)
                        <option value="{{ $mv->ma_phim }}" {{ $movieFilter === $mv->ma_phim ? 'selected' : '' }}>
                            {{ $mv->ten_phim }}
                        </option>
                    @endforeach
                </select>

                <select id="sched-format" name="format" aria-label="Chọn định dạng" onchange="this.form.submit()" class="h-10 w-full bg-[#1B1D27] text-white rounded-xl text-xs px-3 outline-none cursor-pointer">
                    <option value="ALL" {{ $formatFilter === 'ALL' ? 'selected' : '' }}>Tất cả định dạng</option>
                    <option value="2D" {{ $formatFilter === '2D' ? 'selected' : '' }}>2D</option>
                    <option value="2D Phụ đề" {{ $formatFilter === '2D Phụ đề' ? 'selected' : '' }}>2D Phụ đề</option>
                    <option value="2D Lồng tiếng" {{ $formatFilter === '2D Lồng tiếng' ? 'selected' : '' }}>2D Lồng tiếng</option>
                    <option value="3D" {{ $formatFilter === '3D' ? 'selected' : '' }}>3D</option>
                    <option value="IMAX" {{ $formatFilter === 'IMAX' ? 'selected' : '' }}>IMAX</option>
                    <option value="4DX" {{ $formatFilter === '4DX' ? 'selected' : '' }}>4DX</option>
                </select>
            </div>
        </div>

        {{-- Clean bottom-bordered Date Strip (matches explore & movie-detail 31547ba) --}}
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/[0.06] pb-3">
            <div class="flex flex-wrap items-center gap-1">
                @foreach ($dateOptions as $d)
                    <button
                        type="button"
                        onclick="document.getElementById('schedule-date-input').value='{{ $d['key'] }}'; document.getElementById('schedule-filter-form').submit();"
                        class="h-8 rounded-full px-3.5 text-xs transition-colors cursor-pointer {{ $selectedDate === $d['key'] ? 'bg-[#D92D43] text-white font-semibold' : 'bg-transparent text-slate-400 hover:text-white font-medium' }}"
                    >
                        {{ $d['isToday'] ? $d['short'].' · Hôm nay' : $d['short'] }}
                    </button>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-3 text-xs">
                @if ($hasCinemaFilter)
                    <a href="{{ route('customer.schedule', ['date' => $selectedDate]) }}" class="text-slate-400 hover:text-white font-medium">
                        Xóa lọc rạp
                    </a>
                @endif
                @if ($filteredCinemas->count() > 1)
                    <a href="{{ route('customer.schedule', array_merge($baseFilterParams, ['cinema' => 'ALL'])) }}" class="h-8 px-3.5 rounded-full text-xs font-semibold inline-flex items-center transition-colors {{ $compareAllCinemas ? 'bg-[#D92D43] text-white' : 'bg-[#1B1D27] hover:bg-[#242733] text-slate-200' }}">
                        So sánh tất cả rạp phù hợp
                    </a>
                @endif
            </div>
        </div>
    </form>

    {{-- RP01: Clean borderless cinema switcher list (no heavy box/ring clutter) --}}
    <section id="cinema-directory" aria-label="Danh sách rạp" class="space-y-2.5">
        @if ($filteredCinemas->isEmpty())
            <div role="status" class="rounded-2xl bg-[#141620] p-7 text-center space-y-2.5">
                <p class="text-sm font-bold text-white">Không tìm thấy rạp phù hợp</p>
                <p class="text-xs text-slate-400">
                    Không có cụm rạp nào khớp với khu vực/từ khóa "{{ $cinemaSearch ?: $cityFilter }}".
                </p>
                <a href="{{ route('customer.schedule', ['date' => $selectedDate]) }}" class="inline-flex items-center h-9 px-4 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-xs font-semibold text-white">
                    Xem tất cả rạp
                </a>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                @foreach ($filteredCinemas as $rap)
                    @php
                        $isCurrent = ! $compareAllCinemas && $selectedCinema === $rap->ten_rap;
                        $openCnt = (int) ($openCountByCinema[$rap->ma_rap] ?? 0);
                    @endphp
                    <a
                        href="{{ route('customer.schedule', array_merge($baseFilterParams, ['cinema' => $rap->ten_rap])) }}"
                        data-cinema-card="{{ $rap->ma_rap }}"
                        class="rounded-xl px-3.5 py-2.5 flex flex-col justify-between gap-1 transition-colors {{ $isCurrent ? 'bg-[#1B1D27]' : 'bg-transparent hover:bg-[#141620]' }}"
                    >
                        <div class="flex items-center justify-between gap-2 min-w-0">
                            <span class="inline-flex items-center gap-2 min-w-0">
                                <span class="size-1.5 rounded-full shrink-0 {{ $isCurrent ? 'bg-[#D92D43]' : 'bg-slate-600' }}"></span>
                                <span class="text-xs font-semibold truncate {{ $isCurrent ? 'text-white' : 'text-slate-200' }}">{{ $rap->ten_rap }}</span>
                            </span>
                            <span class="text-[11px] font-medium text-[#E6B85C] shrink-0">{{ $rap->thanh_pho }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 text-[11px] pl-3.5">
                            <span class="text-slate-500 truncate">{{ $rap->dia_chi }}</span>
                            <span class="shrink-0 {{ $openCnt > 0 ? 'text-emerald-400 font-medium' : 'text-slate-600' }}">
                                {{ $openCnt > 0 ? $openCnt.' suất' : '—' }}
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    {{-- RP01 & RP02: Suất mở bán (31547ba unboxed layout) --}}
    @if ($filteredCinemas->isNotEmpty() && $groupedByCinema->isEmpty())
        <div role="status" class="rounded-2xl bg-[#141620] p-9 text-center space-y-3">
            <p class="text-sm font-semibold text-white">
                Chưa có suất chiếu mở bán vào ngày {{ $selectedFormatted }}
                @if (! $compareAllCinemas && $selectedCinemaObj)
                    tại {{ $selectedCinemaObj->ten_rap }}
                @endif.
            </p>
            <p class="text-xs text-slate-400">Hãy chọn ngày khác hoặc bấm "So sánh tất cả rạp phù hợp".</p>
            <div class="flex flex-wrap justify-center gap-2.5">
                @if (! empty($dateOptions[1]))
                    <a href="{{ route('customer.schedule', array_merge($baseFilterParams, ['cinema' => $selectedCinema, 'date' => $dateOptions[1]['key']])) }}" class="inline-flex items-center h-9 px-4 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-xs font-semibold text-white">
                        Xem lịch ngày mai ({{ $dateOptions[1]['short'] }})
                    </a>
                @endif
                @if (! $compareAllCinemas && $filteredCinemas->count() > 1)
                    <a href="{{ route('customer.schedule', array_merge($baseFilterParams, ['cinema' => 'ALL'])) }}" class="inline-flex items-center h-9 px-4 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-xs font-semibold text-slate-200">
                        So sánh rạp khác
                    </a>
                @endif
            </div>
        </div>
    @elseif ($groupedByCinema->isNotEmpty())
        <div class="space-y-8 pt-1">
            @foreach ($groupedByCinema as $cinemaTitle => $cinemaBlock)
                @php $rapInfo = $cinemaBlock['cinema']; @endphp
                <section class="space-y-5">
                    @if ($compareAllCinemas || $groupedByCinema->count() > 1)
                        <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-1 border-b border-white/[0.06] pb-2.5">
                            <div class="flex flex-wrap items-baseline gap-2 min-w-0">
                                <h2 class="text-base sm:text-lg font-bold text-white">{{ $cinemaTitle }}</h2>
                                @if ($rapInfo?->thanh_pho)
                                    <span class="text-xs font-medium text-[#E6B85C]">· {{ $rapInfo->thanh_pho }}</span>
                                @endif
                                @if ($rapInfo?->dia_chi)
                                    <span class="text-xs text-slate-500">· {{ $rapInfo->dia_chi }}</span>
                                @endif
                            </div>
                            <span class="text-xs text-slate-500 shrink-0">{{ $selectedFormatted }}</span>
                        </div>
                    @endif

                    <div class="space-y-7">
                        @foreach ($cinemaBlock['movies'] as $maPhim => $movieBlock)
                            @php $mv = $movieBlock['movie']; @endphp
                            @if ($mv)
                                <div class="space-y-4 {{ $loop->first ? '' : 'pt-6 border-t border-white/[0.05]' }}">
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="flex items-center gap-3.5 min-w-0">
                                            <img src="{{ $mv->poster }}" alt="{{ $mv->ten_phim }}" class="w-11 h-16 rounded-lg object-cover shrink-0" />
                                            <div class="space-y-1 min-w-0">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold uppercase {{ \App\Support\CgvFormat::ageBadgeClass($mv->nhan_do_tuoi) }}">
                                                        {{ $mv->nhan_do_tuoi }}
                                                    </span>
                                                    <a href="{{ route('movie.detail', ['id' => $mv->ma_phim, 'cinema' => $cinemaTitle, 'date' => $selectedDate]) }}" class="text-base sm:text-lg font-bold text-white hover:text-slate-200 truncate">
                                                        {{ $mv->ten_phim }}
                                                    </a>
                                                </div>
                                                <p class="text-xs text-slate-400">{{ $mv->the_loai }} · {{ $mv->thoi_luong }} phút · {{ $mv->ngon_ngu }}</p>
                                            </div>
                                        </div>
                                        <a href="{{ route('movie.detail', ['id' => $mv->ma_phim, 'cinema' => $cinemaTitle, 'date' => $selectedDate]) }}" class="text-xs font-medium text-slate-400 hover:text-white shrink-0">
                                            Chi tiết →
                                        </a>
                                    </div>

                                    {{-- Nhóm theo định dạng (2D / 3D / IMAX / 4DX) --}}
                                    <div class="space-y-4">
                                        @foreach ($movieBlock['formats'] as $formatLabel => $formatShows)
                                            <div class="space-y-2.5">
                                                <div class="flex items-center gap-2">
                                                    <span class="text-xs font-bold tracking-wide text-slate-200">{{ $formatLabel }}</span>
                                                    <span class="text-[11px] text-slate-500">· {{ $formatShows->count() }} suất</span>
                                                </div>
                                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                                    @foreach ($formatShows as $idx => $st)
                                                        @include('customer.partials.showtime-slot-card', ['st' => $st, 'featured' => $idx === 0])
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif
</div>
@endsection
