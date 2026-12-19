@props(['subtitle' => 'CINEMAS', 'class' => ''])

<span {{ $attributes->merge(['class' => 'inline-flex items-baseline gap-1.5 text-left transition-opacity hover:opacity-90 '.$class]) }}>
    <span class="text-[22px] font-extrabold tracking-[-0.04em] text-[#D92D43]">CGV</span>
    <span class="text-[9px] font-semibold tracking-[0.18em] text-white/75 uppercase">{{ $subtitle }}</span>
</span>
