{{-- Modal phát Trailer chuẩn dùng chung giữa Explore & Movie Detail (PH03) --}}
<div id="cgv-trailer-modal" data-cgv-modal role="dialog" aria-modal="true" aria-labelledby="trailer-modal-title" class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-black/75 backdrop-blur-[2px]">
    <div data-cgv-backdrop data-trailer-close class="absolute inset-0"></div>
    <div class="relative z-10 w-full max-w-2xl rounded-2xl bg-[#141620] text-white p-4 sm:p-6 shadow-2xl">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h3 id="trailer-modal-title" class="text-base font-bold truncate">Trailer chính thức</h3>
                <p id="trailer-modal-sub" class="text-xs text-slate-400 mt-0.5"></p>
            </div>
            <button type="button" data-trailer-close aria-label="Đóng trailer" class="h-8 px-2.5 rounded-lg bg-[#1B1D27] hover:bg-[#242733] text-slate-200 text-xs font-semibold cursor-pointer shrink-0">
                Đóng ✕
            </button>
        </div>
        <div class="mt-4 relative aspect-video rounded-xl overflow-hidden bg-black flex items-center justify-center">
            <iframe id="cgv-trailer-iframe" class="hidden w-full h-full border-0" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen title="Trình phát trailer"></iframe>
            <video id="cgv-trailer-video" class="hidden w-full h-full object-contain" controls playsinline></video>
        </div>
    </div>
</div>
