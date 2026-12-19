@extends('layouts.base')

@section('body_class', 'bg-[#F5F6F9] text-[#141620]')

@php
    $mode = $mode ?? 'ops';
    $perms = $authPermissions ?? session('auth_permissions', []);
    $hasManagerPerm = in_array('QUAN_LY_RAP', $perms, true);
    $hasPosPerm = $hasManagerPerm || in_array('BAN_VE_HOAN_VE', $perms, true);
    $hasCheckinPerm = $hasManagerPerm || $hasPosPerm || in_array('SOAT_VE', $perms, true);
    $hasReportPerm = $hasManagerPerm || in_array('LICH_CHIEU_DOI_SOAT', $perms, true);

    $opsNav = collect([
        ['label' => 'Tổng quan vận hành', 'route' => 'ops.overview', 'icon' => 'layout-grid', 'allow' => true],
        ['label' => 'Bán vé', 'route' => 'ops.pos', 'icon' => 'ticket', 'allow' => $hasPosPerm],
        ['label' => 'Bắp nước', 'route' => 'ops.concessions', 'icon' => 'popcorn', 'allow' => $hasPosPerm],
        ['label' => 'Hoàn vé', 'route' => 'ops.refund', 'icon' => 'arrow-left-right', 'allow' => $hasPosPerm],
        ['label' => 'Giao ca', 'route' => 'ops.shift', 'icon' => 'clock', 'allow' => $hasPosPerm],
        ['label' => 'Soát vé QR', 'route' => 'ops.checkin', 'icon' => 'qr-code', 'allow' => $hasCheckinPerm],
    ])->where('allow', true)->values()->all();

    $adminNav = collect([
        ['label' => 'Phim & lịch chiếu', 'route' => 'admin.movies', 'icon' => 'film', 'allow' => $hasManagerPerm],
        ['label' => 'Phòng chiếu', 'route' => 'admin.rooms', 'icon' => 'layout-grid', 'allow' => $hasManagerPerm],
        ['label' => 'Giá vé & ưu đãi', 'route' => 'admin.pricing', 'icon' => 'tag', 'allow' => $hasManagerPerm],
        ['label' => 'Hội viên & nhân sự', 'route' => 'admin.people', 'icon' => 'users', 'allow' => $hasManagerPerm],
        ['label' => 'Báo cáo & đối soát', 'route' => 'admin.reports', 'icon' => 'bar-chart-3', 'allow' => $hasReportPerm],
        ['label' => 'Cấu hình web', 'route' => 'admin.settings', 'icon' => 'sliders-horizontal', 'allow' => $hasManagerPerm],
    ])->where('allow', true)->values()->all();

    $navItems = $mode === 'ops' ? $opsNav : $adminNav;
    $titleText = $mode === 'ops' ? 'Không gian vận hành' : 'Không gian quản trị';
    $workspaceHomeRoute = $hasManagerPerm ? route('admin.movies') : ($hasReportPerm ? route('admin.reports') : route('ops.overview'));
    $workspaceCinemaName = $activeCinema?->ten_rap ?? 'CGV Hùng Vương Plaza';
    $workspaceCinemaAddr = $activeCinema?->dia_chi ?? 'Quận 5, TP. Hồ Chí Minh';
@endphp

