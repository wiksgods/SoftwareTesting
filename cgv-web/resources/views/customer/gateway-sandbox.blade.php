@extends('layouts.customer')

@section('title', 'Cổng thanh toán thử nghiệm — CGV Cinemas')

@php
    $suat = $order->suatChieu;
    $phim = $suat?->phim;
    $phong = $suat?->phongChieu;
    $rap = $phong?->rapChieu;
@endphp

@section('content')
<div class="space-y-6 max-w-3xl mx-auto">
    <x-booking-steps-header
        title="Cổng thanh toán thử nghiệm (Sandbox)"
        :initialSeconds="$remainingSeconds"
        :currentStep="3"
        :expiresAt="$holdExpiresAtIso"
        :hasHold="true"
        :expiredRedirectUrl="route('booking.seats', $order->ma_suat ?? 'SC-101')"
    />

    <section id="sandbox-gateway-card" class="rounded-[18px] bg-[#141620] p-5 sm:p-6 space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-2">
            <div>
                <span class="inline-flex rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-bold text-emerald-300 uppercase tracking-wider">
                    CGV Sandbox Payment Gateway
                </span>
                <h2 class="mt-1.5 text-lg font-extrabold text-white">Xác thực thanh toán đơn {{ $order->ma_don }}</h2>
            </div>
            <div class="text-right">
                <span class="block text-[11px] text-slate-400">Số tiền cần thanh toán</span>
                <span class="text-2xl font-extrabold text-[#E6B85C] tabular-nums">{{ \App\Support\CgvFormat::vnd($amount) }}</span>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
            <div class="rounded-xl bg-[#11131B] p-3.5 space-y-1">
                <span class="text-[10px] uppercase tracking-wider text-slate-400">Phương thức &amp; Mã tra cứu</span>
                <p class="font-bold text-white">{{ $order->phuong_thuc }}</p>
                <p class="text-[11px] text-slate-400">Mã tra cứu cổng: <strong class="text-[#E6B85C]">{{ $reference }}</strong></p>
            </div>
            <div class="rounded-xl bg-[#11131B] p-3.5 space-y-1">
                <span class="text-[10px] uppercase tracking-wider text-slate-400">Thông tin vé giữ chỗ</span>
                <p class="font-bold text-white">{{ $phim?->ten_phim }} · {{ $rap?->ten_rap }}</p>
                <p class="text-[11px] text-slate-400">{{ $phong?->ten_phong }} · {{ $suat?->bat_dau?->format('H:i d/m/Y') }} · Ghế {{ $order->ghe_tom_tat }}</p>
            </div>
        </div>

        <div class="space-y-3 pt-1">
            <p class="text-xs font-semibold text-slate-300">Chọn kịch bản mô phỏng từ cổng thanh toán:</p>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <form method="POST" action="{{ route('gateway.confirm', $order->ma_don) }}">
                    @csrf
                    <input type="hidden" name="status" value="PAID" />
                    <input type="hidden" name="amount" value="{{ $amount }}" />
                    <input type="hidden" name="reference" value="{{ $reference }}" />
                    <input type="hidden" name="signature" value="{{ $sigPaid }}" />
                    <button type="submit" class="w-full h-11 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold cursor-pointer">
                        Thanh toán thành công
                    </button>
                </form>

                <form method="POST" action="{{ route('gateway.confirm', $order->ma_don) }}">
                    @csrf
                    <input type="hidden" name="status" value="PENDING_GATEWAY" />
                    <input type="hidden" name="amount" value="{{ $amount }}" />
                    <input type="hidden" name="reference" value="{{ $reference }}" />
                    <input type="hidden" name="signature" value="{{ $sigPending }}" />
                    <input type="hidden" name="reason" value="Khách đã bị trừ tiền trên ngân hàng, chờ cổng trả kết quả cuối." />
                    <button type="submit" class="w-full h-11 px-4 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold cursor-pointer">
                        Chờ xác nhận (Đã trừ tiền)
                    </button>
                </form>

                <form method="POST" action="{{ route('gateway.confirm', $order->ma_don) }}">
                    @csrf
                    <input type="hidden" name="status" value="FAILED" />
                    <input type="hidden" name="amount" value="{{ $amount }}" />
                    <input type="hidden" name="reference" value="{{ $reference }}" />
                    <input type="hidden" name="signature" value="{{ $sigFailed }}" />
                    <input type="hidden" name="reason" value="Thẻ/ví không đủ số dư hoặc ngân hàng từ chối giao dịch." />
                    <button type="submit" class="w-full h-11 px-4 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-bold cursor-pointer">
                        Mô phỏng thất bại
                    </button>
                </form>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
            <span class="text-[11px] text-slate-400">Máy chủ sẽ xác minh lại mã đơn, chữ ký và số tiền {{ \App\Support\CgvFormat::vnd($amount) }}.</span>
            <a href="{{ route('gateway.cancel', $order->ma_don) }}" class="h-9 px-4 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-xs font-semibold text-slate-200 inline-flex items-center">
                Hủy tại cổng &amp; quay về đơn
            </a>
        </div>
    </section>
</div>
@endsection
