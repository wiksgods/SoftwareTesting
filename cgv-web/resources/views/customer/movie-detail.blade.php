@extends('layouts.customer')

@section('title', $movie->ten_phim.' — CGV Cinemas')

@php
    $weekdays = [0 => 'CN', 1 => 'Th 2', 2 => 'Th 3', 3 => 'Th 4', 4 => 'Th 5', 5 => 'Th 6', 6 => 'Th 7'];
    $selCarbon = \Carbon\Carbon::parse($selectedDate, 'Asia/Ho_Chi_Minh');
    $selWeekday = $weekdays[$selCarbon->dayOfWeek] ?? '';
@endphp

@section('top_banner')
<section class="relative w-full overflow-hidden bg-[#0E0F16] min-h-[440px] sm:min-h-[490px] flex flex-col justify-between">
    <x-hero-trailer-bg :movie="$movie" :active="true" :index="0" />
    <div class="pointer-events-none absolute inset-0 z-[2] bg-gradient-to-r from-[#0E0F16]/90 via-[#0E0F16]/50 to-transparent"></div>
    <div class="pointer-events-none absolute inset-x-0 top-0 z-[2] h-24 bg-gradient-to-b from-[#0E0F16]/15 to-transparent"></div>
    <div class="pointer-events-none absolute inset-x-0 bottom-0 z-[2] h-40 bg-gradient-to-t from-[#0E0F16] via-[#0E0F16]/55 to-transparent"></div>
    <div class="pointer-events-none absolute inset-x-0 -bottom-px z-[2] h-14 bg-gradient-to-t from-[#0E0F16] to-transparent"></div>

    <div class="relative z-10 mx-auto w-full max-w-[1200px] px-4 sm:px-6 pt-22">
        <div class="flex flex-wrap items-center gap-2 text-xs text-slate-300/85">
            <a href="{{ $backExploreUrl ?? route('home') }}" class="inline-flex items-center gap-1 hover:text-white font-medium">
                <x-icon name="arrow-left" class="size-3.5" />
                Khám phá
            </a>
            <span>/</span>
            <span>Chi tiết phim</span>
            <span>/</span>
            <span class="text-white font-medium">{{ $movie->ten_phim }}</span>
        </div>
    </div>

    <div class="relative z-10 mx-auto w-full max-w-[1200px] px-4 sm:px-6 pb-12 pt-10">
        <div class="max-w-2xl min-w-0">
            <div class="flex flex-wrap items-center gap-2.5">
                <span class="inline-flex rounded-full backdrop-blur-md px-2.5 py-0.5 text-[10px] font-bold tracking-[0.06em] uppercase {{ \App\Support\CgvFormat::ageBadgeClass($movie->nhan_do_tuoi) }}">
                    {{ $movie->nhan_do_tuoi }}
                </span>
                <span class="text-[11px] font-semibold tracking-[0.1em] text-slate-300 uppercase">
                    {{ \App\Support\CgvFormat::ageDescription($movie->nhan_do_tuoi) }}
                </span>
                @if ($movie->trang_thai === 'Sắp chiếu')
                    <span class="inline-flex rounded-full bg-amber-500/20 px-2.5 py-0.5 text-[10px] font-bold text-amber-200 uppercase">
                        Sắp chiếu
                    </span>
                @endif
            </div>

            <h1 class="mt-3 text-2xl sm:text-5xl font-extrabold tracking-tight leading-[1.08] text-white uppercase drop-shadow-sm break-words">
                {{ $movie->ten_phim }}
            </h1>
            <p class="mt-3 text-xs sm:text-sm text-slate-300">
                {{ $movie->the_loai }} · {{ $movie->thoi_luong }} phút · {{ $movie->ngay_khoi_chieu->format('d/m/Y') }}
                @if (!empty($movie->dinh_dang_ho_tro))
                    <span class="text-slate-400">· {{ implode(' / ', $movie->dinh_dang_ho_tro) }}</span>
                @endif
            </p>
            <p class="mt-2.5 text-xs text-slate-400">Ngôn ngữ: {{ $movie->ngon_ngu ?: 'Phụ đề Tiếng Việt' }} · Đạo diễn {{ $movie->dao_dien }}@if (! empty($movie->dien_vien)) / {{ $movie->dien_vien }} @endif</p>
            <p class="mt-2 max-w-xl text-xs leading-relaxed text-slate-300/90">{{ $movie->tom_tat }}</p>
        </div>
    </div>
