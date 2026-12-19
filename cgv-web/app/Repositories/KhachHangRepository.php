<?php

namespace App\Repositories;

use App\Models\KhachHang;
use App\Models\LichSuDiem;
use App\Models\NhanVien;
use App\Models\PhanQuyen;
use App\Models\TheHoiVien;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tầng truy cập dữ liệu (DAL / DB): Khách hàng, Thẻ hội viên, Nhân viên & Phân quyền.
 */
class KhachHangRepository
{
    public function findDefaultCustomer(): KhachHang
    {
        return KhachHang::with(['theHoiVien.lichSuDiems'])->findOrFail('KH01');
    }

    public function findCustomerWithCard(?string $maKh): ?KhachHang
    {
        if (! $maKh) {
            return null;
        }

        return KhachHang::with(['theHoiVien.lichSuDiems'])->find($maKh);
    }

    public function findByNormalizedEmail(string $email): ?KhachHang
    {
        $normalized = mb_strtolower(trim($email));
        if ($normalized === '') {
            return null;
        }

        return KhachHang::with('theHoiVien')
            ->whereRaw('LOWER(email) = ?', [$normalized])
            ->first();
    }

    public function findByPhoneOrEmail(string $identifier): ?KhachHang
    {
        $clean = trim($identifier);
        if ($clean === '') {
            return null;
        }
        $lower = mb_strtolower($clean);

        return KhachHang::with('theHoiVien')
            ->where('so_dien_thoai', $clean)
            ->orWhereRaw('LOWER(email) = ?', [$lower])
            ->first();
    }

    public function findConflictForMember(?string $phone, ?string $email, string $excludeMaKh): ?KhachHang
    {
        $phoneClean = trim((string) $phone);
        $emailClean = mb_strtolower(trim((string) $email));
        if ($phoneClean === '' && $emailClean === '') {
            return null;
        }

        return KhachHang::where('ma_kh', '!=', $excludeMaKh)
            ->where(function ($q) use ($phoneClean, $emailClean) {
                if ($phoneClean !== '') {
                    $q->where('so_dien_thoai', $phoneClean);
                }
                if ($emailClean !== '') {
                    $method = $phoneClean !== '' ? 'orWhereRaw' : 'whereRaw';
                    $q->{$method}('LOWER(email) = ?', [$emailClean]);
                }
            })
            ->first();
    }

    public function filterMembers(?string $search, ?string $tier): Collection
    {
        return KhachHang::with('theHoiVien')
            ->orderBy('ma_kh')
            ->get()
            ->filter(function (KhachHang $kh) use ($search, $tier) {
                $card = $kh->theHoiVien;
                $okQ = true;
                if ($search) {
                    $needle = mb_strtolower(trim($search));
                    $hay = mb_strtolower($kh->ho_ten.' '.$kh->so_dien_thoai.' '.($card?->ma_the ?? ''));
                    $okQ = str_contains($hay, $needle);
                }
                $okTier = true;
                if ($tier && $tier !== 'ALL') {
                    $okTier = ($card?->hang_the ?? '') === $tier;
                }

                return $okQ && $okTier;
            })
            ->values();
    }

    public function updateCustomerAndCard(string $maKh, array $khData, array $cardData = []): KhachHang
    {
        $kh = KhachHang::with('theHoiVien')->findOrFail($maKh);
        $kh->update($khData);
        if ($cardData && $kh->theHoiVien) {
            $kh->theHoiVien->update($cardData);
        }

        return $kh->fresh('theHoiVien.lichSuDiems');
    }

    public function addPointActivity(string $maThe, string $title, int $delta, ?string $hetHan = null): void
    {
        $nowVn = now('Asia/Ho_Chi_Minh');

        LichSuDiem::create([
            'ma_the' => $maThe,
            'ngay_giao_dich' => $nowVn->format('d/m'),
            'tieu_de' => $title,
            'diem_thay_doi' => $delta,
            'het_han' => $hetHan ?? $nowVn->copy()->endOfYear()->addYear()->format('d/m/Y'),
        ]);
    }

