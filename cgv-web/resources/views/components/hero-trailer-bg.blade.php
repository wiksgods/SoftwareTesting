@props(['movie', 'active' => true, 'index' => 0])

@php
    $embed = \App\Support\CgvFormat::trailerEmbed($movie->trailer_url ?? null);
    $hasVideo = $embed['kind'] === 'video';
    $mode = ($hasVideo && (($movie->hero_media_mode ?? 'image') === 'video')) ? 'video' : 'image';
    $thumbUrl = ($mode === 'video' && ! empty($embed['posterUrl'])) ? $embed['posterUrl'] : $movie->hero;
@endphp

<div
    data-hero-bg="{{ $index }}"
    data-has-video="{{ $hasVideo ? '1' : '0' }}"
    data-video-kind="{{ $embed['kind'] }}"
    data-hero-mode="{{ $mode }}"
    class="absolute inset-0 overflow-hidden transition-all duration-700 ease-out {{ $active ? 'opacity-100 scale-100' : 'opacity-0 scale-105 pointer-events-none' }}"
>
    <img
        data-hero-image
        data-has-server-poster="{{ ($mode === 'video' && ! empty($embed['posterUrl'])) ? '1' : '0' }}"
        src="{{ $thumbUrl }}"
        alt="{{ $movie->ten_phim }}"
        class="w-full h-full object-cover object-[center_35%]"
    />

    @if ($mode === 'video')
        <video
            data-hero-video-layer
            data-hero-mp4
            data-src="{{ $embed['videoUrl'] }}"
            poster="{{ $thumbUrl }}"
            preload="auto"
            muted
            loop
            playsinline
            disablepictureinpicture
            class="pointer-events-none absolute inset-0 w-full h-full object-cover object-[center_35%] opacity-0 transition-opacity duration-300"
        ></video>
    @endif
</div>
