<?php

namespace App\Http\Controllers;

use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Tầng giao tiếp / điều phối (PL / Controller): Xác thực đăng nhập, đăng ký email + OTP, quên mật khẩu và ngữ cảnh rạp.
 */
class AuthController extends Controller
{
    public function __construct(private AuthService $authService) {}

    private function withNoStoreHeaders(RedirectResponse|HttpResponse $response): RedirectResponse|HttpResponse
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', 'Sat, 01 Jan 1990 00:00:00 GMT');

        return $response;
    }

    public function showLogin(): HttpResponse|RedirectResponse
    {
        if (session('auth_type') === 'customer' && session('auth_customer_id')) {
            return redirect()->route('home');
        }
        if (session('auth_type') === 'staff' && session('auth_staff_id')) {
            $perms = session('auth_permissions', []);

            return redirect()->route(in_array('QUAN_LY_RAP', $perms, true) ? 'admin.movies' : 'ops.overview');
        }

        return $this->withNoStoreHeaders(response()->view('auth.login'));
    }

    public function login(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'identifier' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string'],
        ], [
            'identifier.required' => 'Vui lòng nhập email.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->only('identifier', 'remember'));
        }

        $res = $this->authService->login(
            (string) $request->input('identifier'),
            (string) $request->input('password')
        );

        if (! ($res['ok'] ?? false)) {
            $resp = back()
                ->withErrors(['identifier' => $res['message']])
                ->withInput($request->only('identifier', 'remember'));

            if (! empty($res['unverified']) && ! empty($res['email'])) {
                $resp->with('unverified_email', $res['email'])
                    ->with('toast_warning', $res['message']);
            } else {
                $resp->with('toast_error', $res['message']);
            }

            return $resp;
        }

        $fallbackRedirect = (string) $res['redirect'];
        $intended = (string) session()->pull('url.intended', '');
        if ($intended !== '' && $this->isIntendedUrlAllowedForRole($intended, (string) $res['role'], session('auth_permissions', []))) {
            return redirect($intended)->with('toast_success', $res['message']);
        }

        return redirect($fallbackRedirect)->with('toast_success', $res['message']);
    }

    public function logout(): RedirectResponse
    {
        $this->authService->logout();

        return $this->withNoStoreHeaders(
            redirect()->route('auth.login')->with('toast_success', 'Bạn đã đăng xuất an toàn.')
        );
    }

    public function showRegister(): HttpResponse
    {
        return $this->withNoStoreHeaders(response()->view('auth.register'));
    }

    public function register(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'ho_ten' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:100'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'so_dien_thoai' => ['nullable', 'string', 'max:15'],
            'ngay_sinh' => ['nullable', 'string', 'max:20'],
            'agreed' => ['accepted'],
        ], [
            'ho_ten.required' => 'Vui lòng nhập họ và tên.',
            'ho_ten.min' => 'Họ và tên cần ít nhất 2 ký tự.',
            'email.required' => 'Vui lòng nhập địa chỉ email.',
            'email.email' => 'Email không đúng định dạng (VD: ten@domain.com).',
            'password.required' => 'Vui lòng nhập mật khẩu.',
            'password.min' => 'Mật khẩu cần ít nhất 8 ký tự.',
            'password.confirmed' => 'Mật khẩu xác nhận chưa khớp.',
            'agreed.accepted' => 'Bạn cần đồng ý Điều khoản & Chính sách Hội viên CGV.',
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput($request->except('password', 'password_confirmation'));
        }

        $res = $this->authService->registerWithEmail($request->only([
            'ho_ten',
            'email',
            'password',
            'so_dien_thoai',
            'ngay_sinh',
        ]));

        if (! ($res['ok'] ?? false)) {
            $status = $res['status'] ?? '';
            $back = back()->withInput($request->except('password', 'password_confirmation'));

            if ($status === 'duplicate_active') {
                return $back->withErrors(['email' => $res['message']])
                    ->with('duplicate_active_email', $res['email'])
                    ->with('toast_warning', $res['message']);
            }
            if ($status === 'duplicate_pending') {
                session(['register_pending_email' => $res['email']]);

                return $back->withErrors(['email' => $res['message']])
                    ->with('duplicate_pending_email', $res['email'])
                    ->with('toast_warning', $res['message']);
            }
            if ($status === 'phone_taken') {
                return $back->withErrors(['so_dien_thoai' => $res['message']])
                    ->with('toast_error', $res['message']);
            }

            return $back->with('toast_error', $res['message']);
        }

        return redirect()->route('auth.verify')->with('toast_success', $res['message']);
    }

    public function showVerifyOtp(Request $request): View|RedirectResponse
    {
        $email = (string) ($request->query('email') ?: session('register_pending_email', ''));
        $email = $this->authService->normalizeEmail($email);

        if ($email === '') {
            return redirect()->route('auth.register')->with('toast_info', 'Vui lòng nhập thông tin đăng ký để nhận mã OTP.');
        }

        session(['register_pending_email' => $email]);
        $status = $this->authService->otpStatusForEmail($email);

        return view('auth.verify-otp', [
            'status' => $status,
            'editEmailMode' => $request->boolean('edit_email'),
        ]);
    }

    public function verifyOtp(Request $request): RedirectResponse
    {
        $email = (string) session('register_pending_email', '');
        if ($email === '') {
            return redirect()->route('auth.register')->with('toast_error', 'Phiên xác thực đã hết. Vui lòng đăng ký lại.');
        }

        $otp = preg_replace('/\D/', '', (string) $request->input('otp', ''));
        $res = $this->authService->verifyOtp($email, $otp);

        if (! ($res['ok'] ?? false)) {
            return back()
                ->withErrors(['otp' => $res['message']])
                ->with('otp_error_code', $res['code'] ?? '')
                ->with('toast_error', $res['message']);
        }

        return redirect()->route('auth.login')->with('toast_success', $res['message']);
    }

    public function resendOtp(Request $request): RedirectResponse
    {
        $email = $request->filled('email')
            ? (string) $request->input('email')
            : (string) session('register_pending_email', '');

        if (trim($email) === '') {
            return redirect()->route('auth.register')->with('toast_error', 'Vui lòng nhập email đăng ký trước.');
        }

        $res = $this->authService->issueAndSendOtp($email, null, true);

        return redirect()->route('auth.verify')
            ->with(($res['ok'] ?? false) ? 'toast_success' : 'toast_warning', $res['message']);
    }

    public function changePendingEmail(Request $request): RedirectResponse
    {
        $currentEmail = (string) session('register_pending_email', '');
        if ($currentEmail === '') {
            return redirect()->route('auth.register')->with('toast_error', 'Phiên xác thực không tồn tại.');
        }

        $validator = Validator::make($request->all(), [
            'new_email' => ['required', 'string', 'email:rfc', 'max:100'],
        ], [
            'new_email.required' => 'Vui lòng nhập địa chỉ email mới.',
            'new_email.email' => 'Email mới chưa đúng định dạng.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $res = $this->authService->changePendingEmail($currentEmail, (string) $request->input('new_email'));
        if (! ($res['ok'] ?? false)) {
            return back()
                ->withErrors(['new_email' => $res['message']])
                ->with('duplicate_active_email', ! empty($res['duplicate_active']) ? $request->input('new_email') : null)
                ->withInput()
                ->with('toast_error', $res['message']);
        }

        return redirect()->route('auth.verify')->with('toast_success', $res['message']);
    }

    public function showForgotPassword(): View
    {
        $sentEmail = (string) session('reset_sent_email', '');

        return view('auth.forgot-password', [
            'sentEmail' => $sentEmail,
            'maskedSentEmail' => $sentEmail !== '' ? $this->authService->maskEmail($sentEmail) : null,
        ]);
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $isResend = $request->boolean('resend');
        $email = $isResend && session('reset_sent_email')
            ? (string) session('reset_sent_email')
            : (string) $request->input('email', '');

        $validator = Validator::make(['email' => $email], [
            'email' => ['required', 'string', 'email:rfc', 'max:100'],
        ], [
            'email.required' => 'Vui lòng nhập email đã đăng ký.',
            'email.email' => 'Email chưa đúng định dạng.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $res = $this->authService->sendPasswordResetLink($email, $isResend);
        if (! ($res['ok'] ?? false)) {
            $resp = back()->withErrors(['email' => $res['message']])->withInput();
            if (($res['code'] ?? '') === 'unverified' && ! empty($res['email'])) {
                session(['register_pending_email' => $res['email']]);
                $resp->with('unverified_email', $res['email']);
            }

            return $resp->with('toast_warning', $res['message']);
        }

        return redirect()->route('auth.forgot')->with('toast_success', $res['message']);
    }

    public function showResetPasswordForm(Request $request, string $token): View
    {
        $email = (string) $request->query('email', '');
        $check = $this->authService->validateResetToken($email, $token);

        return view('auth.reset-password', [
            'token' => $token,
            'email' => $this->authService->normalizeEmail($email),
            'tokenValid' => $check['valid'],
            'tokenError' => $check['message'],
        ]);
    }

    public function submitResetPassword(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email:rfc'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.required' => 'Vui lòng nhập mật khẩu mới.',
            'password.min' => 'Mật khẩu mới cần ít nhất 8 ký tự.',
            'password.confirmed' => 'Mật khẩu nhập lại chưa khớp.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->only('email', 'token'));
        }

        $res = $this->authService->completePasswordReset(
            (string) $request->input('email'),
            (string) $request->input('token'),
            (string) $request->input('password')
        );

        if (! ($res['ok'] ?? false)) {
            return back()->with('toast_error', $res['message']);
        }

        return redirect()->route('auth.login')->with('toast_success', $res['message']);
    }

    public function switchContext(Request $request): RedirectResponse
    {
        if ($request->filled('cinema')) {
            session(['selected_cinema' => $request->input('cinema')]);
        }
        if ($request->filled('city')) {
            session(['selected_city' => $request->input('city')]);
        }
        if ($request->filled('redirect')) {
            $target = (string) $request->input('redirect');
            if (str_starts_with($target, '/')) {
                return redirect($target);
            }
        }

        return back();
    }

    /**
     * @param  string[]  $perms
     */
    private function isIntendedUrlAllowedForRole(string $url, string $role, array $perms): bool
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '/';

        if ($role === 'customer') {
            return ! str_starts_with($path, '/ops') && ! str_starts_with($path, '/admin');
        }
        if (str_starts_with($path, '/admin')) {
            if (in_array('QUAN_LY_RAP', $perms, true)) {
                return true;
            }

            return str_starts_with($path, '/admin/reports') && in_array('LICH_CHIEU_DOI_SOAT', $perms, true);
        }

        return str_starts_with($path, '/ops');
    }
}
