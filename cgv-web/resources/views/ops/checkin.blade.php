@extends('layouts.workspace', ['mode' => 'ops'])

@section('title', 'Soát vé QR — CGV Workspace')

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#141620]">Đón khách vào suất chiếu.</h1>
            <p class="text-xs text-slate-500 mt-0.5">{{ $cinemaName ?? 'CGV Cinemas' }} · {{ $roomFilter }} · {{ $staffName }} · {{ $todayDmy ?? now('Asia/Ho_Chi_Minh')->format('d/m/Y') }}</p>
        </div>

        @if (! empty($lastResult))
            <div class="inline-flex rounded-xl bg-white p-1 gap-1 shadow-xs">
                <a href="{{ route('ops.checkin', ['stage' => 'pending', 'room' => $roomFilter, 'status' => $statusFilter]) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors {{ $scanStage === 'pending' ? 'bg-[#141620] text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    Chờ kiểm tra
                </a>
                <a href="{{ route('ops.checkin', ['stage' => 'admitted', 'room' => $roomFilter, 'status' => $statusFilter]) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors {{ $scanStage === 'admitted' ? 'bg-[#1F7A47] text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    Đã ghi nhận
                </a>
            </div>
        @endif
    </div>

    <div class="space-y-3">
        <form method="POST" action="{{ route('ops.checkin.post') }}" class="flex flex-col sm:flex-row gap-3">
            @csrf
            <input type="hidden" name="action" value="inspect" />
            <div class="relative flex-1">
                <input name="scan_code" value="{{ $lastResult['code'] ?? '' }}" placeholder="Quét hoặc nhập mã QR từng ghế... (VD: VE-88412, VE-88412-D5)" class="w-full h-10 px-3.5 pr-9 bg-white rounded-xl text-xs shadow-xs outline-none" />
                <x-icon name="search" class="size-3.5 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2" />
            </div>
            <select name="showtime_id" aria-label="Suất kiểm soát" class="h-10 w-full sm:w-64 max-w-full min-w-0 px-3 bg-white rounded-xl text-xs shadow-xs outline-none cursor-pointer">
                <option value="ALL" {{ ($expectedShowtimeId ?? 'ALL') === 'ALL' ? 'selected' : '' }}>Suất kiểm soát: Tất cả suất</option>
                @foreach ($showtimesList ?? [] as $scOpt)
                    <option value="{{ $scOpt->ma_suat }}" {{ ($expectedShowtimeId ?? 'ALL') === $scOpt->ma_suat ? 'selected' : '' }}>
                        {{ $scOpt->ma_suat }} · {{ $scOpt->phim?->ten_phim }} ({{ $scOpt->bat_dau->format('H:i d/m') }})
                    </option>
                @endforeach
            </select>
            <button type="submit" class="h-10 px-6 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs cursor-pointer">
                Quét mã QR
            </button>
        </form>

        <form method="GET" action="{{ route('ops.checkin') }}" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <select name="room" onchange="this.form.submit()" class="h-10 px-3 bg-white rounded-xl text-xs shadow-xs outline-none cursor-pointer">
                @forelse ($roomsList ?? [] as $rmOpt)
                    @php $rmLabel = "{$rmOpt->ten_phong} ({$rmOpt->dinh_dang_phong})"; @endphp
                    <option value="{{ $rmLabel }}" {{ $roomFilter === $rmLabel ? 'selected' : '' }}>Phòng chiếu: {{ $rmLabel }}</option>
                @empty
                    <option value="Phòng 03 (IMAX)" {{ $roomFilter === 'Phòng 03 (IMAX)' ? 'selected' : '' }}>Phòng chiếu: Phòng 03 (IMAX)</option>
                @endforelse
            </select>

            <select name="status" onchange="this.form.submit()" class="h-10 px-3 bg-white rounded-xl text-xs shadow-xs outline-none cursor-pointer">
                <option value="Tất cả lượt soát" {{ $statusFilter === 'Tất cả lượt soát' ? 'selected' : '' }}>Trạng thái: Tất cả lượt soát</option>
                <option value="Đã vào phòng" {{ $statusFilter === 'Đã vào phòng' ? 'selected' : '' }}>Trạng thái: Đã vào phòng</option>
                <option value="Từ chối" {{ $statusFilter === 'Từ chối' ? 'selected' : '' }}>Trạng thái: Từ chối</option>
            </select>
        </form>
    </div>

    {{-- Scanner Split Card --}}
    <div class="grid grid-cols-1 lg:grid-cols-[0.8fr_1.3fr] gap-4 items-stretch">
        <div class="rounded-2xl bg-[#141620] text-white p-5 flex flex-col items-center justify-between text-center gap-4">
            <p class="self-start text-[10px] font-bold tracking-[0.14em] text-slate-400 uppercase">VÉ ĐANG KIỂM TRA</p>
            @if (! empty($lastResult['code']))
                <div class="rounded-xl bg-white p-2.5 text-[#141620]">
                    <x-qr-code :value="$lastResult['code']" :size="112" />
                </div>
                <div>
                    <p class="text-base font-extrabold">{{ $lastResult['code'] }}</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">
                        {{ $scanStage === 'pending' ? 'Vé đang kiểm tra · Chưa ghi nhận vào phòng' : 'Đã xử lý lượt quét · Sẵn sàng vé tiếp theo' }}
                    </p>
                </div>
            @else
                <div class="rounded-xl bg-white/8 p-5 text-slate-300">
                    <x-icon name="qr-code" class="size-12 mx-auto opacity-75" />
                </div>
                <div>
                    <p class="text-sm font-bold text-white">Chưa có vé nào được quét</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">Quét mã QR hoặc nhập mã vé phía trên</p>
                </div>
            @endif
        </div>

        @if (empty($lastResult))
            <div class="rounded-2xl bg-white p-6 flex flex-col justify-center gap-2.5 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <h2 class="text-lg font-bold tracking-tight text-[#141620]">Sẵn sàng đón khách vào phòng chiếu</h2>
                <p class="text-xs text-slate-500 leading-relaxed">
                    Quét mã QR trên vé điện tử hoặc vé in tại quầy để hệ thống kiểm tra tính hợp lệ, đúng suất chiếu và độ tuổi theo quy định trước khi cho khách vào phòng.
                </p>
                <p class="text-[11px] text-slate-400">
                    Phòng đang chọn: <strong class="text-[#141620]">{{ $roomFilter }}</strong> · Đã có <strong class="text-[#141620]">{{ $logs->count() }}</strong> lượt soát ghi nhận gần đây.
                </p>
            </div>
        @elseif ($scanStage === 'pending')
            <div class="rounded-2xl bg-white p-6 flex flex-col justify-between gap-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
                <div class="space-y-3">
                    <h2 class="text-xl font-bold tracking-tight text-[#141620]">Kiểm tra vé trước khi vào phòng</h2>
                    <p class="text-sm font-semibold text-[#141620]">
                        {{ $lastResult['code'] }} · {{ $lastResult['movieTitle'] }} · {{ $lastResult['ageRating'] }} · Chưa sử dụng
                    </p>
                    <div class="space-y-1 text-xs text-slate-600 leading-relaxed">
                        <p>{{ $lastResult['room'] }} · {{ $lastResult['time'] }} · Ghế {{ str_replace(' · ', ', ', $lastResult['seats']) }}</p>
                        <p>Khách hàng: {{ $lastResult['holder'] }} · Sinh năm {{ $lastResult['birthYear'] }}</p>
                    </div>

                    <div class="space-y-1.5 pt-2 text-xs text-[#141620]">
                        <p class="flex items-center gap-2"><x-icon name="check" class="size-3.5 text-[#1F7A47]" />Mã QR hợp lệ &amp; đúng suất</p>
                        <p class="flex items-center gap-2"><x-icon name="check" class="size-3.5 text-[#1F7A47]" />Kiểm tra độ tuổi theo nhãn {{ $lastResult['ageRating'] }}</p>
                        <label class="flex items-center gap-2 cursor-pointer pt-0.5">
                            <input type="checkbox" class="size-4 rounded accent-[#D92D43] cursor-pointer" />
                            Phát kính 3D (nếu suất 3D)
                        </label>
                    </div>
                </div>

                <form method="POST" action="{{ route('ops.checkin.post') }}" class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
                    @csrf
                    <input type="hidden" name="scan_code" value="{{ $lastResult['code'] }}" />
                    <input type="hidden" name="showtime_id" value="{{ $expectedShowtimeId ?? 'ALL' }}" />
                    <button type="submit" name="action" value="admit" class="h-10 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white font-semibold text-xs cursor-pointer">
                        Ghi nhận vào phòng
                    </button>
                    <button type="submit" name="action" value="reject" class="h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] font-semibold text-xs cursor-pointer">
                        Từ chối &amp; ghi lý do
                    </button>
                </form>
            </div>
        @else
            <div class="rounded-2xl p-6 flex flex-col justify-between gap-4 {{ $scanStage === 'admitted' ? 'bg-[#EAF5EE]' : 'bg-[#FFF1F3]' }}">
                <div class="space-y-2">
                    <p class="text-[11px] font-bold tracking-wider uppercase {{ $scanStage === 'admitted' ? 'text-[#1F7A47]' : 'text-[#C6283B]' }}">
                        {{ $scanStage === 'admitted' ? '✓ ĐÃ GHI NHẬN VÀO PHÒNG' : '! TỪ CHỐI VÀO PHÒNG' }}
                    </p>
                    <h2 class="text-2xl font-extrabold tracking-tight {{ $scanStage === 'admitted' ? 'text-[#165D36]' : 'text-[#9B1C2C]' }}">
                        {{ $scanStage === 'admitted' ? 'Chúc bạn xem phim vui vẻ!' : 'Không đủ điều kiện vào phòng' }}
                    </h2>
                    <p class="text-sm font-semibold text-slate-700">{{ $lastResult['movieTitle'] }} · {{ $lastResult['ageRating'] }} · {{ $lastResult['time'] }}</p>
                </div>

                <div class="space-y-1">
                    <p class="text-4xl font-extrabold tracking-tight {{ $scanStage === 'admitted' ? 'text-[#165D36]' : 'text-[#9B1C2C]' }}">{{ $lastResult['seats'] }}</p>
                    <p class="text-xs text-slate-600">{{ $lastResult['room'] }}</p>
                </div>

                <div class="space-y-1.5 text-xs">
                    @if ($scanStage === 'admitted')
                        <p class="font-semibold text-[#1F7A47]">✓ Đúng suất chiếu &nbsp;&nbsp; ✓ Đủ tuổi {{ $lastResult['ageRating'] }} (SN {{ $lastResult['birthYear'] }})</p>
                    @else
                        <p class="font-semibold text-[#C6283B]">! Kiểm tra giấy tờ độ tuổi {{ $lastResult['ageRating'] }} tại quầy hỗ trợ</p>
                    @endif
                    <p class="text-[11px] text-slate-500">{{ $lastResult['note'] }}</p>
                </div>
            </div>
        @endif
    </div>

    <div class="rounded-2xl bg-white p-5 space-y-3 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
        <div class="flex flex-wrap items-center justify-between gap-2 sm:gap-3">
            <h2 class="text-base font-bold text-[#141620]">Lịch sử soát vé gần đây</h2>
            <button type="button" onclick="window.cgvOpenModal('cgv-age-rule-modal')" class="text-xs font-medium text-[#141620] hover:text-[#D92D43] cursor-pointer">
                Quy định nhãn độ tuổi
            </button>
        </div>

        <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[600px]">
            <thead>
                <tr class="bg-[#F8F9FC] text-[11px] text-slate-500">
                    <th class="py-2.5 px-3 font-medium">Mã vé</th>
                    <th class="py-2.5 px-3 font-medium">Phim / Suất</th>
                    <th class="py-2.5 px-3 font-medium">Ghế</th>
                    <th class="py-2.5 px-3 font-medium">Giờ soát</th>
                    <th class="py-2.5 px-3 font-medium">Kết quả</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($logs as $log)
                    <tr onclick="{{ !$log->cho_phep ? "window.cgvOpenSystemModal('age-denied')" : '' }}" class="{{ !$log->cho_phep ? 'cursor-pointer hover:bg-[#FFF1F3]/40' : '' }}">
                        <td class="py-2.5 px-3 text-xs font-semibold text-[#141620]">{{ $log->ma_ve }}</td>
                        <td class="py-2.5 px-3 text-xs text-slate-600">{{ $log->phim_va_suat }}</td>
                        <td class="py-2.5 px-3 text-xs text-slate-600">{{ $log->ghe }}</td>
                        <td class="py-2.5 px-3 text-xs text-slate-600">{{ $log->gio_soat }}</td>
                        <td class="py-2.5 px-3 text-xs font-bold {{ $log->cho_phep ? 'text-[#1F7A47]' : 'text-[#C6283B]' }}">{{ $log->ket_qua }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="py-6 text-center text-xs text-slate-400">Chưa có lượt soát vé nào khớp bộ lọc.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <a href="{{ route('ops.checkin', ['reset' => 1]) }}" class="w-full sm:w-48 h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] font-semibold text-xs inline-flex items-center justify-center">
        Làm mới
    </a>
</div>

<div id="cgv-age-rule-modal" data-cgv-modal class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-black/45">
    <div data-cgv-backdrop class="absolute inset-0"></div>
    <div class="relative z-10 w-full max-w-md max-h-[90vh] overflow-y-auto rounded-2xl bg-white text-[#141620] p-6 shadow-2xl">
        <div class="flex items-start justify-between">
            <div>
                <h3 class="text-base font-bold">Quy định nhãn độ tuổi rạp chiếu phim</h3>
                <p class="text-xs text-slate-500 mt-0.5">Theo Luật Điện ảnh 05/2022/QH15 tại CGV Việt Nam</p>
            </div>
            <button type="button" onclick="window.cgvCloseModal('cgv-age-rule-modal')" class="text-slate-400 hover:text-slate-700 px-1 cursor-pointer">✕</button>
        </div>
        <div class="space-y-2 text-xs text-slate-600 leading-relaxed mt-4">
            <p><strong>P:</strong> Phổ biến với khán giả ở mọi độ tuổi.</p>
            <p><strong>K:</strong> Phổ biến đến người xem dưới 13 tuổi với điều kiện xem cùng cha, mẹ hoặc người giám hộ.</p>
            <p><strong>C13:</strong> Khán giả từ đủ 13 tuổi trở lên.</p>
            <p><strong>C16:</strong> Khán giả từ đủ 16 tuổi trở lên (kiểm tra CCCD / VNeID / thẻ HSSV).</p>
            <p><strong>C18:</strong> Khán giả từ đủ 18 tuổi trở lên.</p>
            <p><strong>C:</strong> Không được phép phổ biến.</p>
        </div>
    </div>
</div>
@endsection
