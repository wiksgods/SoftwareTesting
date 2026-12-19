<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware phân quyền theo vai trò & bảng phan_quyen từ máy chủ (TK09).
 */
class CgvRequireRole
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $authType = session('auth_type');
        $perms = session('auth_permissions', []);
        $perms = is_array($perms) ? $perms : [];

        $allowed = match ($scope) {
            'customer' => $authType === 'customer',
            'customer_public' => $authType === 'customer'
                || ($authType === 'staff' && in_array('QUAN_LY_RAP', $perms, true)),
            'ops' => $authType === 'staff',
            'pos' => $authType === 'staff' && (in_array('BAN_VE_HOAN_VE', $perms, true) || in_array('QUAN_LY_RAP', $perms, true)),
            'checkin' => $authType === 'staff' && (in_array('SOAT_VE', $perms, true) || in_array('BAN_VE_HOAN_VE', $perms, true) || in_array('QUAN_LY_RAP', $perms, true)),
            'reports' => $authType === 'staff' && (in_array('QUAN_LY_RAP', $perms, true) || in_array('LICH_CHIEU_DOI_SOAT', $perms, true)),
            'admin' => $authType === 'staff' && in_array('QUAN_LY_RAP', $perms, true),
            'payos' => $authType === 'customer' || ($authType === 'staff' && (in_array('BAN_VE_HOAN_VE', $perms, true) || in_array('QUAN_LY_RAP', $perms, true))),
            default => false,
        };

        if (! $allowed) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => 'Bạn không có quyền thực hiện thao tác này.'], 403);
            }

            return response()->view('errors.403', [], 403);
        }

        return $next($request);
    }
}