</section>
@endsection

@section('content')
<div class="space-y-6">
    @if (! empty($dateNotice))
        <div role="status" class="rounded-xl bg-amber-500/12 px-4 py-3 text-xs text-amber-200">
            {{ $dateNotice }}
        </div>
    @endif

    <section id="showtimes-section" class="space-y-5">
        <form id="movie-detail-filter" method="GET" action="{{ route('movie.detail', $movie->ma_phim) }}" class="space-y-5">
            <input type="hidden" name="date" value="{{ $selectedDate }}" id="movie-date-input" />
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <h2 class="text-2xl font-bold tracking-tight text-white">Chọn suất chiếu của bạn</h2>
                <div class="grid grid-cols-1 sm:grid-cols-[1.3fr_1fr] gap-3 w-full sm:w-auto sm:min-w-[420px]">
                    <select id="movie-cinema-select" name="cinema" aria-label="Chọn rạp chiếu" onchange="this.form.submit()" class="h-10 w-full bg-[#1B1D27] text-white rounded-xl text-xs pl-3.5 pr-3 outline-none cursor-pointer">
                        <option value="ALL" {{ $selectedCinema === 'ALL' ? 'selected' : '' }}>So sánh: Tất cả cụm rạp</option>
                        @foreach ($cinemasList as $rap)
                            <option value="{{ $rap->ten_rap }}" {{ $selectedCinema === $rap->ten_rap ? 'selected' : '' }}>
                                Rạp: {{ $rap->ten_rap }}
                            </option>
                        @endforeach
                    </select>
                    <select id="movie-format-select" name="format" aria-label="Chọn định dạng" onchange="this.form.submit()" class="h-10 w-full bg-[#1B1D27] text-white rounded-xl text-xs pl-3.5 pr-3 outline-none cursor-pointer">
                        <option value="ALL" {{ $formatFilter === 'ALL' ? 'selected' : '' }}>Định dạng: Tất cả</option>
                        <option value="2D" {{ $formatFilter === '2D' ? 'selected' : '' }}>2D (Phụ đề & Lồng tiếng)</option>
                        <option value="2D Phụ đề" {{ $formatFilter === '2D Phụ đề' ? 'selected' : '' }}>2D Phụ đề</option>
                        <option value="2D Lồng tiếng" {{ $formatFilter === '2D Lồng tiếng' ? 'selected' : '' }}>2D Lồng tiếng</option>
                        <option value="3D" {{ $formatFilter === '3D' ? 'selected' : '' }}>3D</option>
                        <option value="IMAX" {{ $formatFilter === 'IMAX' ? 'selected' : '' }}>IMAX</option>
                        <option value="4DX" {{ $formatFilter === '4DX' ? 'selected' : '' }}>4DX</option>
                    </select>
                </div>
            </div>

            {{-- Thanh ngày gọn theo UI gốc (31547ba) + hỗ trợ Lịch khác --}}
            <div class="relative border-b border-white/[0.06] pb-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div id="movie-date-strip" role="tablist" aria-label="Chọn ngày xem phim" class="flex flex-wrap items-center gap-1">
                        @foreach ($dateOptions as $d)
                            @php $isSelected = $selectedDate === $d['key']; @endphp
                            <button
                                type="button"
                                data-date-chip="{{ $d['key'] }}"
                                aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                                onclick="window.cgvSelectMovieDate('{{ $d['key'] }}')"
                                class="h-8 rounded-full px-3.5 text-xs transition-colors cursor-pointer {{ $isSelected ? 'bg-[#D92D43] text-white font-semibold' : 'bg-transparent text-slate-400 hover:text-white font-medium' }}"
                            >
                                {{ $d['isToday'] ? $d['short'].' · Hôm nay' : $d['short'] }}
                            </button>
                        @endforeach

                        <button
                            type="button"
                            id="movie-outside-date-chip"
                            data-date-chip="{{ $isOutsideSevenDays ? $selectedDate : '' }}"
                            aria-pressed="{{ $isOutsideSevenDays ? 'true' : 'false' }}"
                            onclick="if (this.dataset.dateChip) window.cgvSelectMovieDate(this.dataset.dateChip)"
                            class="{{ $isOutsideSevenDays ? '' : 'hidden ' }}h-8 rounded-full px-3.5 text-xs bg-[#D92D43] text-white font-semibold cursor-pointer"
                        >
                            <span id="outside-chip-short">{{ $selCarbon->format('d/m') }}</span>
                            <span id="outside-chip-weekday" class="sr-only">{{ $selWeekday }}</span>
                        </button>
                    </div>

                    <button type="button" id="toggle-custom-date-btn" aria-expanded="false" aria-controls="movie-custom-date-popover" class="h-8 px-3 rounded-full text-xs font-medium text-slate-400 hover:text-white inline-flex items-center gap-1.5 shrink-0 cursor-pointer">
                        <x-icon name="calendar" class="size-3.5" />
                        <span>Lịch khác</span>
                    </button>
                </div>

                {{-- Bộ chọn ngày ngoài dải 7 ngày (NG06: khóa ngày quá khứ bằng min=today) --}}
                <div id="movie-custom-date-popover" role="dialog" aria-label="Chọn ngày xem phim khác" class="hidden mt-3 rounded-2xl bg-[#1B1D27] p-4 shadow-xl space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-white">Chọn ngày ngoài dải 7 ngày</span>
                        <button type="button" id="close-custom-date-btn" aria-label="Đóng chọn lịch khác" class="text-xs text-slate-400 hover:text-white cursor-pointer">
                            Đóng ✕
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <label for="movie-custom-date-input" class="sr-only">Chọn ngày tương lai</label>
                        <input
                            id="movie-custom-date-input"
                            type="date"
                            min="{{ $todayYmd }}"
                            value="{{ $selectedDate >= $todayYmd ? $selectedDate : $todayYmd }}"
                            class="h-9 px-3 rounded-xl bg-[#141620] text-white text-xs outline-none"
                        />
                        <button type="button" id="apply-custom-date-btn" class="h-9 px-4 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">
                            Xem ngày này
                        </button>
                    </div>

                    @if (! empty($beyondSevenDaysDates))
                        <div class="space-y-1.5 pt-1">
                            <p class="text-[11px] text-slate-400">Ngày đã mở bán xa hơn tại {{ $selectedCinema }}:</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($beyondSevenDaysDates as $fd)
                                    <button type="button" onclick="window.cgvSelectMovieDate('{{ $fd['key'] }}')" class="h-7 px-3 rounded-lg bg-[#141620] hover:bg-[#242733] text-xs font-semibold text-emerald-300 cursor-pointer">
                                        {{ $fd['label'] }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </form>

        <div id="movie-showtimes-container" aria-live="polite">
            @include('customer.partials.movie-showtimes-list')
        </div>

        <p class="text-xs text-slate-400 flex flex-wrap items-center gap-x-2 gap-y-1 pt-1">
            <span class="font-semibold text-[#E6B85C]">
                {{ \App\Support\CgvFormat::ageAudienceSentence($movie->nhan_do_tuoi) }}
            </span>
            <span>· Vui lòng mang giấy tờ xác minh độ tuổi khi đến rạp. Giá vé có thể thay đổi theo loại ghế.</span>
        </p>
    </section>
</div>
@endsection

@push('scripts')
<script>
    const movieDetailBaseUrl = @json(route('movie.detail', $movie->ma_phim));
    const dateStripEl = document.getElementById('movie-date-strip');
    const customPopover = document.getElementById('movie-custom-date-popover');
    const customToggleBtn = document.getElementById('toggle-custom-date-btn');
    const todayYmd = @json($todayYmd);

    let dateAbortCtrl = null;
    let dateRequestSeq = 0;

    function scrollActiveDateIntoView() {
        const active = document.querySelector('#movie-date-strip [data-date-chip][aria-pressed="true"]:not(.hidden)');
        if (active && typeof active.scrollIntoView === 'function') {
            active.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' });
        }
    }

    function markActiveChip(dateKey) {
        const chips = document.querySelectorAll('#movie-date-strip [data-date-chip]');
        let matchedInSeven = false;
        chips.forEach((chip) => {
            const isOutsideChip = chip.id === 'movie-outside-date-chip';
            if (isOutsideChip) return;
            const active = chip.dataset.dateChip === dateKey;
            if (active) matchedInSeven = true;
            chip.setAttribute('aria-pressed', active ? 'true' : 'false');
            chip.classList.toggle('bg-[#D92D43]', active);
            chip.classList.toggle('text-white', active);
            chip.classList.toggle('font-semibold', active);
            chip.classList.toggle('bg-transparent', !active);
            chip.classList.toggle('text-slate-400', !active);
            chip.classList.toggle('font-medium', !active);
        });

        const outsideChip = document.getElementById('movie-outside-date-chip');
        if (outsideChip) {
            outsideChip.classList.toggle('hidden', matchedInSeven);
            outsideChip.setAttribute('aria-pressed', matchedInSeven ? 'false' : 'true');
            if (!matchedInSeven) {
                outsideChip.dataset.dateChip = dateKey;
            }
        }
        scrollActiveDateIntoView();
    }

    window.cgvSelectMovieDate = async function (nextDate) {
        if (!nextDate || nextDate < todayYmd) {
            window.cgvToast('Không thể chọn ngày trong quá khứ.', 'warning');
            return;
        }

        const dateInput = document.getElementById('movie-date-input');
        const cinema = document.getElementById('movie-cinema-select')?.value || @json($selectedCinema);
        const format = document.getElementById('movie-format-select')?.value || @json($formatFilter);

        if (dateInput) dateInput.value = nextDate;
        markActiveChip(nextDate);
        customPopover?.classList.add('hidden');
        customToggleBtn?.setAttribute('aria-expanded', 'false');

        if (dateAbortCtrl) dateAbortCtrl.abort();
        dateAbortCtrl = new AbortController();
        const mySeq = ++dateRequestSeq;

        const container = document.getElementById('movie-showtimes-container');
        if (container) container.classList.add('opacity-60');

        try {
            const params = new URLSearchParams({ cinema, format, date: nextDate, partial: '1' });
            const res = await fetch(`${movieDetailBaseUrl}?${params.toString()}`, {
                signal: dateAbortCtrl.signal,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const data = await res.json();
            // Chỉ hiển thị kết quả của lựa chọn cuối khi bấm đổi ngày liên tiếp (NG02)
            if (mySeq !== dateRequestSeq) return;

            if (data?.ok && container) {
                container.innerHTML = data.html;
                const outsideChip = document.getElementById('movie-outside-date-chip');
                if (outsideChip && data.isOutsideSevenDays) {
                    outsideChip.dataset.dateChip = data.selectedDate;
                    document.getElementById('outside-chip-weekday').textContent = data.selectedDateWeekday || '';
                    document.getElementById('outside-chip-short').textContent = data.selectedDateShort || '';
                    outsideChip.classList.remove('hidden');
                }
                const pageUrl = new URL(window.location.href);
                pageUrl.searchParams.set('cinema', cinema);
                pageUrl.searchParams.set('format', format);
                pageUrl.searchParams.set('date', data.selectedDate);
                window.history.replaceState({}, '', pageUrl.toString());
            }
        } catch (err) {
            if (err?.name === 'AbortError') return;
        } finally {
            if (mySeq === dateRequestSeq && container) {
                container.classList.remove('opacity-60');
            }
        }
    };

    document.getElementById('date-strip-prev')?.addEventListener('click', () => {
        dateStripEl?.scrollBy({ left: -180, behavior: 'smooth' });
    });
    document.getElementById('date-strip-next')?.addEventListener('click', () => {
        dateStripEl?.scrollBy({ left: 180, behavior: 'smooth' });
    });

    customToggleBtn?.addEventListener('click', () => {
        const hidden = customPopover?.classList.contains('hidden');
        customPopover?.classList.toggle('hidden', !hidden);
        customToggleBtn.setAttribute('aria-expanded', hidden ? 'true' : 'false');
    });
    document.getElementById('close-custom-date-btn')?.addEventListener('click', () => {
        customPopover?.classList.add('hidden');
        customToggleBtn?.setAttribute('aria-expanded', 'false');
    });
    document.getElementById('apply-custom-date-btn')?.addEventListener('click', () => {
        const picked = document.getElementById('movie-custom-date-input')?.value;
        if (picked) window.cgvSelectMovieDate(picked);
    });

    document.addEventListener('DOMContentLoaded', scrollActiveDateIntoView);
</script>
@endpush
