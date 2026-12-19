@extends('layouts.auth')

@section('title', 'Tạo mật khẩu mới — CGV Cinemas')

@section('hero_title')
    Bảo vệ tài khoản<br />CGV của bạn.
@endsection

@section('hero_subtitle')
    Đặt mật khẩu mới có độ dài ít nhất 8 ký tự.<br />Liên kết này chỉ sử dụng một lần.
@endsection

@section('content')
<div class="space-y-5">
    <div>
        <span class="inline-flex rounded-full bg-[#1F2230] px-3 py-1 text-[10px] font-bold tracking-[0.12em] text-slate-300 uppercase">
            ĐẶT LẠI MẬT KHẨU
        </span>
        <h2 class="mt-3 text-[28px] font-bold tracking-tight text-white">Tạo mật khẩu mới</h2>
    </div>

    @if (! ($tokenValid ?? false))
        <div class="rounded-xl bg-rose-500/12 p-4 space-y-3 text-xs">
            <p class="text-rose-200 leading-relaxed">{{ $tokenError ?? 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.' }}</p>
            <a href="{{ route('auth.forgot') }}" class="inline-flex items-center justify-center h-9 px-4 rounded-lg bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold">
                Yêu cầu liên kết mới
            </a>
        </div>
    @else
        <form method="POST" action="{{ route('auth.password.update') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}" />
            <input type="hidden" name="email" value="{{ $email }}" />

            <div class="space-y-1.5">
                <label for="reset-password" class="text-xs font-medium text-slate-300 block">Mật khẩu mới</label>
                <x-password-input
                    id="reset-password"
                    name="password"
                    autocomplete="new-password"
                    placeholder="Ít nhất 8 ký tự"
                />
                @error('password')
                    <p class="text-[11px] text-[#E6495E]">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1.5">
                <label for="reset-password-confirm" class="text-xs font-medium text-slate-300 block">Nhập lại mật khẩu mới</label>
                <x-password-input
                    id="reset-password-confirm"
                    name="password_confirmation"
                    autocomplete="new-password"
                    placeholder="Nhập lại mật khẩu mới"
                />
            </div>

            <button type="submit" class="w-full h-11 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-sm inline-flex items-center justify-center cursor-pointer">
                Lưu mật khẩu mới
                <x-icon name="arrow-right" class="size-4 ml-1.5" />
            </button>
        </form>
    @endif

    <div class="text-center pt-1">
        <a href="{{ route('auth.login') }}" class="inline-flex items-center gap-1.5 text-xs text-[#E6495E] hover:underline font-medium">
            <x-icon name="arrow-left" class="size-3.5" />
            Quay lại đăng nhập
        </a>
    </div>
</div>
@endsection
