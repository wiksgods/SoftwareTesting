@props(['value' => 'VE-88412', 'size' => 104])

<div class="inline-flex items-center justify-center bg-white" style="width: {{ $size }}px; height: {{ $size }}px;">
    {!! \App\Support\CgvFormat::qrSvg($value, (int) $size) !!}
</div>
