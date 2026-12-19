@props(['spec', 'overlay' => false])

@php
    $bannerStyle = match ($spec['tone']) {
        'success' => 'bg-[#EAF5EE] text-[#1F7A47]',
        'error' => 'bg-[#FFF1F3] text-[#C6283B]',
        default => 'bg-[#FFF4E4] text-[#A86512]',
    };
@endphp

<div class="rounded-2xl bg-white p-5 shadow-sm text-[#141620]">
    <div class="flex items-start justify-between gap-3">
        <h3 class="text-[15px] font-bold tracking-tight text-[#141620]">{{ $spec['title'] }}</h3>
        <button type="button" onclick="{{ $overlay ? "window.cgvCloseModal('cgv-system-modal-overlay')" : "window.cgvOpenSystemModal('{$spec['kind']}')" }}" class="text-slate-400 hover:text-slate-700 text-sm font-semibold px-1 cursor-pointer" aria-label="Đóng">✕</button>
    </div>

    <div class="mt-3 rounded-lg px-3 py-1.5 text-[11px] font-bold tracking-wide {{ $bannerStyle }}">
        {{ $spec['badge'] }}
    </div>

    <div class="mt-3.5 space-y-1.5 text-[12.5px] leading-relaxed text-[#475569] min-h-[72px]">
        @foreach ($spec['lines'] as $line)
            <p>{{ $line }}</p>
        @endforeach
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2.5">
        @if (!empty($spec['primaryUrl']))
            <a href="{{ $spec['primaryUrl'] }}" class="flex-1 h-10 rounded-lg bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs inline-flex items-center justify-center">
                {{ $spec['primaryLabel'] }}
            </a>
        @else
            <button
                type="button"
                onclick="window.cgvHandleSystemModalPrimary(this)"
                data-modal-kind="{{ $spec['kind'] }}"
                data-overlay="{{ $overlay ? '1' : '0' }}"
                data-primary-opens="{{ $spec['primaryOpensModal'] ?? '' }}"
                data-toast="{{ $spec['primaryToast'] ?? '' }}"
                data-toast-type="{{ $spec['primaryToastType'] ?? 'info' }}"
                data-title="{{ $spec['title'] }}"
                class="flex-1 h-10 rounded-lg bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs cursor-pointer"
            >
                {{ $spec['primaryLabel'] }}
            </button>
        @endif

        <button
            type="button"
            onclick="window.cgvDismissSystemModal(this, false)"
            data-overlay="{{ $overlay ? '1' : '0' }}"
            data-title="{{ $spec['title'] }}"
            class="h-10 rounded-lg bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] font-semibold text-xs cursor-pointer {{ !empty($spec['tertiaryLabel']) ? 'px-4' : 'flex-1' }}"
        >
            {{ $spec['secondaryLabel'] }}
        </button>

        @if (!empty($spec['tertiaryLabel']))
            <button
                type="button"
                onclick="window.cgvDismissSystemModal(this, true)"
                data-overlay="{{ $overlay ? '1' : '0' }}"
                data-title="{{ $spec['title'] }}"
                class="h-10 rounded-lg bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] font-semibold text-xs px-4 cursor-pointer"
            >
                {{ $spec['tertiaryLabel'] }}
            </button>
        @endif
    </div>
</div>