@section('shell')
<div class="min-h-screen lg:h-screen lg:overflow-hidden overflow-x-clip bg-[#F5F6F9] text-[#141620] flex flex-col lg:flex-row">
    {{-- Dark Left Sidebar --}}
    <aside class="lg:w-[236px] lg:h-full lg:shrink-0 lg:overflow-hidden bg-[#101117] text-white flex flex-col justify-between p-4">
        <div class="flex flex-col gap-3.5 lg:flex-1 lg:min-h-0">
            <div class="px-1 pt-1 shrink-0 flex items-center justify-between gap-2">
                <a href="{{ $workspaceHomeRoute }}">
                    <x-brand-logo :subtitle="$mode === 'ops' ? 'WORKSPACE' : 'MANAGEMENT'" />
                </a>
                <button type="button" onclick="window.cgvOpenModal('cgv-workspace-help-modal')" aria-label="Hướng dẫn thao tác" class="lg:hidden inline-flex items-center gap-1 rounded-lg bg-[#1A1D28] hover:bg-[#222634] px-2.5 py-1.5 text-[11px] font-semibold text-slate-200 cursor-pointer">
                    <x-icon name="help-circle" class="size-3.5" />
                    <span>Trợ giúp</span>
                </button>
            </div>

            <div class="rounded-xl bg-[#1A1D28] p-3 space-y-0.5 shrink-0">
                <p class="text-[9px] font-bold tracking-[0.12em] text-slate-400 uppercase">RẠP ĐANG LÀM VIỆC</p>
                <p class="text-[13px] font-bold text-white truncate">{{ $workspaceCinemaName }}</p>
                <p class="text-[11px] text-slate-400 truncate">{{ $workspaceCinemaAddr }}</p>
            </div>

            @if ($hasManagerPerm || $hasReportPerm)
                <div class="grid grid-cols-2 gap-1 rounded-xl bg-[#1A1D28] p-1 shrink-0">
                    <a href="{{ route('ops.overview') }}" class="h-8 rounded-lg text-xs font-semibold inline-flex items-center justify-center transition-colors {{ $mode === 'ops' ? 'bg-[#2A2F40] text-white shadow-xs' : 'text-slate-400 hover:text-white' }}">
                        Vận hành
                    </a>
                    <a href="{{ $hasManagerPerm ? route('admin.movies') : route('admin.reports') }}" class="h-8 rounded-lg text-xs font-semibold inline-flex items-center justify-center transition-colors {{ $mode === 'admin' ? 'bg-[#2A2F40] text-white shadow-xs' : 'text-slate-400 hover:text-white' }}">
                        Quản trị
                    </a>
                </div>
            @endif

            <nav id="cgv-workspace-nav" class="cgv-sidebar-scroll flex lg:flex-col gap-1 overflow-x-auto lg:overflow-x-hidden lg:overflow-y-auto lg:flex-1 lg:min-h-0 pb-1 lg:pb-0 lg:pr-1">
                @foreach ($navItems as $item)
                    @php $active = request()->routeIs($item['route']); @endphp
                    <a href="{{ route($item['route']) }}" data-cgv-ws-active="{{ $active ? '1' : '0' }}" class="shrink-0 flex items-center gap-2.5 rounded-xl px-3.5 py-2.5 text-xs font-medium whitespace-nowrap transition-colors {{ $active ? 'bg-[#D92D43] text-white font-semibold shadow-sm' : 'text-slate-300 hover:bg-white/6 hover:text-white' }}">
                        <x-icon :name="$item['icon']" class="size-4 shrink-0" />
                        <span>{{ $item['label'] }}</span>
                    </a>
                @endforeach
            </nav>
        </div>

        <button type="button" onclick="window.cgvOpenModal('cgv-workspace-help-modal')" class="hidden lg:block shrink-0 text-left rounded-xl bg-[#1A1D28] hover:bg-[#222634] p-3.5 space-y-1 transition-colors cursor-pointer mt-4">
            <p class="inline-flex items-center gap-1.5 text-xs font-bold text-white">
                <x-icon name="help-circle" class="size-3.5 text-slate-300" />
                Cần hỗ trợ?
            </p>
            <p class="text-[11px] leading-relaxed text-slate-400">
                Hướng dẫn thao tác<br />&amp; quy định nghiệp vụ
            </p>
        </button>
    </aside>

    {{-- Main Content Shell --}}
    <div class="flex-1 min-w-0 flex flex-col lg:h-full lg:overflow-hidden">
        <header class="shrink-0 bg-white">
            <div class="min-h-14 py-2 px-4 sm:px-7 flex flex-wrap items-center justify-between gap-2 sm:gap-4">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 sm:gap-5 min-w-0">
                    <p class="text-xs font-semibold text-[#1B2030]">{{ $titleText }}</p>
                    @if ($hasManagerPerm)
                        <span class="hidden sm:inline text-slate-300">·</span>
                        <a href="{{ route('home') }}" class="text-xs font-medium text-[#5E667A] hover:text-[#141620] transition-colors">
                            Trang khách hàng ↗
                        </a>
                    @endif
                </div>

                <div class="flex items-center gap-3 sm:gap-5 shrink-0">
                    <span class="hidden sm:inline text-xs font-medium text-slate-500">{{ now('Asia/Ho_Chi_Minh')->format('d / m / Y') }}</span>
                    @if ($hasManagerPerm)
                        <a href="{{ route('admin.notifications') }}" title="Xem thông báo & trạng thái hệ thống" class="relative p-1.5 rounded-lg hover:bg-slate-100 text-slate-600 {{ request()->routeIs('admin.notifications') ? 'bg-[#FFF1F3] text-[#D92D43]' : '' }}">
                            <x-icon name="bell" class="size-4" />
                            <span class="absolute top-1 right-1 size-1.5 rounded-full bg-[#D92D43]"></span>
                        </a>
                    @endif
                    <div class="relative" data-cgv-dropdown>
                        <button type="button" onclick="document.getElementById('cgv-staff-dropdown').classList.toggle('hidden')" class="text-right leading-tight rounded-lg px-2 py-1 hover:bg-slate-100 transition-colors cursor-pointer">
                            <p class="text-xs font-bold text-[#141620]">{{ $staffName ?? 'Nhân viên CGV' }}</p>
                            <p class="text-[10px] text-slate-400">{{ $staffSub ?? 'Vận hành rạp' }}</p>
                        </button>
                        <div id="cgv-staff-dropdown" data-cgv-dropdown-menu class="hidden absolute right-0 mt-1.5 w-40 rounded-xl bg-white p-1.5 shadow-xl z-50 text-xs">
                            <form method="POST" action="{{ route('auth.logout') }}">
                                @csrf
                                <button type="submit" class="w-full flex items-center gap-2 rounded-lg px-2.5 py-2 text-[#D92D43] hover:bg-rose-50 cursor-pointer">
                                    <x-icon name="log-out" class="size-3.5" />
                                    Đăng xuất
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <div class="cgv-main-scroll flex-1 lg:min-h-0 lg:overflow-y-auto">
            <main class="p-4 sm:p-7 pb-20 sm:pb-24 max-w-[1320px] w-full mx-auto">
                @yield('content')
            </main>
        </div>
    </div>