    public function filterStaff(?string $search, ?string $roleFilter): Collection
    {
        return NhanVien::with('quyens')
            ->orderBy('ma_nv')
            ->get()
            ->filter(function (NhanVien $nv) use ($search, $roleFilter) {
                $okQ = true;
                if ($search) {
                    $needle = mb_strtolower(trim($search));
                    $okQ = str_contains(
                        mb_strtolower($nv->ho_ten.' '.$nv->ma_nv.' '.($nv->ten_dang_nhap ?? '').' '.($nv->email ?? '')),
                        $needle
                    );
                }
                $okRole = true;
                if ($roleFilter && $roleFilter !== 'ALL') {
                    $okRole = str_contains(mb_strtolower($nv->chuc_vu), mb_strtolower($roleFilter));
                }

                return $okQ && $okRole;
            })
            ->values();
    }

    public function findStaffByUsername(string $username): ?NhanVien
    {
        $clean = trim($username);
        if ($clean === '') {
            return null;
        }
        $upper = strtoupper($clean);
        $lower = mb_strtolower($clean);

        return NhanVien::with('quyens')
            ->where(function ($q) use ($upper, $lower) {
                $q->whereRaw('UPPER(ten_dang_nhap) = ?', [$upper])
                    ->orWhereRaw('UPPER(ma_nv) = ?', [$upper])
                    ->orWhere(function ($q2) use ($lower) {
                        $q2->whereNotNull('email')
                            ->where('email', '!=', '')
                            ->whereRaw('LOWER(email) = ?', [$lower]);
                    });
            })
            ->first();
    }

    public function findConflictForStaffEmail(string $email, ?string $excludeMaNv = null): ?NhanVien
    {
        $normalized = mb_strtolower(trim($email));
        if ($normalized === '') {
            return null;
        }

        return NhanVien::query()
            ->when($excludeMaNv !== null && $excludeMaNv !== '', fn ($q) => $q->where('ma_nv', '!=', $excludeMaNv))
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->whereRaw('LOWER(email) = ?', [$normalized])
            ->first();
    }

    public function upsertStaffWithPermissions(array $staffData, array $permissions): NhanVien
    {
        $nv = NhanVien::updateOrCreate(['ma_nv' => $staffData['ma_nv']], $staffData);
        PhanQuyen::where('ma_nv', $nv->ma_nv)->delete();
        foreach ($permissions as $perm) {
            PhanQuyen::create(['ma_nv' => $nv->ma_nv, 'ma_quyen' => $perm]);
        }

        return $nv->fresh('quyens');
    }

    public function createMemberWithCard(array $khData, array $cardData): KhachHang
    {
        $kh = KhachHang::create($khData);
        TheHoiVien::create(array_merge($cardData, ['ma_kh' => $kh->ma_kh]));

        return $kh->fresh('theHoiVien.lichSuDiems');
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteStaff(string $maNv): array
    {
        if (NhanVien::count() <= 1) {
            return ['ok' => false, 'message' => 'Cần giữ lại ít nhất 1 nhân sự trong hệ thống.'];
        }
        $nv = NhanVien::find($maNv);
        if (! $nv) {
            return ['ok' => false, 'message' => 'Không tìm thấy nhân viên cần xóa.'];
        }
        if ($nv->chuc_vu === 'Quản lý rạp' && NhanVien::where('chuc_vu', 'Quản lý rạp')->count() <= 1) {
            return ['ok' => false, 'message' => 'Cần giữ lại ít nhất 1 tài khoản Quản lý rạp.'];
        }
        PhanQuyen::where('ma_nv', $maNv)->delete();
        $nv->delete();

        return ['ok' => true, 'message' => "Đã xóa nhân viên {$nv->ho_ten} ({$maNv})."];
    }
}
