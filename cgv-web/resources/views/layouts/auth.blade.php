@extends('layouts.base')

@section('body_class', 'dark bg-[#0E0F16] text-slate-100')

@section('shell')
<div class="dark min-h-screen bg-[#0E0F16] text-slate-100 flex flex-col">
    <header class="h-16 bg-[#101117]">
        <div class="mx-auto max-w-[1200px] h-full px-4 sm:px-6 flex items-center justify-between">
            <a href="{{ session('auth_type') ? route('home') : route('auth.login') }}"><x-brand-logo subtitle="CINEMAS" /></a>
            <div class="flex items-center gap-5 text-xs text-slate-400">
                @if (session('auth_type'))
                    <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 hover:text-white transition-colors">
                        <x-icon name="arrow-left" class="size-3.5" />
                        Về trang chủ
                    </a>
                @else
                    <a href="{{ route('auth.login') }}" class="hover:text-white transition-colors {{ request()->routeIs('auth.login') ? 'text-white font-semibold' : '' }}">Đăng nhập</a>
                    <a href="{{ route('auth.register') }}" class="hover:text-white transition-colors {{ request()->routeIs('auth.register', 'auth.verify') ? 'text-white font-semibold' : '' }}">Đăng ký</a>
                @endif
            </div>
        </div>
    </header>

    <div class="flex-1 flex items-center justify-center p-4 sm:p-8 pb-10">
        <div class="w-full max-w-[1060px] rounded-[24px] bg-[#141620] overflow-hidden shadow-2xl grid grid-cols-1 lg:grid-cols-[1.05fr_1fr] items-stretch">
            {{-- Left Hero Artwork Card --}}
            <div class="relative min-h-[200px] sm:min-h-[280px] lg:min-h-[580px] overflow-hidden bg-[#101117] flex flex-col justify-between p-6 sm:p-8">
                <img src="/images/dune-poster.jpg" alt="The Cinema Is Yours" class="absolute inset-0 w-full h-full object-cover object-center opacity-85" />
                <div class="absolute inset-0 bg-gradient-to-t from-[#0B0C12] via-[#0B0C12]/35 to-[#0B0C12]/55"></div>

                <div class="relative z-10">
                    <span class="inline-flex items-center rounded-full bg-[#1B1D27]/90 px-3 py-1 text-[10px] font-bold tracking-[0.12em] text-slate-200 uppercase">
                        THE CINEMA IS YOURS
                    </span>
                </div>

                <div class="relative z-10 max-w-sm space-y-3">
                    <h1 class="text-2xl sm:text-[32px] font-extrabold leading-[1.15] tracking-tight text-white">
                        @yield('hero_title')
                    </h1>
                    <p class="text-xs sm:text-[13px] leading-relaxed text-slate-300/90">
                        @yield('hero_subtitle')
                    </p>
                </div>
            </div>

            {{-- Right Form --}}
            <div class="flex flex-col justify-center p-6 sm:p-8 lg:p-10">
                @yield('content')
            </div>
        </div>
    </div>

    <footer class="bg-[#101117]/80 py-4 px-4 sm:px-6">
        <div class="mx-auto max-w-[1200px] flex flex-wrap items-center justify-center sm:justify-between gap-2 text-center sm:text-left text-xs text-slate-400">
            <span>CGV CINEMAS · Hỗ trợ 1900 6017</span>
            <button type="button" onclick="window.cgvToast('Tổng đài hỗ trợ CGV: 1900 6017 (08:00 – 22:00)', 'info')" class="inline-flex items-center gap-1.5 text-slate-300 hover:text-white transition-colors cursor-pointer">
                <x-icon name="help-circle" class="size-3.5" />
                Trợ giúp
            </button>
        </div>
    </footer>
</div>
@endsection
