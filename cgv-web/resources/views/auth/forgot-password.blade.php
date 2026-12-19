@extends('layouts.auth')

@section('title', 'Quên mật khẩu — CGV Cinemas')

@section('hero_title')
    Hẹn bạn ở<br />suất chiếu tiếp theo.
@endsection

@section('hero_subtitle')
    Nhận liên kết đặt lại mật khẩu an toàn qua email.<br />Liên kết có giới hạn thời gian và dùng một lần.
@endsection

@section('content')
<div class="space-y-5">
    <div>
        <span class="inline-flex rounded-full bg-[#1F2230] px-3 py-1 text-[10px] font-bold tracking-[0.12em] text-slate-300 uppercase">
            KHÔI PHỤC TÀI KHOẢN
        </span>
        <h2 class="mt-3 text-[28px] font-bold tracking-tight text-white">Quên mật khẩu</h2>
        <p class="mt-1 text-xs text-slate-400">Nhập email đã đăng ký để nhận liên kết tạo mật khẩu mới.</p>
    </div>

    <form method="POST" action="{{ route('auth.forgot.post') }}" class="space-y-4">
        @csrf
        <div class="space-y-1.5">
            <label for="forgot-email-input" class="text-xs font-medium text-slate-300 block">Email tài khoản</label>
            <input
                id="forgot-email-input"
                type="email"
                name="email"
                value="{{ old('email', '') }}"
                placeholder="ten@email.com"
                class="w-full h-11 px-3.5 bg-[#1B1D27] text-white rounded-xl text-sm placeholder:text-slate-500 outline-none focus:ring-2 focus:ring-[#D92D43]/40"
            />
            @error('email')
                <p class="text-[11px] text-[#E6495E]">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="w-full h-11 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-sm inline-flex items-center justify-center cursor-pointer">
            Gửi liên kết đặt lại mật khẩu
            <x-icon name="arrow-right" class="size-4 ml-1.5" />
        </button>
    </form>

    @if (session('unverified_email'))
        <div class="rounded-xl bg-amber-500/12 p-3.5 space-y-2 text-xs">
            <p class="text-amber-200">Tài khoản chưa xác thực OTP nên chưa thể đặt lại mật khẩu.</p>
            <form method="POST" action="{{ route('auth.verify.resend') }}">
                @csrf
                <input type="hidden" name="email" value="{{ session('unverified_email') }}" />
                <button type="submit" class="font-semibold text-white bg-[#D92D43] hover:bg-[#be2438] px-3 py-1.5 rounded-lg cursor-pointer">
                    Gửi mã kích hoạt OTP ngay
                </button>
            </form>
        </div>
    @endif

    @if (! empty($sentEmail))
        <div class="rounded-xl bg-[#1B1D27] p-4 space-y-2.5 text-xs">
            <p class="font-semibold text-white">Đã gửi liên kết tới {{ $maskedSentEmail }}</p>
            <p class="text-slate-400 leading-relaxed">
                Nếu chưa thấy thư sau 1 phút, hãy kiểm tra mục Spam / Quảng cáo hoặc yêu cầu gửi lại liên kết mới bên dưới (sau 60 giây).
            </p>
            <form method="POST" action="{{ route('auth.forgot.post') }}">
                @csrf
                <input type="hidden" name="resend" value="1" />
                <button type="submit" class="text-[#E6495E] hover:underline font-semibold cursor-pointer">
                    Gửi lại liên kết đặt lại
                </button>
            </form>
        </div>
    @endif

    <div class="text-center pt-1">
        <a href="{{ route('auth.login') }}" class="inline-flex items-center gap-1.5 text-xs text-[#E6495E] hover:underline font-medium">
            <x-icon name="arrow-left" class="size-3.5" />
            Quay lại đăng nhập
        </a>
    </div>
</div>
@endsection
