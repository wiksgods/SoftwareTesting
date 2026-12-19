@extends('layouts.auth')

@section('title', 'Đăng ký hội viên — CGV Cinemas')

@section('hero_title')
    Bắt đầu hành trình<br />điện ảnh của bạn.
@endsection

@section('hero_subtitle')
    Đăng ký nhanh bằng email để nhận mã OTP kích hoạt,<br />đặt vé và tích điểm CGV Membership.
@endsection

@section('content')
<div class="space-y-4">
    <form method="POST" action="{{ route('auth.register.post') }}" class="space-y-3.5" novalidate>
        @csrf
        <div>
            <span class="inline-flex rounded-full bg-[#1F2230] px-3 py-1 text-[10px] font-bold tracking-[0.12em] text-slate-300 uppercase">
                BƯỚC 01 / 02 · ĐĂNG KÝ BẰNG EMAIL
            </span>
            <h2 class="mt-2.5 text-[26px] font-bold tracking-tight text-white">Tạo tài khoản mới</h2>
            <p class="text-xs text-slate-400">Không bắt buộc số điện thoại khi đăng ký.</p>
        </div>

        <div class="space-y-1">
            <label for="reg-name-input" class="text-xs font-medium text-slate-300 block">Họ và tên <span class="text-[#D92D43]">*</span></label>
            <input id="reg-name-input" name="ho_ten" type="text" value="{{ old('ho_ten', '') }}" placeholder="Nguyễn Văn A" class="w-full h-10 px-3 bg-[#1B1D27] text-white rounded-xl text-sm placeholder:text-slate-500 outline-none focus:ring-2 focus:ring-[#D92D43]/40" />
            @error('ho_ten')
                <p class="text-[11px] text-[#E6495E]">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-1">
            <label for="reg-email-input" class="text-xs font-medium text-slate-300 block">Email <span class="text-[#D92D43]">*</span></label>
            <input id="reg-email-input" name="email" type="email" value="{{ old('email', '') }}" placeholder="ten@email.com" class="w-full h-10 px-3 bg-[#1B1D27] text-white rounded-xl text-sm placeholder:text-slate-500 outline-none focus:ring-2 focus:ring-[#D92D43]/40" />
            @error('email')
                <p class="text-[11px] text-[#E6495E]">{{ $message }}</p>
            @else
                <p id="reg-email-hint" class="text-[11px] text-slate-500">Hệ thống sẽ gửi mã OTP 6 chữ số đến email này.</p>
            @enderror
            <p id="reg-email-live-error" class="hidden text-[11px] text-[#E6495E]">Email không đúng định dạng (VD: ten@domain.com).</p>
        </div>

        @if (session('duplicate_active_email'))
            <div class="rounded-xl bg-[#1B1D27] p-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                <span class="text-slate-300">Email đã đăng ký trước đó:</span>
                <div class="flex items-center gap-3">
                    <a href="{{ route('auth.login') }}" class="font-semibold text-[#E6495E] hover:underline">Đăng nhập</a>
                    <span class="text-slate-600">·</span>
                    <a href="{{ route('auth.forgot') }}" class="font-semibold text-slate-200 hover:underline">Quên mật khẩu</a>
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="space-y-1">
                <label for="reg-password-input" class="text-xs font-medium text-slate-300 block">Mật khẩu <span class="text-[#D92D43]">*</span></label>
                <x-password-input
                    id="reg-password-input"
                    name="password"
                    autocomplete="new-password"
                    placeholder="Ít nhất 8 ký tự"
                    inputClass="w-full h-10 px-3 pr-10 bg-[#1B1D27] text-white rounded-xl text-sm placeholder:text-slate-500 outline-none focus:ring-2 focus:ring-[#D92D43]/40"
                />
                @error('password')
                    <p class="text-[11px] text-[#E6495E]">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1">
                <label for="reg-password-confirm-input" class="text-xs font-medium text-slate-300 block">Xác nhận mật khẩu <span class="text-[#D92D43]">*</span></label>
                <x-password-input
                    id="reg-password-confirm-input"
                    name="password_confirmation"
                    autocomplete="new-password"
                    placeholder="Nhập lại mật khẩu"
                    inputClass="w-full h-10 px-3 pr-10 bg-[#1B1D27] text-white rounded-xl text-sm placeholder:text-slate-500 outline-none focus:ring-2 focus:ring-[#D92D43]/40"
                />
                <p id="reg-confirm-live-error" class="hidden text-[11px] text-[#E6495E]">Mật khẩu xác nhận chưa khớp.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="space-y-1">
                <label for="reg-phone-input" class="text-xs font-medium text-slate-400 block">Số điện thoại (tùy chọn)</label>
                <input id="reg-phone-input" name="so_dien_thoai" type="text" value="{{ old('so_dien_thoai', '') }}" placeholder="Có thể bỏ trống" class="w-full h-10 px-3 bg-[#1B1D27] text-white rounded-xl text-sm placeholder:text-slate-500 outline-none" />
                @error('so_dien_thoai')
                    <p class="text-[11px] text-[#E6495E]">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-1">
                <label for="reg-dob-input" class="text-xs font-medium text-slate-400 block">Ngày sinh (tùy chọn)</label>
                <input id="reg-dob-input" name="ngay_sinh" type="text" value="{{ old('ngay_sinh', '') }}" placeholder="DD/MM/YYYY" class="w-full h-10 px-3 bg-[#1B1D27] text-white rounded-xl text-sm placeholder:text-slate-500 outline-none" />
            </div>
        </div>

        <div class="space-y-1 pt-0.5">
            <label class="inline-flex items-center gap-2 text-xs text-slate-300 cursor-pointer">
                <input type="checkbox" name="agreed" value="1" {{ old('agreed') ? 'checked' : '' }} class="size-4 rounded accent-[#D92D43] cursor-pointer" />
                Đồng ý Điều khoản &amp; Chính sách Hội viên CGV
            </label>
            @error('agreed')
                <p class="text-[11px] text-[#E6495E]">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="w-full h-11 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-sm inline-flex items-center justify-center cursor-pointer">
            Đăng ký &amp; Gửi mã OTP
            <x-icon name="arrow-right" class="size-4 ml-1.5" />
        </button>
    </form>

    @if (session('duplicate_pending_email'))
        <div class="rounded-xl bg-amber-500/12 p-3 flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="text-amber-200">Tài khoản đang chờ xác thực email.</span>
            <form method="POST" action="{{ route('auth.verify.resend') }}">
                @csrf
                <input type="hidden" name="email" value="{{ session('duplicate_pending_email') }}" />
                <button type="submit" class="font-semibold text-white bg-[#D92D43] hover:bg-[#be2438] px-3 py-1.5 rounded-lg cursor-pointer">
                    Yêu cầu gửi lại mã
                </button>
            </form>
        </div>
    @endif

    <p class="text-center text-xs text-slate-400">
        Đã có tài khoản?
        <a href="{{ route('auth.login') }}" class="text-[#E6495E] hover:underline font-semibold">Đăng nhập ngay</a>
    </p>
</div>
@endsection

@push('scripts')
<script>
    const emailInput = document.getElementById('reg-email-input');
    const pwInput = document.getElementById('reg-password-input');
    const confirmInput = document.getElementById('reg-password-confirm-input');

    emailInput?.addEventListener('input', () => {
        const val = emailInput.value.trim();
        const invalid = val.length > 0 && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val);
        document.getElementById('reg-email-live-error')?.classList.toggle('hidden', !invalid);
        document.getElementById('reg-email-hint')?.classList.toggle('hidden', invalid);
    });

    function checkPasswordMatch() {
        const p1 = pwInput?.value || '';
        const p2 = confirmInput?.value || '';
        const mismatch = p2.length > 0 && p1 !== p2;
        document.getElementById('reg-confirm-live-error')?.classList.toggle('hidden', !mismatch);
    }
    pwInput?.addEventListener('input', checkPasswordMatch);
    confirmInput?.addEventListener('input', checkPasswordMatch);
</script>
@endpush
