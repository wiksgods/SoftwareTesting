@extends('layouts.workspace', ['mode' => 'admin'])

@section('title', 'Thông báo & Trạng thái hệ thống — CGV Management')

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#141620]">Thông báo rõ. Thao tác an tâm.</h1>
            <p class="text-xs text-slate-500 mt-0.5">Các trạng thái quan trọng trong hành trình khách hàng và vận hành.</p>
        </div>
        <a href="{{ route('admin.settings') }}" class="h-9 px-4 rounded-xl bg-white hover:bg-slate-50 shadow-xs text-xs font-semibold inline-flex items-center">
            Điều chỉnh thông số tại Cấu hình web →
        </a>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @foreach ($specs as $spec)
            <x-system-modal-card :spec="$spec" :overlay="false" />
        @endforeach
    </div>
</div>
@endsection
