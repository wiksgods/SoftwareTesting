@extends('layouts.customer')

@section('title', 'Kết quả thanh toán — CGV Cinemas')

@php
    $suat = $order->suatChieu;
    $phim = $suat?->phim;
    $phong = $suat?->phongChieu;
    $rap = $phong?->rapChieu;
@endphp

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    @if ($resultState === 'success')
        <div id="payment-result-success" class="rounded-[20px] bg-[#141620] p-6 sm:p-7 space-y-5">
            <div class="space-y-1.5">
                <span class="inline-flex rounded-full bg-emerald-500/15 px-3 py-1 text-[10px] font-bold text-emerald-300 uppercase tracking-wider">
                    ✓ Thanh toán thành công
                </span>
                <h1 class="text-2xl font-extrabold text-white">Đã xuất vé điện tử QR cho đơn {{ $order->ma_don }}</h1>
                <p class="text-xs text-slate-300">
                    {{ $phim?->ten_phim }} · {{ $rap?->ten_rap }} · {{ $phong?->ten_phong }} · Ghế {{ $order->ghe_tom_tat }}
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <div class="rounded-xl bg-[#11131B] p-3.5">
                    <span class="text-slate-400 block text-[10px] uppercase">Tổng thanh toán</span>
                    <strong class="text-base text-white tabular-nums">{{ \App\Support\CgvFormat::vnd($order->tong_thanh_toan) }}</strong>
                </div>
                <div class="rounded-xl bg-[#11131B] p-3.5">
                    <span class="text-slate-400 block text-[10px] uppercase">Mã tra cứu cổng</span>
                    <strong class="text-xs text-[#E6B85C]">{{ $order->ma_tra_cuu_cong ?: '—' }}</strong>
                </div>
                <div class="rounded-xl bg-[#11131B] p-3.5">
                    <span class="text-slate-400 block text-[10px] uppercase">Email xác nhận</span>
                    <strong class="text-xs {{ $order->email_gui_trang_thai === 'Đã gửi' ? 'text-emerald-400' : 'text-amber-300' }}">
                        {{ $order->email_gui_trang_thai }} ({{ $order->email_nhan_ve ?: 'Chưa có' }})
                    </strong>
                    @if ($order->email_gui_trang_thai === 'Gửi lỗi' && $order->email_gui_loi)
                        <p class="text-[11px] text-rose-300 mt-1 break-words">{{ $order->email_gui_loi }}</p>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3 pt-1">
                <a href="{{ route('tickets.index', ['ticket' => $order->ma_don]) }}" class="h-10 px-5 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-bold inline-flex items-center">
                    Mở Vé của tôi &amp; QR từng ghế
                    <x-icon name="arrow-right" class="size-3.5 ml-1.5" />
                </a>
                @if ($order->email_gui_trang_thai === 'Gửi lỗi')
                    <form method="POST" action="{{ route('tickets.resend_email', $order->ma_don) }}">
                        @csrf
                        <button type="submit" class="h-10 px-4 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-xs font-semibold text-amber-300 cursor-pointer">
                            Gửi lại email xác nhận
                        </button>
                    </form>
                @endif
            </div>
        </div>
    @elseif ($resultState === 'late_refund')
        <div id="payment-result-late-refund" class="rounded-[20px] bg-[#141620] p-6 sm:p-7 space-y-5 border border-amber-500/30">
            <div class="space-y-1.5">
                <span class="inline-flex rounded-full px-3 py-1 text-[10px] font-bold uppercase tracking-wider {{ $order->isFullyRefunded() ? 'bg-emerald-500/15 text-emerald-300' : 'bg-amber-500/15 text-amber-300' }}">
                    {{ $order->isFullyRefunded() ? '✓ Đã hoàn tiền tự động' : '⚠ Thanh toán trễ · Cần hoàn tiền' }}
                </span>
                <h1 class="text-2xl font-extrabold text-white">
                    {{ $order->isFullyRefunded()
                        ? 'Đã tự động hoàn tiền cho đơn '.$order->ma_don
                        : 'Đơn '.$order->ma_don.' đã quá giờ giữ ghế — đang xử lý hoàn tiền' }}
                </h1>
                <p class="text-xs text-amber-200 leading-relaxed">
                    {{ $order->ly_do_cong ?: 'Khoản thanh toán đến sau khi thời gian giữ ghế kết thúc nên chỗ đã được giải phóng. Hệ thống đã ghi nhận giao dịch và chuyển sang quy trình hoàn tiền cho bạn.' }}
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <div class="rounded-xl bg-[#11131B] p-3.5">
                    <span class="text-slate-400 block text-[10px] uppercase">Số tiền ghi nhận</span>
                    <strong class="text-base text-white tabular-nums">{{ \App\Support\CgvFormat::vnd($order->so_tien_da_hoan ?: $order->so_tien_can_hoan ?: $order->tong_thanh_toan) }}</strong>
                </div>
                <div class="rounded-xl bg-[#11131B] p-3.5">
                    <span class="text-slate-400 block text-[10px] uppercase">Mã theo dõi hoàn tiền</span>
                    <strong class="text-xs text-[#E6B85C]">{{ $order->ma_yeu_cau ?: $order->ma_tra_cuu_cong ?: $order->ma_don }}</strong>
                </div>
                <div class="rounded-xl bg-[#11131B] p-3.5">
                    <span class="text-slate-400 block text-[10px] uppercase">Trạng thái đơn</span>
                    <strong class="text-xs {{ $order->isFullyRefunded() ? 'text-emerald-400' : 'text-amber-300' }}">{{ $order->trang_thai }}</strong>
                </div>
            </div>

            @if ($order->phan_hoi_ho_tro)
                <p class="text-xs text-slate-300 rounded-xl bg-[#11131B] p-3.5">{{ $order->phan_hoi_ho_tro }}</p>
            @endif

            <div class="flex flex-wrap items-center gap-3 pt-1">
                <a href="{{ route('tickets.index', ['ticket' => $order->ma_don]) }}" class="h-10 px-5 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-bold inline-flex items-center">
                    Theo dõi hoàn tiền tại Vé của tôi
                </a>
                <a href="{{ route('booking.seats', $order->ma_suat ?? 'SC-101') }}" class="h-10 px-4 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-xs font-semibold text-slate-200 inline-flex items-center">
                    Đặt lại suất chiếu mới
                </a>
            </div>
        </div>
    @elseif ($resultState === 'pending')
        <div id="payment-result-pending" class="rounded-[20px] bg-[#141620] p-6 sm:p-7 space-y-5">
            <div class="space-y-1.5">
                <span class="inline-flex rounded-full bg-amber-500/15 px-3 py-1 text-[10px] font-bold text-amber-300 uppercase tracking-wider">
                    ⏳ Chờ xác nhận từ cổng
                </span>
                <h1 class="text-2xl font-extrabold text-white">Đơn {{ $order->ma_don }} đang chờ kết quả đối soát</h1>
                <p class="text-xs text-slate-300">
                    {{ $order->ly_do_cong ?: 'Hệ thống đã ghi nhận yêu cầu thanh toán và đang duy trì giữ ghế cho bạn trong lúc chờ đối soát với cổng.' }}
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <div class="rounded-xl bg-[#11131B] p-3.5">
                    <span class="text-slate-400 block text-[10px] uppercase">Mã tra cứu giao dịch</span>
                    <strong class="text-sm text-[#E6B85C]">{{ $order->ma_tra_cuu_cong ?: 'Đang cập nhật' }}</strong>
                </div>
                <div class="rounded-xl bg-[#11131B] p-3.5">
                    <span class="text-slate-400 block text-[10px] uppercase">Ghế đang duy trì</span>
                    <strong class="text-sm text-white">{{ $order->ghe_tom_tat }}</strong>
                </div>
                <div class="rounded-xl bg-[#11131B] p-3.5">
                    <span class="text-slate-400 block text-[10px] uppercase">Số tiền giao dịch</span>
                    <strong class="text-sm text-white tabular-nums">{{ \App\Support\CgvFormat::vnd($order->tong_thanh_toan) }}</strong>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3 pt-1">
                <form method="POST" action="{{ route('gateway.reconcile', $order->ma_don) }}">
                    @csrf
                    <input type="hidden" name="gateway_truth" value="PAID" />
                    <button type="submit" class="h-10 px-5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer">
                        Đối soát kết quả cổng (Xác nhận đã thu tiền)
                    </button>
                </form>

                <form method="POST" action="{{ route('gateway.reconcile', $order->ma_don) }}">
                    @csrf
                    <input type="hidden" name="gateway_truth" value="FAILED" />
                    <button type="submit" class="h-10 px-4 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-xs font-semibold text-amber-300 cursor-pointer">
                        Đối soát chưa thu tiền (Mở trả ghế / Thử lại)
                    </button>
                </form>
            </div>
        </div>
    @else
        <div id="payment-result-failed" class="rounded-[20px] bg-[#141620] p-6 sm:p-7 space-y-5">
            <div class="space-y-1.5">
                <span class="inline-flex rounded-full bg-rose-500/15 px-3 py-1 text-[10px] font-bold text-rose-300 uppercase tracking-wider">
                    ✕ Thanh toán thất bại
                </span>
                <h1 class="text-2xl font-extrabold text-white">Giao dịch cho đơn {{ $order->ma_don }} chưa thành công</h1>
                <p class="text-xs text-rose-200">
                    {{ $order->ly_do_cong ?: 'Giao dịch không thể hoàn tất. Bạn có thể chọn lại phương thức hoặc nhả ghế.' }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3 pt-1">
                @if ($order->trang_thai === 'Chờ thanh toán' && $order->ma_suat)
                    <a href="{{ route('booking.payment', $order->ma_suat) }}" class="h-10 px-5 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-bold inline-flex items-center">
                        Thử lại thanh toán đơn {{ $order->ma_don }}
                    </a>
                    <form method="POST" action="{{ route('booking.release', $order->ma_suat) }}">
                        @csrf
                        <button type="submit" class="h-10 px-4 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-xs font-semibold text-slate-200 cursor-pointer">
                            Nhả ghế &amp; chọn lại
                        </button>
                    </form>
                @else
                    <a href="{{ route('booking.seats', $order->ma_suat ?? 'SC-101') }}" class="h-10 px-5 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-bold inline-flex items-center">
                        Chọn ghế lại
                    </a>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
