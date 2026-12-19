@extends('layouts.customer')

@section('title', 'Khám phá phim — CGV Cinemas')

@php
    $formatOptions = [
        ['value' => 'ALL', 'label' => 'Tất cả'],
        ['value' => '2D', 'label' => '2D Phụ đề'],
        ['value' => '3D', 'label' => '3D'],
        ['value' => 'IMAX', 'label' => 'IMAX'],
        ['value' => '4DX', 'label' => '4DX'],
    ];
    $genreOptions = collect([['value' => 'ALL', 'label' => 'Tất cả']])
        ->merge(collect($dynamicGenres ?? ['Tâm lý', 'Hoạt hình', 'Khoa học viễn tưởng'])->map(fn (string $g) => ['value' => $g, 'label' => $g]))
        ->unique('value')
        ->values()
        ->all();
    $activeFilterCount = ($formatFilter !== 'ALL' ? 1 : 0) + ($genreFilter !== 'ALL' ? 1 : 0);
    $hasAnyFilter = trim($search) !== '' || $activeFilterCount > 0;
    $defaultDateKey = $dateOptions[0]['key'] ?? '';
@endphp

@if (! $hasAnyFilter)
@section('top_banner')
<section id="cgv-hero-banner" class="relative w-full overflow-hidden bg-[#0E0F16] min-h-[480px] sm:min-h-[550px] flex items-end">
    @foreach ($heroMovies as $idx => $mv)
        <x-hero-trailer-bg :movie="$mv" :active="$idx === 0" :index="$idx" />
    @endforeach

    <div class="pointer-events-none absolute inset-0 z-[2] bg-gradient-to-r from-[#0E0F16]/90 via-[#0E0F16]/45 to-transparent"></div>
    <div class="pointer-events-none absolute inset-x-0 top-0 z-[2] h-24 bg-gradient-to-b from-[#0E0F16]/15 to-transparent"></div>
    <div class="pointer-events-none absolute inset-x-0 bottom-0 z-[2] h-40 bg-gradient-to-t from-[#0E0F16] via-[#0E0F16]/55 to-transparent"></div>
    <div class="pointer-events-none absolute inset-x-0 -bottom-px z-[2] h-14 bg-gradient-to-t from-[#0E0F16] to-transparent"></div>

    <div class="relative z-10 mx-auto w-full max-w-[1200px] px-4 sm:px-6 pb-12 pt-24 flex flex-col lg:flex-row lg:items-end justify-between gap-6">
        @foreach ($heroMovies as $idx => $mv)
            @php
                $trailer = \App\Support\CgvFormat::embedTrailerUrl($mv->trailer_url);
                $hasOpen = ($bookableByMovie[$mv->ma_phim] ?? 0) > 0;
            @endphp
            <div data-hero-slide="{{ $idx }}" class="max-w-lg min-w-0 animate-in fade-in duration-500 {{ $idx === 0 ? '' : 'hidden' }}">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex rounded-full bg-white/10 backdrop-blur-sm px-3 py-1 text-[10px] font-bold tracking-[0.12em] text-slate-200 uppercase">
                        {{ $mv->trang_thai }}
                    </span>
                    <span class="inline-flex rounded-full backdrop-blur-md px-2.5 py-0.5 text-[10px] font-bold tracking-[0.06em] uppercase {{ \App\Support\CgvFormat::ageBadgeClass($mv->nhan_do_tuoi) }}">
                        {{ $mv->nhan_do_tuoi }}
                    </span>
                </div>
                <h1 class="mt-3 text-2xl sm:text-5xl font-extrabold tracking-tight leading-[1.08] text-white uppercase drop-shadow-sm break-words">
                    {{ $mv->ten_phim }}
                </h1>
                <p class="mt-3 text-sm sm:text-base text-slate-200 font-medium">{{ $mv->tagline }}</p>
                <p class="mt-2.5 text-xs text-slate-300">
                    {{ $mv->the_loai }} · {{ $mv->thoi_luong }} phút
                    @if (!empty($mv->dinh_dang_ho_tro))
                        <span class="text-slate-400">· {{ implode(' / ', $mv->dinh_dang_ho_tro) }}</span>
                    @endif
                </p>

                <div class="mt-5 sm:mt-6 flex flex-wrap items-center gap-2.5 sm:gap-3">
                    <a href="{{ route('movie.detail', ['id' => $mv->ma_phim, 'cinema' => $selectedCinema, 'date' => $selectedDate]) }}" class="h-10 px-5 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs inline-flex items-center shadow-lg shadow-[#D92D43]/25">
                        {{ $hasOpen ? 'Đặt vé ngay' : 'Xem thông tin' }}
                        <x-icon name="arrow-right" class="size-3.5 ml-1.5" />
                    </a>
                </div>
            </div>
        @endforeach

        <div class="self-end inline-flex items-center gap-2 text-white/75 select-none drop-shadow-[0_1px_4px_rgba(0,0,0,0.65)]">
            <button type="button" id="hero-prev-btn" class="p-1.5 text-white/55 hover:text-white transition-colors cursor-pointer" aria-label="Banner trước">
                <x-icon name="chevron-left" class="size-3.5" />
            </button>
            <span id="hero-counter" class="text-xs font-medium tracking-[0.22em] text-white/85 tabular-nums">
                01/{{ str_pad((string) $heroMovies->count(), 2, '0', STR_PAD_LEFT) }}
            </span>
            <button type="button" id="hero-next-btn" class="p-1.5 text-white/55 hover:text-white transition-colors cursor-pointer" aria-label="Banner tiếp theo">
                <x-icon name="chevron-right" class="size-3.5" />
            </button>
        </div>
    </div>
