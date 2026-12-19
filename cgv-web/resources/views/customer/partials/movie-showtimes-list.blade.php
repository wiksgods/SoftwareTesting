@php
    $selectedFormatted = \Carbon\Carbon::parse($selectedDate, 'Asia/Ho_Chi_Minh')->format('d/m/Y');
@endphp

@if ($movieShowtimes->isEmpty())
    <div role="status" class="rounded-2xl bg-[#141620] p-7 sm:p-8 text-center space-y-3">
        <p class="text-sm sm:text-base font-bold text-white">Chưa có suất chiếu cho ngày này</p>
        <p class="text-xs text-slate-400">
            Chưa có suất chiếu cho {{ $movie->ten_phim }} vào ngày {{ $selectedFormatted }} tại {{ $selectedCinema }}{{ $formatFilter !== 'ALL' ? ' ('.$formatFilter.')' : '' }}.
        </p>

        @if (! empty($nearestOpenDate))
            <div class="pt-1">
                <p class="text-xs text-[#E6B85C] font-medium">
                    Ngày gần nhất còn suất tại {{ $selectedCinema }}: <strong>{{ $nearestOpenDate['formatted'] }}</strong>
                </p>
            </div>
        @endif

        <div class="flex flex-wrap justify-center gap-2.5 pt-2">
            @if (! empty($nearestOpenDate))
                <a
                    href="{{ route('movie.detail', ['id' => $movie->ma_phim, 'cinema' => $selectedCinema, 'format' => $formatFilter, 'date' => $nearestOpenDate['key']]) }}"
                    data-pick-date="{{ $nearestOpenDate['key'] }}"
                    onclick="if (window.cgvSelectMovieDate) { event.preventDefault(); window.cgvSelectMovieDate('{{ $nearestOpenDate['key'] }}'); }"
                    class="h-9 px-4 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-xs font-semibold text-white inline-flex items-center"
                >
                    Xem ngày {{ $nearestOpenDate['formatted'] }}
                    <x-icon name="arrow-right" class="size-3.5 ml-1.5" />
                </a>
            @endif
            @if ($formatFilter !== 'ALL')
                <a href="{{ route('movie.detail', ['id' => $movie->ma_phim, 'cinema' => $selectedCinema, 'date' => $selectedDate, 'format' => 'ALL']) }}" class="h-9 px-4 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-xs font-semibold text-white inline-flex items-center">
                    Xem tất cả định dạng
                </a>
            @endif
            <a href="{{ route('customer.schedule', ['cinema' => $selectedCinema, 'date' => $selectedDate]) }}" class="h-9 px-4 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-xs font-semibold text-slate-200 inline-flex items-center">
                Xem lịch toàn rạp
            </a>
        </div>
    </div>
@else
    @php
        $showsByCinema = $movieShowtimes->groupBy(fn ($st) => $st->phongChieu?->rapChieu?->ten_rap ?? 'CGV Cinemas');
        $multiCinema = $showsByCinema->count() > 1;
        $slotCounter = 0;
    @endphp
    <div class="space-y-6">
        @foreach ($showsByCinema as $cinemaTitle => $cinemaShows)
            @php
                $rapObj = $cinemaShows->first()?->phongChieu?->rapChieu;
            @endphp
            <div class="space-y-3.5">
                @if ($multiCinema)
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-sm font-bold text-white">{{ $cinemaTitle }}</h3>
                            @if ($rapObj?->thanh_pho)
                                <span class="text-[11px] font-medium text-[#E6B85C]">· {{ $rapObj->thanh_pho }}</span>
                            @endif
                        </div>
                        <span class="text-[11px] text-slate-400">{{ $cinemaShows->count() }} suất chiếu</span>
                    </div>
                @endif

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach ($cinemaShows as $st)
                        @include('customer.partials.showtime-slot-card', ['st' => $st, 'featured' => $slotCounter++ === 0])
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

    @if (! empty($nearestOpenDate))
        <div class="rounded-xl bg-[#1B1D27] px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="text-amber-200">
                Các suất trong ngày đã ngừng bán hoặc hết ghế. Ngày gần nhất còn suất tại {{ $selectedCinema }}: <strong>{{ $nearestOpenDate['formatted'] }}</strong>
            </span>
            <a
                href="{{ route('movie.detail', ['id' => $movie->ma_phim, 'cinema' => $selectedCinema, 'format' => $formatFilter, 'date' => $nearestOpenDate['key']]) }}"
                onclick="if (window.cgvSelectMovieDate) { event.preventDefault(); window.cgvSelectMovieDate('{{ $nearestOpenDate['key'] }}'); }"
                class="font-semibold text-[#E6495E] hover:underline"
            >
                Xem suất ngày {{ $nearestOpenDate['formatted'] }} →
            </a>
        </div>
    @endif
@endif
