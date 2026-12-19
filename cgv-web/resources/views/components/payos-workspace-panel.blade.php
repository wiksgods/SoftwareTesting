@props([
    'prefix' => 'pos',
    'title' => 'VietQR payOS',
    'hint' => 'Bấm "Tạo mã QR" để hiển thị VietQR nhận tiền trực tiếp.',
    'hidden' => true,
])

<div id="{{ $prefix }}-payos-panel" class="{{ $hidden ? 'hidden ' : '' }}rounded-xl bg-[#F3F5F9] p-3.5 space-y-2.5">
    <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-[#141620]">{{ $title }}</span>
        <button type="button" id="{{ $prefix }}-payos-generate" class="h-7 px-2.5 rounded-lg bg-[#141620] text-white text-[10px] font-semibold cursor-pointer">
            Tạo mã QR
        </button>
    </div>
    <div id="{{ $prefix }}-payos-result" class="hidden flex flex-col sm:flex-row sm:items-center gap-3">
        <div id="{{ $prefix }}-payos-qr-svg" class="bg-white rounded-lg p-1.5 w-[108px] h-[108px] shrink-0 flex items-center justify-center [&_svg]:w-full [&_svg]:h-full"></div>
        <div class="space-y-1 text-[11px] min-w-0 flex-1 break-words">
            <p id="{{ $prefix }}-payos-bank" class="font-bold text-[#141620] truncate"></p>
            <p id="{{ $prefix }}-payos-account" class="text-slate-600 tabular-nums"></p>
            <p id="{{ $prefix }}-payos-desc" class="text-[#D92D43] font-bold"></p>
            <a id="{{ $prefix }}-payos-link" href="#" target="_blank" rel="noopener" class="text-[10px] text-emerald-700 font-semibold hover:underline inline-block">Mở trang payOS →</a>
        </div>
    </div>
    <p id="{{ $prefix }}-payos-hint" class="text-[10px] text-slate-500">{{ $hint }}</p>
</div>