</div>

{{-- Help Dialog --}}
<div id="cgv-workspace-help-modal" data-cgv-modal class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-black/45">
    <div data-cgv-backdrop class="absolute inset-0"></div>
    <div class="relative z-10 w-full max-w-md max-h-[90vh] overflow-y-auto rounded-2xl bg-white text-[#141620] p-6 shadow-2xl">
        <div class="flex items-start justify-between">
            <div>
                <h3 class="text-base font-bold">Hướng dẫn thao tác &amp; quy định nghiệp vụ</h3>
                <p class="text-xs text-slate-500 mt-0.5">Tiêu chuẩn vận hành tại {{ $workspaceCinemaName }}</p>
            </div>
            <button type="button" onclick="window.cgvCloseModal('cgv-workspace-help-modal')" class="text-slate-400 hover:text-slate-700 px-1 cursor-pointer">✕</button>
        </div>
        <div class="space-y-2.5 text-xs text-slate-600 leading-relaxed mt-4">
            <p>• Kiểm tra giấy tờ tùy thân với khách xem phim nhãn C13, C16, C18 trước khi vào phòng.</p>
            <p>• Hoàn vé chỉ áp dụng trước giờ chiếu tối thiểu {{ $siteSettings['refundMinHours'] ?? 2 }} giờ và vé chưa qua cổng soát QR.</p>
            <p>• Cuối ca đối chiếu thực đếm tiền mặt và gửi biên bản giao ca cho quản lý phê duyệt.</p>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelector('#cgv-workspace-nav [data-cgv-ws-active="1"]')?.scrollIntoView({ block: 'nearest' });
});
</script>
@endsection
