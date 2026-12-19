@extends('layouts.auth')

@section('title', 'Xác thực OTP Email — CGV Cinemas')

@section('hero_title')
    Kích hoạt tài khoản<br />bằng mã OTP.
@endsection

@section('hero_subtitle')
    Nhập mã xác thực 6 chữ số được gửi tới email<br />để hoàn tất bảo mật cho tài khoản của bạn.
@endsection

@section('content')
<div class="space-y-5">
    <div class="flex items-center justify-between gap-2">
        <a href="{{ route('auth.register') }}" class="inline-flex items-center gap-1.5 text-xs text-slate-400 hover:text-white transition-colors">
            <x-icon name="arrow-left" class="size-3.5" />
            Quay lại đăng ký
        </a>
        <button type="button" id="toggle-edit-email-btn" class="text-xs text-[#E6495E] hover:underline font-semibold cursor-pointer">
            Sửa email
        </button>
    </div>

    <div>
        <span class="inline-flex rounded-full bg-[#1F2230] px-3 py-1 text-[10px] font-bold tracking-[0.12em] text-slate-300 uppercase">
            BƯỚC 02 / 02 · XÁC THỰC EMAIL
        </span>
        <h2 class="mt-3 text-[26px] font-bold tracking-tight text-white">Nhập mã kích hoạt OTP</h2>
        <p class="mt-1 text-xs text-slate-400 leading-relaxed">
            Mã xác thực gồm 6 chữ số đã được gửi tới <span class="text-white font-semibold">{{ $status['masked_email'] }}</span>.
        </p>
    </div>

    {{-- Form Sửa Email --}}
    <form method="POST" action="{{ route('auth.verify.change_email') }}" id="edit-email-form" class="{{ ($editEmailMode || $errors->has('new_email')) ? '' : 'hidden ' }}rounded-xl bg-[#1B1D27] p-3.5 space-y-2.5">
        @csrf
        <label for="new-email-input" class="text-xs font-medium text-slate-300 block">Nhập email chính xác để nhận mã mới</label>
        <div class="flex flex-col sm:flex-row gap-2">
            <input id="new-email-input" type="email" name="new_email" value="{{ old('new_email', '') }}" placeholder="emailmoi@domain.com" class="flex-1 min-w-0 h-9 px-3 bg-[#141620] text-white rounded-lg text-xs outline-none" />
            <button type="submit" class="h-9 px-3.5 shrink-0 rounded-lg bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">
                Cập nhật
            </button>
        </div>
        @error('new_email')
            <p class="text-[11px] text-[#E6495E]">{{ $message }}</p>
        @enderror
        @if (session('duplicate_active_email'))
            <p class="text-[11px] text-slate-300">
                <a href="{{ route('auth.login') }}" class="text-[#E6495E] hover:underline font-semibold">Đăng nhập</a>
                hoặc
                <a href="{{ route('auth.forgot') }}" class="text-white hover:underline font-semibold">Quên mật khẩu</a>.
            </p>
        @endif
    </form>

    {{-- Form Nhập OTP --}}
    <form method="POST" action="{{ route('auth.verify.post') }}" id="otp-verify-form" class="space-y-4">
        @csrf
        <input type="hidden" name="otp" id="otp-hidden-value" value="" />

        <div class="grid grid-cols-6 gap-1.5 sm:gap-2.5">
            @for ($idx = 0; $idx < 6; $idx++)
                <input
                    type="text"
                    inputmode="numeric"
                    maxlength="1"
                    value=""
                    data-otp-slot="{{ $idx }}"
                    aria-label="Chữ số OTP {{ $idx + 1 }}"
                    class="h-11 sm:h-12 w-full min-w-0 text-center rounded-xl bg-[#1B1D27] text-white font-bold text-base outline-none focus:ring-2 focus:ring-[#D92D43]"
                />
            @endfor
        </div>

        @error('otp')
            <div class="rounded-xl bg-rose-500/12 p-3 text-xs text-rose-200 leading-relaxed">
                {{ $message }}
            </div>
        @enderror

        <button type="submit" class="w-full h-11 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-sm inline-flex items-center justify-center cursor-pointer">
            Xác nhận kích hoạt
            <x-icon name="arrow-right" class="size-4 ml-1.5" />
        </button>
    </form>

    <div class="flex flex-col items-center gap-2 text-xs text-slate-400">
        <p class="text-[11px] text-slate-500">
            Mã có hiệu lực {{ \App\Services\AuthService::OTP_EXPIRE_MINUTES }} phút · Tối đa {{ $status['max_attempts'] }} lần thử ({{ $status['attempts_used'] }}/{{ $status['max_attempts'] }} đã thử)
        </p>

        <form method="POST" action="{{ route('auth.verify.resend') }}" class="text-center">
            @csrf
            <span id="otp-timer-wrap" class="{{ ($status['cooldown'] ?? 0) > 0 ? '' : 'hidden' }}">
                Gửi lại mã sau <span id="otp-countdown" class="font-semibold text-white">{{ $status['cooldown'] ?? 0 }}</span>s
            </span>
            <button type="submit" id="otp-resend-btn" class="{{ ($status['cooldown'] ?? 0) > 0 ? 'hidden ' : '' }}text-[#E6495E] hover:underline font-semibold cursor-pointer">
                Gửi lại mã OTP mới
            </button>
        </form>
    </div>

    <p class="pt-1 text-center text-xs text-slate-400">
        Đã kích hoạt?
        <a href="{{ route('auth.login') }}" class="text-[#E6495E] hover:underline font-semibold">Đăng nhập ngay</a>
    </p>
</div>
@endsection

@push('scripts')
<script>
    document.getElementById('toggle-edit-email-btn')?.addEventListener('click', () => {
        document.getElementById('edit-email-form')?.classList.toggle('hidden');
    });

    const otpSlots = Array.from(document.querySelectorAll('[data-otp-slot]'));
    const hiddenOtp = document.getElementById('otp-hidden-value');
    if (otpSlots.length && hiddenOtp) {
        const syncOtp = () => {
            hiddenOtp.value = otpSlots.map(s => s.value).join('');
        };
        otpSlots.forEach((slot, idx) => {
            slot.addEventListener('input', () => {
                slot.value = slot.value.replace(/\D/g, '').slice(0, 1);
                syncOtp();
                if (slot.value && otpSlots[idx + 1]) otpSlots[idx + 1].focus();
            });
            slot.addEventListener('keydown', (e) => {
                if (e.key === 'Backspace' && !slot.value && otpSlots[idx - 1]) otpSlots[idx - 1].focus();
            });
            slot.addEventListener('paste', (e) => {
                const text = (e.clipboardData?.getData('text') || '').replace(/\D/g, '').slice(0, 6);
                if (text.length > 0) {
                    e.preventDefault();
                    text.split('').forEach((ch, i) => {
                        if (otpSlots[i]) otpSlots[i].value = ch;
                    });
                    syncOtp();
                    otpSlots[Math.min(5, text.length - 1)]?.focus();
                }
            });
        });
    }

    let c = Number(@json((int) ($status['cooldown'] ?? 0)));
    if (c > 0) {
        const cdEl = document.getElementById('otp-countdown');
        const timer = setInterval(() => {
            c = Math.max(0, c - 1);
            if (cdEl) cdEl.textContent = String(c);
            if (c === 0) {
                clearInterval(timer);
                document.getElementById('otp-timer-wrap')?.classList.add('hidden');
                document.getElementById('otp-resend-btn')?.classList.remove('hidden');
            }
        }, 1000);
    }
</script>
@endpush
