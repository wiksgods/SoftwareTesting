@extends('layouts.base')

@section('title', 'Không có quyền truy cập — CGV Cinemas')
@section('body_class', 'dark bg-[#0E0F16] text-slate-100')

@php
    $authType = session('auth_type');
    $perms = session('auth_permissions', []);
    $returnUrl = route('auth.login');
    $returnLabel = 'Về trang đăng nhập';

    if ($authType === 'customer') {
        $returnUrl = route('home');
        $returnLabel = 'Về trang đặt vé';
    } elseif ($authType === 'staff') {
        if (in_array('QUAN_LY_RAP', $perms, true)) {
            $returnUrl = route('admin.movies');
            $returnLabel = 'Về không gian quản trị';
        } elseif (in_array('LICH_CHIEU_DOI_SOAT', $perms, true)) {
            $returnUrl = route('admin.reports');
            $returnLabel = 'Về báo cáo đối soát';
        } else {
            $returnUrl = route('ops.overview');
            $returnLabel = 'Về không gian vận hành';
        }
    }
@endphp

@section('shell')
<div class="min-h-screen bg-[#0E0F16] flex items-center justify-center p-6">
    <div class="max-w-md w-full rounded-2xl bg-[#141620] p-7 text-center space-y-4 shadow-2xl">
        <span class="inline-flex rounded-full bg-rose-500/15 px-3 py-1 text-[11px] font-bold tracking-wider text-rose-300 uppercase">
            403 · TRUY CẬP BỊ TỪ CHỐI
        </span>
        <h1 class="text-xl font-bold text-white">Bạn không có quyền truy cập khu vực này</h1>
        <p class="text-xs text-slate-400 leading-relaxed">
            Tài khoản hiện tại không được phân quyền mở đường dẫn này. Vui lòng quay lại khu vực đúng vai trò của bạn.
        </p>
        <div class="pt-2 flex flex-wrap justify-center gap-3">
            <a href="{{ $returnUrl }}" class="h-10 px-5 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold inline-flex items-center">
                {{ $returnLabel }}
            </a>
            <form method="POST" action="{{ route('auth.logout') }}">
                @csrf
                <button type="submit" class="h-10 px-4 rounded-xl bg-[#1B1D27] hover:bg-[#242733] text-slate-200 text-xs font-semibold cursor-pointer">
                    Đăng xuất
                </button>
            </form>
        </div>
    </div>
</div>
@endsection
