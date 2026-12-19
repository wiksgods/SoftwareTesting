<?php

namespace App\Services;

use App\Models\Combo;
use App\Models\DinhLuongCombo;
use App\Models\DonHang;
use App\Models\KiemKeKhoCa;
use App\Models\NguyenLieu;
use App\Models\PhieuKho;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Nghiệp vụ Kho & Kiểm kê Combo F&B cuối ca (VH05 · Lab CNPM).
 * Quy tắc: Tồn sổ cuối ca = Tồn đầu + Nhập - Xuất; chênh lệch = Tồn thực tế - Tồn sổ cuối ca.
 */
class InventoryService
{
    /**
     * Tổng hợp nguyên liệu, định lượng theo combo, nhật ký nhập/xuất và biên bản kiểm kê.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $materials = NguyenLieu::orderBy('ma_nl')->get()->each(function (NguyenLieu $nl): void {
            $nl->setAttribute('ton_so_cuoi_ca', $nl->tonSoCuoiCa());
        });
        $combos = Combo::orderBy('ma_combo')->get();
        $recipes = DinhLuongCombo::with(['combo', 'nguyenLieu'])
            ->orderBy('ma_combo')
            ->orderBy('ma_nl')
            ->get();
        $movements = PhieuKho::with('nguyenLieu')
            ->orderByDesc('thoi_gian')
            ->orderByDesc('id')
            ->limit(15)
            ->get();
        $audits = KiemKeKhoCa::with('nguyenLieu')
            ->orderByDesc('created_at')
            ->limit(15)
            ->get();

        return [
            'materials' => $materials,
            'combos' => $combos,
            'recipes' => $recipes,
            'movements' => $movements,
            'audits' => $audits,
        ];
    }

    public function saveRecipe(string $maCombo, string $maNl, int $quantity): DinhLuongCombo
    {
        Combo::findOrFail($maCombo);
        NguyenLieu::findOrFail($maNl);

        if ($quantity <= 0) {
            throw new RuntimeException('Định lượng nguyên liệu cho mỗi combo phải lớn hơn 0.');
        }

        $query = DinhLuongCombo::where('ma_combo', $maCombo)->where('ma_nl', $maNl);
        if ($query->exists()) {
            $query->update([
                'so_luong_can' => $quantity,
                'updated_at' => now(),
            ]);
        } else {
            DinhLuongCombo::insert([
                'ma_combo' => $maCombo,
                'ma_nl' => $maNl,
                'so_luong_can' => $quantity,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return DinhLuongCombo::where('ma_combo', $maCombo)
            ->where('ma_nl', $maNl)
            ->firstOrFail();
    }

    public function recordStockIn(string $maNl, int $quantity, string $maNv = 'NV01', ?string $note = null): PhieuKho
    {
        if ($quantity <= 0) {
            throw new RuntimeException('Số lượng nhập kho phải lớn hơn 0.');
        }

        return DB::transaction(function () use ($maNl, $quantity, $maNv, $note) {
            $nl = NguyenLieu::lockForUpdate()->findOrFail($maNl);
            $nl->increment('nhap_trong_ca', $quantity);

            return PhieuKho::create([
                'ma_nl' => $nl->ma_nl,
                'ma_nv' => $maNv,
                'loai_phieu' => 'NHAP',
                'so_luong' => $quantity,
                'ghi_chu' => trim((string) $note) ?: 'Nhập bổ sung kho F&B trong ca',
                'thoi_gian' => Carbon::now('Asia/Ho_Chi_Minh'),
            ]);
        });
    }

    /**
     * Xuất kho nguyên liệu theo số lượng combo đã bán của đơn hàng (idempotent theo mã đơn).
     *
     * @param  array<int, array<string, mixed>>  $comboLines
     */
    public function deductForOrder(DonHang $don, array $comboLines, ?string $maNv = null): void
    {
        if (count($comboLines) === 0 || $don->trang_thai !== 'Đã thanh toán') {
            return;
        }

        $alreadyDeducted = PhieuKho::where('ma_don', $don->ma_don)
            ->where('loai_phieu', 'XUAT_BAN')
            ->exists();
        if ($alreadyDeducted) {
            return;
        }

        $comboIds = array_values(array_unique(array_column($comboLines, 'ma_combo')));
        $recipesByCombo = DinhLuongCombo::whereIn('ma_combo', $comboIds)
            ->get()
            ->groupBy('ma_combo');

        $requiredByMaterial = [];
        foreach ($comboLines as $line) {
            $comboId = (string) ($line['ma_combo'] ?? '');
            $qty = max(0, (int) ($line['so_luong'] ?? 0));
            if ($qty === 0) {
                continue;
            }
            foreach ($recipesByCombo->get($comboId, collect()) as $recipe) {
                $requiredByMaterial[$recipe->ma_nl] = ($requiredByMaterial[$recipe->ma_nl] ?? 0) + ($qty * (int) $recipe->so_luong_can);
            }
        }

        if (count($requiredByMaterial) === 0) {
            return;
        }

        $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
        foreach ($requiredByMaterial as $maNl => $deductQty) {
            $nl = NguyenLieu::lockForUpdate()->find($maNl);
            if (! $nl || $deductQty <= 0) {
                continue;
            }
            $nl->increment('xuat_trong_ca', $deductQty);

            PhieuKho::create([
                'ma_nl' => $maNl,
                'ma_don' => $don->ma_don,
                'ma_nv' => $maNv ?? $don->ma_nv,
                'loai_phieu' => 'XUAT_BAN',
                'so_luong' => $deductQty,
                'ghi_chu' => "Xuất theo đơn {$don->ma_don} ({$don->combo_tom_tat})",
                'thoi_gian' => $nowVn,
            ]);
        }
    }

    public function submitShiftAudit(
        string $maNl,
        int $tonThucTe,
        string $maNv = 'NV01',
        string $caLamViec = 'Ca tối',
        ?string $note = null
    ): KiemKeKhoCa {
        if ($tonThucTe < 0) {
            throw new RuntimeException('Tồn thực tế không được âm.');
        }

        return DB::transaction(function () use ($maNl, $tonThucTe, $maNv, $caLamViec, $note) {
            $nl = NguyenLieu::lockForUpdate()->findOrFail($maNl);
            $tonDau = (int) $nl->ton_dau_ca;
            $nhap = (int) $nl->nhap_trong_ca;
            $xuat = (int) $nl->xuat_trong_ca;
            $tonSoCuoiCa = $tonDau + $nhap - $xuat;
            $chenhLech = $tonThucTe - $tonSoCuoiCa;

            $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
            $code = 'KK-'.$nl->ma_nl.'-'.strtoupper(Str::random(5));

            return KiemKeKhoCa::create([
                'ma_kiem_ke' => $code,
                'ma_nl' => $nl->ma_nl,
                'ma_nv' => $maNv,
                'ca_lam_viec' => $caLamViec,
                'ngay_kiem_ke' => $nowVn->format('Y-m-d'),
                'ton_dau' => $tonDau,
                'tong_nhap' => $nhap,
                'tong_xuat' => $xuat,
                'ton_so_cuoi_ca' => $tonSoCuoiCa,
                'ton_thuc_te' => $tonThucTe,
                'chenh_lech' => $chenhLech,
                'ghi_chu' => trim((string) $note) ?: ($chenhLech === 0 ? 'Khớp sổ cuối ca' : 'Chênh lệch '.($chenhLech > 0 ? '+'.$chenhLech : $chenhLech).' '.$nl->don_vi),
                'trang_thai' => $chenhLech === 0 ? 'Khớp sổ' : 'Lệch kho',
            ]);
        });
    }
}
