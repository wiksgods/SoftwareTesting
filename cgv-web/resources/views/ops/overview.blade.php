@extends('layouts.workspace', ['mode' => 'ops'])

@section('title', 'Tổng quan vận hành — CGV Workspace')

@php
    $portalModules = [
        ['code' => '01', 'title' => 'POS bán vé', 'desc' => 'Chọn ghế, tra cứu hội viên, thu tiền và in vé.', 'cta' => 'Mở POS bán vé', 'route' => 'ops.pos'],
        ['code' => '02', 'title' => 'Bắp nước & hoàn vé', 'desc' => 'Bán combo, đổi phiếu online và hoàn vé hợp lệ.', 'cta' => 'Mở F&B & hoàn vé', 'route' => 'ops.concessions'],
        ['code' => '03', 'title' => 'Mở / đóng & bàn giao ca', 'desc' => 'Kiểm đếm két và lập biên bản giao ca.', 'cta' => 'Lập biên bản giao ca', 'route' => 'ops.shift'],
        ['code' => '04', 'title' => 'Soát vé & kiểm tra tuổi', 'desc' => 'Quét QR, kiểm tra nhãn P / C13 / C16 / C18.', 'cta' => 'Mở soát vé QR', 'route' => 'ops.checkin'],
        ['code' => '05', 'title' => 'Quản lý rạp', 'desc' => 'Phim, lịch chiếu, phòng, giá và nhân sự.', 'cta' => 'Phim / Phòng / Giá / NS', 'route' => 'admin.movies'],
        ['code' => '06', 'title' => 'Báo cáo & đối soát', 'desc' => 'Duyệt biên bản ca, thống kê và xuất báo cáo.', 'cta' => 'Mở báo cáo & đối soát', 'route' => 'admin.reports'],
    ];
    $checkedPercentStr = str_replace('.', ',', number_format((float) ($checkedPercent ?? 0), 1));
@endphp

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl sm:text-[30px] font-bold tracking-tight text-[#141620]">Toàn cảnh rạp, ngay lúc này.</h1>
        <p class="text-xs text-slate-500 mt-1">{{ $todayDmy }} · {{ $cinemaName }} · {{ $staffSub }}</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl bg-white p-5 space-y-1.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-xs text-slate-500">Suất chiếu hôm nay</p>
            <p class="text-2xl font-extrabold text-[#141620] tabular-nums">{{ number_format((int) ($todayShowtimesCount ?? 0), 0, ',', '.') }} suất</p>
            <p class="text-[11px] text-slate-400">{{ $roomsCount }} phòng chiếu · {{ $activeShowsCount }} suất đang mở bán</p>
        </div>
        <div class="rounded-2xl bg-white p-5 space-y-1.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-xs text-slate-500">Vé đã bán hôm nay</p>
            <p class="text-2xl font-extrabold text-[#141620] tabular-nums">{{ number_format($metrics['totalTicketsToday'], 0, ',', '.') }} vé</p>
            <p class="text-[11px] text-slate-400">Online {{ $metrics['onlineTicketsCount'] ?? 0 }} · Quầy {{ $metrics['posTicketsCount'] ?? 0 }}</p>
        </div>
        <div class="rounded-2xl bg-white p-5 space-y-1.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-xs text-slate-500">Đã soát vé QR tại rạp</p>
            <p class="text-2xl font-extrabold text-[#141620] tabular-nums">{{ number_format((int) ($checkedInCount ?? 0), 0, ',', '.') }} / {{ number_format((int) ($soldInCinemaCount ?? 0), 0, ',', '.') }}</p>
            <p class="text-[11px] text-slate-400">{{ $checkedPercentStr }}% đã vào phòng</p>
        </div>
        <div class="rounded-2xl bg-white p-5 space-y-1.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <p class="text-xs text-slate-500">Doanh thu hệ thống</p>
            <p class="text-2xl font-extrabold text-[#141620] tabular-nums">{{ \App\Support\CgvFormat::vnd($metrics['systemRevenue']) }}</p>
            <p class="text-[11px] text-slate-400">{{ $metrics['comboOrdersCount'] ?? 0 }} đơn combo · {{ $metrics['refundCount'] ?? 0 }} lượt hoàn</p>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        @foreach ($portalModules as $mod)
            <div class="rounded-2xl bg-white p-5 flex flex-col justify-between gap-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <div class="space-y-1.5">
                    <div class="flex items-center gap-2.5">
                        <span class="text-xs font-extrabold text-[#D92D43]">{{ $mod['code'] }}</span>
                        <h2 class="text-base font-bold text-[#141620]">{{ $mod['title'] }}</h2>
                    </div>
                    <p class="text-xs text-slate-500">{{ $mod['desc'] }}</p>
                </div>
                <a href="{{ route($mod['route']) }}" class="w-full h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] font-semibold text-xs inline-flex items-center justify-center">
                    {{ $mod['cta'] }}
                </a>
            </div>
        @endforeach
    </div>

    <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)] overflow-x-auto">
        <h2 class="text-lg font-bold text-[#141620]">Trạng thái phòng &amp; suất chiếu hiện tại</h2>
        <table class="w-full text-left border-collapse min-w-[700px]">
            <thead>
                <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                    <th class="py-2.5 px-3 font-medium">Phòng</th>
                    <th class="py-2.5 px-3 font-medium">Phim / Suất</th>
                    <th class="py-2.5 px-3 font-medium">Khung giờ</th>
                    <th class="py-2.5 px-3 font-medium">Vé đã bán</th>
                    <th class="py-2.5 px-3 font-medium">Đã soát QR</th>
                    <th class="py-2.5 px-3 font-medium">Trạng thái</th>
                    <th class="py-2.5 px-3 font-medium">Thao tác</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($liveRooms as $idx => $row)
                    <tr class="{{ $idx % 2 === 1 ? 'bg-[#F8F9FC]/70' : '' }}">
                        <td class="py-2.5 px-3 text-xs font-bold text-[#141620]">{{ $row['room'] }}</td>
                        <td class="py-2.5 px-3 text-xs text-[#141620]">{{ $row['movie'] }}</td>
                        <td class="py-2.5 px-3 text-xs text-[#141620]">{{ $row['time'] }}</td>
                        <td class="py-2.5 px-3 text-xs text-[#141620] tabular-nums">{{ $row['sold'] }}</td>
                        <td class="py-2.5 px-3 text-xs text-[#141620] tabular-nums">{{ $row['checked'] }}</td>
                        <td class="py-2.5 px-3 text-xs font-medium {{ $row['ok'] ? 'text-[#087B55]' : 'text-[#9A5A00]' }}">{{ $row['status'] }}</td>
                        <td class="py-2.5 px-3"><a href="{{ route($row['route']) }}" class="text-xs font-semibold text-[#C9243B] hover:underline">{{ $row['action'] }}</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
