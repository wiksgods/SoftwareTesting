@php
    $isPast = $st->isPast();
    $isClosed = $st->isClosed();
    $isSoldOut = $st->isSoldOut();
    $isBookable = $st->isBookable();
    $isFeatured = $isBookable && (($featured ?? false) || $st->baseFormatLabel() === 'IMAX');
    $audioLabel = $st->audioLabel();
    $minPrice = (int) ($st->getAttribute('min_price') ?? $st->gia_co_ban);
@endphp

<div class="rounded-2xl bg-[#141620] p-5 flex flex-col justify-between gap-4 {{ $isBookable ? '' : 'opacity-75' }} transition-colors">
    <div class="flex items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-1.5 min-w-0">
            <span class="text-xs font-bold text-white">{{ $st->baseFormatLabel() }}</span>
            @if ($audioLabel)
                <span class="text-[11px] font-medium text-[#E6B85C]">· {{ $audioLabel }}</span>
            @endif
        </div>

        @if ($isPast || $isClosed)
            <span class="text-[11px] font-semibold text-slate-400 shrink-0">Ngừng nhận đặt</span>
        @elseif ($isSoldOut)
            <span class="text-[11px] font-semibold text-rose-400 shrink-0">Hết ghế</span>
        @else
            <span class="text-[11px] text-slate-400 text-right shrink-0">{{ $st->phongChieu?->ten_phong }} · {{ $st->available_seats }}/{{ $st->total_seats }} ghế</span>
        @endif
    </div>

    <div class="flex items-baseline gap-1.5">
        <span class="text-2xl font-extrabold tracking-tight text-white tabular-nums">{{ $st->bat_dau->format('H:i') }}</span>
        <span class="text-xs font-medium text-slate-400 tabular-nums">~ {{ $st->ket_thuc->format('H:i') }}</span>
    </div>

    <div class="flex items-center justify-between gap-3 pt-1">
        <span class="text-xs text-slate-400">
            Từ <span class="font-semibold text-slate-200 tabular-nums">{{ \App\Support\CgvFormat::vnd($minPrice) }}</span>
        </span>

        @if ($isBookable)
            <a href="{{ route('booking.seats', $st->ma_suat) }}" class="h-9 px-3.5 rounded-xl text-xs font-semibold inline-flex items-center shrink-0 {{ $isFeatured ? 'bg-[#D92D43] hover:bg-[#be2438] text-white' : 'bg-[#1B1D27] hover:bg-[#242733] text-white' }}">
                Chọn ghế
                <x-icon name="arrow-right" class="size-3.5 ml-1.5" />
            </a>
        @elseif ($isSoldOut && ! $isPast && ! $isClosed)
            <span class="h-9 px-3.5 rounded-xl text-xs font-semibold inline-flex items-center bg-[#1B1D27] text-rose-300/80 cursor-not-allowed shrink-0">
                Hết ghế
            </span>
        @else
            <span class="h-9 px-3.5 rounded-xl text-xs font-semibold inline-flex items-center bg-[#1B1D27] text-slate-500 cursor-not-allowed shrink-0">
                Ngừng nhận đặt
            </span>
        @endif
    </div>
</div>