</section>
@endsection
@endif

@section('content')
<div class="space-y-10">
    <section class="space-y-6">
        <form id="explore-filter-form" method="GET" action="{{ route('home') }}" class="space-y-5">
            <input type="hidden" name="tab" value="{{ $tab }}" id="explore-tab-input" />
            <input type="hidden" name="date" value="{{ $selectedDate }}" id="explore-date-input" />
            <input type="hidden" name="format" value="{{ $formatFilter }}" id="explore-format-input" />
            <input type="hidden" name="genre" value="{{ $genreFilter }}" id="explore-genre-input" />

            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-5">
                <div>
                    <h2 class="text-2xl sm:text-[28px] font-bold tracking-tight text-white">{{ $siteSettings['exploreHeadline'] ?? 'Tối nay, xem gì?' }}</h2>
                    <p class="text-xs text-slate-400 mt-1">{{ $siteSettings['exploreSubtitle'] ?? 'Chọn phim. Chọn ghế. Tận hưởng.' }}</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-[1.2fr_1fr_auto] gap-3 flex-1 lg:max-w-[640px] items-center">
                    <div class="relative min-w-0">
                        <label for="explore-search-input" class="sr-only">Tìm phim, diễn viên</label>
                        <input id="explore-search-input" name="q" value="{{ $search }}" placeholder="Tìm phim, diễn viên..." class="w-full h-10 bg-[#1B1D27] text-white rounded-xl text-xs pl-3.5 pr-9 placeholder:text-slate-500 outline-none focus:ring-2 focus:ring-[#D92D43]/40" />
                        <button type="submit" aria-label="Tìm kiếm phim" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white cursor-pointer">
                            <x-icon name="search" class="size-3.5" />
                        </button>
                    </div>

                    <div class="min-w-0">
                        <label for="explore-cinema-select" class="sr-only">Chọn rạp chiếu</label>
                        <select id="explore-cinema-select" name="cinema" onchange="this.form.submit()" class="h-10 w-full bg-[#1B1D27] text-white rounded-xl text-xs pl-3.5 pr-3 outline-none cursor-pointer focus:ring-2 focus:ring-[#D92D43]/40">
                            @foreach ($cinemasList as $rap)
                                <option value="{{ $rap->ten_rap }}" {{ $selectedCinema === $rap->ten_rap ? 'selected' : '' }}>
                                    {{ str_replace('CGV ', '', $rap->ten_rap) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-center gap-2 relative" id="explore-filter-wrap" data-cgv-popover>
                        <button type="button" id="explore-filter-toggle" aria-expanded="false" aria-controls="explore-filter-popover" class="h-10 flex-1 sm:flex-none px-4 rounded-xl text-xs font-semibold inline-flex items-center justify-center gap-2 cursor-pointer {{ $activeFilterCount > 0 ? 'bg-[#242733] text-white' : 'bg-[#1B1D27] hover:bg-[#242733] text-slate-200' }}">
                            <x-icon name="sliders-horizontal" class="size-3.5" />
                            <span>Bộ lọc</span>
                            @if ($activeFilterCount > 0)
                                <span class="inline-flex items-center justify-center min-w-4 h-4 rounded-full bg-[#D92D43] px-1 text-[10px] font-bold text-white leading-none">{{ $activeFilterCount }}</span>
                            @endif
                        </button>

                        @if ($hasAnyFilter)
                            <a href="{{ route('home', ['tab' => $tab, 'cinema' => $selectedCinema, 'date' => $selectedDate]) }}" class="h-10 px-3 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-xs font-semibold text-rose-300 inline-flex items-center whitespace-nowrap">
                                Xóa bộ lọc
                            </a>
                        @endif

                        <div id="explore-filter-popover" data-cgv-popover-panel role="dialog" aria-label="Bộ lọc phim" class="hidden fixed inset-x-4 top-24 max-h-[75vh] overflow-y-auto sm:max-h-none sm:overflow-visible sm:absolute sm:inset-x-auto sm:top-auto sm:right-0 sm:mt-2 sm:w-80 rounded-2xl bg-[#1B1D27] p-4 text-white shadow-2xl space-y-4 z-40">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-white">Bộ lọc phim</span>
                                <div class="flex items-center gap-3">
                                    <a href="{{ route('home', ['cinema' => $selectedCinema, 'date' => $selectedDate]) }}" class="inline-flex items-center gap-1 text-[11px] font-medium text-slate-400 hover:text-white">
                                        <x-icon name="rotate-ccw" class="size-3" />
                                        Đặt lại
                                    </a>
                                    <button type="button" id="explore-filter-close" aria-label="Đóng bộ lọc" class="h-7 px-2 rounded-lg bg-[#242733] hover:bg-[#2f3344] text-xs font-semibold text-slate-200 cursor-pointer">
                                        Đóng ✕
                                    </button>
                                </div>
                            </div>

                            <div class="space-y-2">
                                <p class="text-[11px] font-medium text-slate-400">Định dạng</p>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($formatOptions as $opt)
                                        <button type="button" onclick="document.getElementById('explore-format-input').value='{{ $opt['value'] }}'; document.getElementById('explore-filter-form').submit();" class="h-8 rounded-lg px-2.5 text-xs font-medium transition-colors cursor-pointer {{ $formatFilter === $opt['value'] ? 'bg-[#D92D43] text-white font-semibold' : 'bg-[#242733] text-slate-300 hover:text-white hover:bg-[#2D3140]' }}">
                                            {{ $opt['label'] }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            <div class="space-y-2">
                                <p class="text-[11px] font-medium text-slate-400">Thể loại</p>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($genreOptions as $opt)
                                        <button type="button" onclick="document.getElementById('explore-genre-input').value='{{ $opt['value'] }}'; document.getElementById('explore-filter-form').submit();" class="h-8 rounded-lg px-2.5 text-xs font-medium transition-colors cursor-pointer {{ $genreFilter === $opt['value'] ? 'bg-[#D92D43] text-white font-semibold' : 'bg-[#242733] text-slate-300 hover:text-white hover:bg-[#2D3140]' }}">
                                            {{ $opt['label'] }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-white/[0.06] pb-3">
                <div class="flex items-center gap-6">
                    <button type="button" onclick="document.getElementById('explore-tab-input').value='showing'; document.getElementById('explore-filter-form').submit();" class="relative pb-3 -mb-3 text-sm font-semibold transition-colors cursor-pointer {{ $tab === 'showing' ? 'text-white' : 'text-slate-400 hover:text-slate-200' }}">
                        Đang chiếu
                        @if ($tab === 'showing')
                            <span class="absolute inset-x-0 bottom-0 h-[2px] rounded-full bg-[#D92D43]"></span>
                        @endif
                    </button>
                    <button type="button" onclick="document.getElementById('explore-tab-input').value='upcoming'; document.getElementById('explore-filter-form').submit();" class="relative pb-3 -mb-3 text-sm font-semibold transition-colors cursor-pointer {{ $tab === 'upcoming' ? 'text-white' : 'text-slate-400 hover:text-slate-200' }}">
                        Sắp chiếu
                        @if ($tab === 'upcoming')
                            <span class="absolute inset-x-0 bottom-0 h-[2px] rounded-full bg-[#D92D43]"></span>
                        @endif
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-1">
                    @foreach (collect($dateOptions)->take(5) as $d)
                        <button type="button" onclick="document.getElementById('explore-date-input').value='{{ $d['key'] }}'; document.getElementById('explore-filter-form').submit();" class="h-8 rounded-full px-3 text-xs transition-colors cursor-pointer {{ $selectedDate === $d['key'] ? 'bg-[#D92D43] text-white font-semibold' : 'bg-transparent text-slate-400 hover:text-white font-medium' }}">
                            {{ $d['isToday'] ? $d['short'].' · Hôm nay' : $d['short'] }}
                        </button>
                    @endforeach
                </div>
            </div>
        </form>

        @if ($filteredMovies->isEmpty())
            <div role="status" class="rounded-2xl bg-[#141620] p-10 text-center space-y-3">
                <p class="text-sm font-semibold text-white">
                    @if ($search !== '')
                        Không tìm thấy phim nào khớp với từ khóa "{{ $search }}".
                    @else
                        {{ $tab === 'upcoming' ? 'Hiện chưa có phim sắp chiếu phù hợp bộ lọc.' : 'Không tìm thấy phim phù hợp với tiêu chí đã chọn.' }}
                    @endif
                </p>
                <p class="text-xs text-slate-400">
                    Thử đổi thể loại, chọn Tất cả định dạng hoặc xóa bộ lọc để xem toàn bộ danh sách.
                </p>
                <div class="pt-1 flex flex-wrap justify-center gap-2.5">
                    <a href="{{ route('home', ['cinema' => $selectedCinema, 'date' => $selectedDate]) }}" class="h-9 px-4 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold inline-flex items-center">
                        Xóa bộ lọc
                    </a>
                </div>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                @foreach ($filteredMovies as $movie)
                    @php
                        $mvBookableOnDate = $showtimes->where('ma_phim', $movie->ma_phim)->filter(fn ($st) => $st->isBookable())->values();
                        $mvFallbackOpen = ($allShowtimes ?? collect())
                            ->where('ma_phim', $movie->ma_phim)
                            ->filter(fn ($st) => $st->isBookable())
                            ->sortBy('bat_dau')
                            ->values();
                        $mvDisplayShows = $mvBookableOnDate->isNotEmpty() ? $mvBookableOnDate : $mvFallbackOpen;
                        $hasAnyOpenShowtime = $mvDisplayShows->isNotEmpty() && $movie->trang_thai === 'Đang chiếu';
                    @endphp
                    <article class="rounded-2xl bg-[#141620] overflow-hidden flex flex-col justify-between transition-colors min-w-0">
                        <div>
                            <a href="{{ route('movie.detail', ['id' => $movie->ma_phim, 'cinema' => $selectedCinema, 'date' => $selectedDate]) }}" class="block relative aspect-[16/11] overflow-hidden bg-[#1B1D27] group">
                                <img src="{{ $movie->poster }}" alt="{{ $movie->ten_phim }}" class="w-full h-full object-cover object-top group-hover:scale-105 transition-transform duration-300" />
                                <span class="absolute top-3 left-3 rounded-full backdrop-blur-md px-2.5 py-0.5 text-[10px] font-bold uppercase {{ \App\Support\CgvFormat::ageBadgeClass($movie->nhan_do_tuoi) }}">
                                    {{ $movie->nhan_do_tuoi }}
                                </span>
                            </a>

                            <div class="p-4 space-y-4">
                                <div class="space-y-1 min-w-0">
                                    <a href="{{ route('movie.detail', ['id' => $movie->ma_phim, 'cinema' => $selectedCinema, 'date' => $selectedDate]) }}" class="block text-lg font-bold tracking-tight text-white hover:text-slate-200 transition-colors leading-snug">
                                        {{ $movie->ten_phim }}
                                    </a>
                                    <p class="text-xs text-slate-400">{{ $movie->thoi_luong }} phút · {{ $movie->the_loai }}</p>
                                    <p class="text-[11px] text-slate-500">Khởi chiếu: {{ $movie->ngay_khoi_chieu->format('d/m/Y') }}</p>
                                </div>

                                @if ($movie->trang_thai === 'Đang chiếu')
                                    <div class="space-y-2">
                                        <p class="text-[10px] font-bold tracking-[0.1em] text-[#E6B85C] uppercase">SUẤT CHIẾU CÒN GHẾ</p>
                                        @if ($mvDisplayShows->isNotEmpty())
                                            <div class="flex flex-wrap items-center gap-2">
                                                @foreach ($mvDisplayShows->take(4) as $st)
                                                    <a href="{{ route('booking.seats', $st->ma_suat) }}" class="rounded-lg bg-[#1B1D27] hover:bg-[#242733] px-2.5 py-1 text-xs font-semibold text-white transition-colors tabular-nums">
                                                        {{ $st->bat_dau->format('H:i') }}
                                                    </a>
                                                @endforeach
                                            </div>
                                            <p class="text-[10px] text-slate-500">
                                                {{ $mvDisplayShows->take(4)->map(fn($st) => ($st->dinh_dang_chieu === '2D Phụ đề' ? '2D' : $st->dinh_dang_chieu).' · '.$st->ma_phong)->implode('  /  ') }}
                                            </p>
                                        @else
                                            <p class="text-[11px] text-slate-500">Chưa có suất chiếu mở bán.</p>
                                        @endif
                                    </div>
                                @else
                                    <p class="text-[11px] text-slate-400">
                                        Phim sắp chiếu · Chưa mở bán vé
                                    </p>
                                @endif
                            </div>
                        </div>

                        @if ($hasAnyOpenShowtime)
                            <a href="{{ route('movie.detail', ['id' => $movie->ma_phim, 'cinema' => $selectedCinema, 'date' => $selectedDate]) }}" class="w-full h-11 rounded-b-2xl rounded-t-none bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs inline-flex items-center justify-center">
                                Chọn suất chiếu
                                <x-icon name="arrow-right" class="size-3.5 ml-1.5" />
                            </a>
                        @else
                            <a href="{{ route('movie.detail', ['id' => $movie->ma_phim, 'cinema' => $selectedCinema, 'date' => $selectedDate]) }}" class="w-full h-11 rounded-b-2xl rounded-t-none bg-[#1B1D27] hover:bg-[#242733] text-slate-200 font-semibold text-xs inline-flex items-center justify-center">
                                Xem thông tin phim
                            </a>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>
    const heroSlides = Array.from(document.querySelectorAll('[data-hero-slide]'));
    const counterEl = document.getElementById('hero-counter');
    let slideIdx = 0;
    let hovered = false;

    function showHeroSlide(idx) {
        if (!heroSlides.length) return;
        slideIdx = (idx + heroSlides.length) % heroSlides.length;
        heroSlides.forEach((el, i) => el.classList.toggle('hidden', i !== slideIdx));
        window.cgvSyncHeroSlideMedia?.(slideIdx);
        if (counterEl) {
            counterEl.textContent = String(slideIdx + 1).padStart(2, '0') + '/' + String(heroSlides.length).padStart(2, '0');
        }
    }

    document.getElementById('hero-prev-btn')?.addEventListener('click', () => showHeroSlide(slideIdx - 1));
    document.getElementById('hero-next-btn')?.addEventListener('click', () => showHeroSlide(slideIdx + 1));
    const banner = document.getElementById('cgv-hero-banner');
    banner?.addEventListener('mouseenter', () => { hovered = true; });
    banner?.addEventListener('mouseleave', () => { hovered = false; });
    setInterval(() => {
        if (!hovered && !window.cgvIsActiveHeroVideo?.() && heroSlides.length > 1) {
            showHeroSlide(slideIdx + 1);
        }
    }, 10000);

    // Bộ lọc dễ đóng trên mobile & desktop (nút Đóng, click ngoài, phím Escape)
    const filterWrap = document.getElementById('explore-filter-wrap');
    const filterBtn = document.getElementById('explore-filter-toggle');
    const filterPopover = document.getElementById('explore-filter-popover');
    const filterClose = document.getElementById('explore-filter-close');

    function setFilterOpen(open) {
        if (!filterPopover || !filterBtn) return;
        filterPopover.classList.toggle('hidden', !open);
        filterBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    filterBtn?.addEventListener('click', () => setFilterOpen(filterPopover?.classList.contains('hidden')));
    filterClose?.addEventListener('click', () => setFilterOpen(false));
    document.addEventListener('click', (e) => {
        if (filterWrap && filterPopover && !filterPopover.classList.contains('hidden') && !filterWrap.contains(e.target)) {
            setFilterOpen(false);
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') setFilterOpen(false);
    });
</script>
@endpush
