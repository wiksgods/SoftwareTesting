<?php

namespace App\Http\Middleware;

use App\Models\KhachHang;
use App\Models\NhanVien;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware bắt buộc đăng nhập hợp lệ và chặn cache trình duyệt sau đăng xuất (TK01, TK06, TK08).
 */
class CgvAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        $authType = session('auth_type');
        $authenticated = false;

        if ($authType === 'customer' && session('auth_customer_id')) {
            $kh = KhachHang::find(session('auth_customer_id'));
            if ($kh && $kh->trang_thai === 'Đã kích hoạt') {
                $authenticated = true;
            }
        } elseif ($authType === 'staff' && session('auth_staff_id')) {
            $nv = NhanVien::with('quyens')->find(session('auth_staff_id'));
            if ($nv && $nv->trang_thai === 'Hoạt động') {
                $perms = $nv->quyens->pluck('ma_quyen')->values()->all();
                session([
                    'auth_role' => in_array('QUAN_LY_RAP', $perms, true) ? 'manager' : 'staff',
                    'auth_staff_name' => $nv->ho_ten,
                    'auth_staff_sub' => $nv->chuc_vu.' · '.$nv->ca_lam_viec,
                    'auth_permissions' => $perms,
                ]);
                $authenticated = true;
            }
        }

        if (! $authenticated) {
            if ($authType) {
                session()->flush();
                session()->invalidate();
                session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'], 401);
            }

            return redirect()->guest(route('auth.login'));
        }

        $response = $next($request);

        // Chống xem lại hồ sơ/vé của người trước qua nút Back trình duyệt (TK08)
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', 'Sat, 01 Jan 1990 00:00:00 GMT');

        return $response;
    }
}
