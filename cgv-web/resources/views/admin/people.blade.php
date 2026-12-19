@extends('layouts.workspace', ['mode' => 'admin'])

@section('title', 'Hội viên & nhân sự — CGV Management')

@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-[#141620]">Con người &amp; đặc quyền.</h1>
        <p class="text-xs text-slate-500 mt-0.5">Chăm sóc hội viên và cấp đúng quyền cho từng vai trò.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
        {{-- Left: Members --}}
        <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-bold text-[#141620]">Hội viên CGV</h2>
                <form method="POST" action="{{ route('admin.people.post') }}">
                    @csrf
                    <input type="hidden" name="action" value="add_member" />
                    <button type="submit" class="h-8 px-3 rounded-lg bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-[11px] font-semibold cursor-pointer">
                        + Thêm hội viên
                    </button>
                </form>
            </div>

            <form method="GET" action="{{ route('admin.people') }}" class="space-y-2.5">
                <input type="hidden" name="sq" value="{{ $staffSearch }}" />
                <input type="hidden" name="role" value="{{ $roleFilter }}" />
                <div class="relative">
                    <input name="mq" value="{{ $memberSearch }}" placeholder="Tìm tên, SĐT hoặc mã hội viên" class="w-full h-9 px-3 pr-8 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    <button type="submit" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 cursor-pointer"><x-icon name="search" class="size-3.5" /></button>
                </div>

                <select name="tier" onchange="this.form.submit()" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                    <option value="ALL" {{ $tierFilter === 'ALL' ? 'selected' : '' }}>Hạng thẻ: Tất cả (U22 / Member / Gold Member / VIP)</option>
                    @foreach (['U22', 'Member', 'Gold Member', 'VIP'] as $tr)
                        <option value="{{ $tr }}" {{ $tierFilter === $tr ? 'selected' : '' }}>{{ $tr }}</option>
                    @endforeach
                </select>
            </form>

            <div class="divide-y divide-black/[0.04]">
                @forelse ($members as $m)
                    @php
                        $c = $m->theHoiVien;
                        $sel = $activeMember && $m->ma_kh === $activeMember->ma_kh;
                    @endphp
                    <a href="{{ route('admin.people', ['member' => $m->ma_kh, 'staff' => $activeStaff?->ma_nv, 'mq' => $memberSearch, 'tier' => $tierFilter, 'sq' => $staffSearch, 'role' => $roleFilter]) }}" class="w-full text-left rounded-lg px-2.5 py-2.5 flex items-center justify-between transition-colors {{ $sel ? 'bg-[#FFF1F3]' : 'hover:bg-[#F7F8FC]' }}">
                        <div>
                            <p class="text-xs font-bold text-[#141620]">{{ $m->ho_ten }}</p>
                            <p class="text-[11px] text-slate-400 mt-0.5">{{ str_replace('CGV-HV-', '', $c?->ma_the ?? '') }} · {{ $m->so_dien_thoai }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-xs font-bold text-[#141620] tabular-nums">{{ number_format((int) ($c?->diem_tich_luy ?? 0), 0, ',', '.') }} điểm</p>
                            <p class="text-[10px] font-bold text-amber-600">{{ $c?->hang_the ?? 'Member' }}</p>
                        </div>
                    </a>
                @empty
                    <p class="py-5 text-center text-xs text-slate-400">Không tìm thấy hội viên phù hợp.</p>
                @endforelse
            </div>

            @if ($activeMember)
            @php
                $mc = $activeMember->theHoiVien;
                $spend = (int) ($mc?->tong_chi_tieu_nam ?? 0);
                $memberTierNow = $mc?->hang_the ?? 'Member';
                $thresh = $memberTierNow === 'Member' ? 4000000 : max(1, (int) ($mc?->nguong_vip ?? 10000000));
                $nextTierName = $memberTierNow === 'Member' ? 'Gold' : 'VIP';
                $pct = min(100, (int) round(($spend / $thresh) * 100));
                $isLocked = $mc?->trang_thai === 'Đã khóa';
            @endphp
            <form method="POST" action="{{ route('admin.people.post') }}" class="pt-2 space-y-3">
                @csrf
                <input type="hidden" name="ma_kh" value="{{ $activeMember->ma_kh }}" />
                <h3 class="text-sm font-bold text-[#141620]">Hồ sơ hội viên đang chọn</h3>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Họ tên</label>
                        <input name="ho_ten" value="{{ $activeMember->ho_ten }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Số điện thoại</label>
                        <input name="so_dien_thoai" value="{{ $activeMember->so_dien_thoai }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Email</label>
                        <input name="email" value="{{ $activeMember->email }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Ngày sinh</label>
                        <input name="ngay_sinh" value="{{ $activeMember->ngay_sinh->format('d/m/Y') }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label for="member-tier-select" class="text-[11px] text-slate-500 block">Hạng thẻ</label>
                        <select id="member-tier-select" name="hang_the" class="w-full h-9 px-2.5 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                            @foreach (['U22', 'Member', 'Gold Member', 'VIP'] as $tr)
                                <option value="{{ $tr }}" {{ ($mc?->hang_the ?? '') === $tr ? 'selected' : '' }}>{{ $tr }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label for="member-points-input" class="text-[11px] text-slate-500 block">Điểm tích lũy</label>
                        <input id="member-points-input" name="diem_tich_luy" data-gold-points="{{ $goldPointMin ?? 400 }}" data-vip-points="{{ $vipPointMin ?? 1000 }}" value="{{ (int) ($mc?->diem_tich_luy ?? 0) }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none tabular-nums" />
                    </div>
                </div>
                <p id="member-point-tier-hint" class="text-[10px] text-slate-400">
                    Xét theo điểm (không cần điều kiện chi tiêu): Member (&lt; {{ number_format($goldPointMin ?? 400, 0, ',', '.') }}) · Gold Member (≥ {{ number_format($goldPointMin ?? 400, 0, ',', '.') }}) · VIP (≥ {{ number_format($vipPointMin ?? 1000, 0, ',', '.') }} điểm).
                </p>

                <div class="flex items-end justify-between pt-1">
                    <div>
                        <p class="text-[10px] text-slate-400">Chi tiêu năm 2026</p>
                        <p class="text-xs font-bold text-[#9C6514] mt-0.5">{{ \App\Support\CgvFormat::vnd($spend) }} / Đạt {{ $pct }}% ngưỡng {{ $nextTierName }}</p>
                    </div>
                    <button type="submit" name="action" value="toggle_lock_member" class="text-xs font-semibold text-[#D92D43] hover:underline cursor-pointer">
                        {{ $isLocked ? 'Mở khóa thẻ' : 'Khóa thẻ' }}
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                    <button type="submit" name="action" value="save_member" class="h-10 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">Lưu hồ sơ</button>
                    <button type="submit" name="action" value="recalculate_tier" class="h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">Xét hạng thẻ</button>
                </div>
            </form>
            @endif
        </div>

        {{-- Right: Staff & RBAC --}}
        <div class="rounded-2xl bg-white p-5 space-y-4 shadow-[0_1px_3px_rgba(16,17,23,0.035)]">
            <h2 class="text-base font-bold text-[#141620]">Nhân sự &amp; phân quyền</h2>

            <form method="GET" action="{{ route('admin.people') }}" class="space-y-2.5">
                <input type="hidden" name="mq" value="{{ $memberSearch }}" />
                <input type="hidden" name="tier" value="{{ $tierFilter }}" />
                <div class="relative">
                    <input name="sq" value="{{ $staffSearch }}" placeholder="Tìm mã NV, họ tên hoặc email..." class="w-full h-9 px-3 pr-8 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    <button type="submit" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 cursor-pointer"><x-icon name="search" class="size-3.5" /></button>
                </div>

                <select name="role" onchange="this.form.submit()" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                    <option value="ALL" {{ $roleFilter === 'ALL' ? 'selected' : '' }}>Chức vụ: Tất cả bộ phận</option>
                    <option value="bán vé" {{ $roleFilter === 'bán vé' ? 'selected' : '' }}>Nhân viên bán vé</option>
                    <option value="soát vé" {{ $roleFilter === 'soát vé' ? 'selected' : '' }}>Nhân viên soát vé</option>
                    <option value="Kế toán" {{ $roleFilter === 'Kế toán' ? 'selected' : '' }}>Kế toán rạp</option>
                    <option value="Quản lý" {{ $roleFilter === 'Quản lý' ? 'selected' : '' }}>Quản lý rạp</option>
                </select>
            </form>

            <div class="divide-y divide-black/[0.04]">
                @forelse ($staff as $s)
                    @php $sel = $activeStaff && $s->ma_nv === $activeStaff->ma_nv; @endphp
                    <a href="{{ route('admin.people', ['member' => $activeMember?->ma_kh, 'staff' => $s->ma_nv, 'mq' => $memberSearch, 'tier' => $tierFilter, 'sq' => $staffSearch, 'role' => $roleFilter]) }}" class="w-full text-left rounded-lg px-2.5 py-2.5 flex items-center justify-between transition-colors {{ $sel ? 'bg-[#FFF1F3]' : 'hover:bg-[#F7F8FC]' }}">
                        <div>
                            <p class="text-xs font-bold text-[#141620]">{{ $s->ma_nv }} · {{ $s->ho_ten }}</p>
                            <p class="text-[11px] text-slate-400 mt-0.5">{{ $s->chuc_vu }} · {{ $s->ca_lam_viec }}{{ $s->email ? ' · '.$s->email : '' }}</p>
                        </div>
                        <span class="rounded-full bg-[#EAF5EE] px-2.5 py-0.5 text-[10px] font-bold text-[#1F7A47]">{{ $s->trang_thai }}</span>
                    </a>
                @empty
                    <p class="py-5 text-center text-xs text-slate-400">Không tìm thấy nhân sự phù hợp.</p>
                @endforelse
            </div>

            @if ($activeStaff)
            <form method="POST" action="{{ route('admin.people.post') }}" class="pt-2 space-y-3">
                @csrf
                <input type="hidden" name="ma_nv" value="{{ $activeStaff->ma_nv }}" />
                <h3 class="text-sm font-bold text-[#141620]">Phân quyền cho {{ $activeStaff->ho_ten }}</h3>

                <div class="grid grid-cols-1 sm:grid-cols-[0.45fr_1fr] gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Mã NV</label>
                        <input value="{{ $activeStaff->ma_nv }}" readonly class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs font-semibold text-slate-500 outline-none" />
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Họ tên nhân viên</label>
                        <input name="ho_ten" value="{{ old('action') === 'save_staff' && old('ma_nv') === $activeStaff->ma_nv ? old('ho_ten', $activeStaff->ho_ten) : $activeStaff->ho_ten }}" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Nhóm chức vụ</label>
                        <select name="chuc_vu" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                            @foreach (['Nhân viên bán vé', 'Nhân viên soát vé', 'Kế toán rạp', 'Quản lý rạp'] as $g)
                                <option value="{{ $g }}" {{ $activeStaff->chuc_vu === $g ? 'selected' : '' }}>{{ $g }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Cụm rạp làm việc</label>
                        <select name="ma_rap" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                            @foreach (($cinemas ?? $cinemasList) as $cn)
                                <option value="{{ $cn->ma_rap }}" {{ $activeStaff->ma_rap === $cn->ma_rap ? 'selected' : '' }}>{{ str_replace('CGV ', '', $cn->ten_rap) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Ca làm việc</label>
                        <select name="ca_lam_viec" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                            <option value="Ca tối · 14:00 – 22:00" {{ str_contains($activeStaff->ca_lam_viec, 'tối') ? 'selected' : '' }}>Ca tối · 14:00 – 22:00</option>
                            <option value="Ca sáng · 08:00 – 14:00" {{ str_contains($activeStaff->ca_lam_viec, 'sáng') ? 'selected' : '' }}>Ca sáng · 08:00 – 14:00</option>
                            <option value="Hành chính" {{ str_contains($activeStaff->ca_lam_viec, 'Hành') ? 'selected' : '' }}>Hành chính</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="text-[11px] text-slate-500 block">Trạng thái</label>
                        <select name="trang_thai" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none cursor-pointer">
                            @foreach (['Hoạt động', 'Tạm nghỉ'] as $stOpt)
                                <option value="{{ $stOpt }}" {{ $activeStaff->trang_thai === $stOpt ? 'selected' : '' }}>{{ $stOpt }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="space-y-1">
                    <label for="staff-email" class="text-[11px] text-slate-500 block">Email đăng nhập nhân sự</label>
                    <input id="staff-email" type="text" inputmode="email" name="email" value="{{ old('action') === 'save_staff' && old('ma_nv') === $activeStaff->ma_nv ? old('email', $activeStaff->email ?? '') : ($activeStaff->email ?? '') }}" placeholder="vd: nv01@cgv.vn" class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                    <p class="text-[10px] text-slate-400">Nhân sự dùng Email này và mật khẩu bên dưới để đăng nhập.</p>
                </div>

                <div class="space-y-1">
                    <label class="text-[11px] text-slate-500 block">Đặt lại mật khẩu mới (để trống nếu giữ nguyên)</label>
                    <input type="password" name="new_password" placeholder="Nhập mật khẩu mới nếu cần cấp lại..." class="w-full h-9 px-3 bg-[#F3F5F9] rounded-lg text-xs outline-none" />
                </div>

                <div class="space-y-2 pt-1 text-xs text-slate-700">
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="perm_pos" value="1" {{ $activeStaff->hasPermission('BAN_VE_HOAN_VE') ? 'checked' : '' }} class="size-4 rounded accent-[#D92D43] cursor-pointer" />
                        Bán vé, chọn ghế, in vé &amp; hoàn vé
                    </label>
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="perm_member" value="1" {{ $activeStaff->hasPermission('TRA_CUU_HOI_VIEN') ? 'checked' : '' }} class="size-4 rounded accent-[#D92D43] cursor-pointer" />
                        Tra cứu &amp; quản lý hội viên tại quầy
                    </label>
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="perm_checkin" value="1" {{ $activeStaff->hasPermission('SOAT_VE') ? 'checked' : '' }} class="size-4 rounded accent-[#D92D43] cursor-pointer" />
                        Soát vé QR &amp; kiểm tra độ tuổi tại cổng
                    </label>
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="perm_reconcile" value="1" {{ $activeStaff->hasPermission('LICH_CHIEU_DOI_SOAT') ? 'checked' : '' }} class="size-4 rounded accent-[#D92D43] cursor-pointer" />
                        Lập lịch chiếu &amp; đối soát doanh thu
                    </label>
                    <label class="flex items-center gap-2.5 cursor-pointer">
                        <input type="checkbox" name="perm_admin" value="1" {{ $activeStaff->hasPermission('QUAN_LY_RAP') ? 'checked' : '' }} class="size-4 rounded accent-[#D92D43] cursor-pointer" />
                        Quản trị cấu hình hệ thống rạp
                    </label>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-[1.35fr_0.75fr_0.6fr] gap-2 pt-1">
                    <button type="submit" name="action" value="save_staff" class="h-10 rounded-xl bg-[#D92D43] hover:bg-[#be2438] text-white text-xs font-semibold cursor-pointer">
                        Lưu nhân viên
                    </button>
                    <button type="submit" name="action" value="add_staff" class="h-10 rounded-xl bg-[#F2F4F8] hover:bg-[#e5e8f0] text-[#141620] text-xs font-semibold cursor-pointer">
                        + Thêm
                    </button>
                    <button type="submit" name="action" value="delete_staff" class="h-10 rounded-xl bg-[#FFF1F3] hover:bg-[#ffe1e6] text-[#C6283B] text-xs font-semibold cursor-pointer">
                        Xóa
                    </button>
                </div>
            </form>
            @endif
        </div>
    </div>
</div>

<script>
    (function () {
        const pointsInput = document.getElementById('member-points-input');
        const tierSelect = document.getElementById('member-tier-select');
        const hint = document.getElementById('member-point-tier-hint');
        if (!pointsInput || !tierSelect) return;

        const goldMin = Number(pointsInput.dataset.goldPoints || 400);
        const vipMin = Number(pointsInput.dataset.vipPoints || 1000);

        function tierForPoints(pts) {
            if (pts >= vipMin) return 'VIP';
            if (pts >= goldMin) return 'Gold Member';
            return 'Member';
        }

        pointsInput.addEventListener('input', () => {
            const digits = (pointsInput.value || '').replace(/\D/g, '');
            if (digits === '') return;
            const pts = parseInt(digits, 10) || 0;
            const nextTier = tierForPoints(pts);
            tierSelect.value = nextTier;
            if (hint) {
                hint.innerHTML = 'Điểm <strong>' + pts.toLocaleString('vi-VN') + '</strong> tương ứng hạng <strong class="text-[#D92D43]">' + nextTier + '</strong> (bấm Lưu hồ sơ hoặc Xét hạng thẻ để cập nhật).';
            }
        });
    })();
</script>
@endsection
