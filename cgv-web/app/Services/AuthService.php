<?php

namespace App\Services;

use App\Mail\RegisterOtpMail;
use App\Mail\ResetPasswordMail;
use App\Models\EmailOtp;
use App\Models\KhachHang;
use App\Models\NhanVien;
use App\Models\ThamSo;
use App\Models\TheHoiVien;
use App\Repositories\KhachHangRepository;
use App\Support\CgvFormat;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tầng nghiệp vụ (BLL / BUS): Xác thực đăng nhập, đăng ký email + OTP, đặt lại mật khẩu và quản lý phiên.
 */
class AuthService
{
    public const OTP_EXPIRE_MINUTES = 10;

    public const OTP_RESEND_COOLDOWN_SECONDS = 60;

    public const OTP_MAX_RESENDS = 5;

    public const OTP_MAX_ATTEMPTS = 5;

    public const RESET_EXPIRE_MINUTES = 30;

    public const RESET_RESEND_COOLDOWN_SECONDS = 60;

    public function __construct(private KhachHangRepository $customerRepo) {}

    public function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function maskEmail(string $email): string
    {
        $normalized = $this->normalizeEmail($email);
        if (! str_contains($normalized, '@')) {
            return $normalized;
        }

        [$local, $domain] = explode('@', $normalized, 2);
        $len = mb_strlen($local);
        if ($len <= 2) {
            return mb_substr($local, 0, 1).'***@'.$domain;
        }

        return mb_substr($local, 0, 2).str_repeat('*', min(5, max(2, $len - 2))).'@'.$domain;
    }

    /**
     * Đăng nhập thống nhất theo Email / SĐT (Khách hàng) hoặc Mã đăng nhập / Email (Nhân viên, Quản lý).
     *
     * @return array<string, mixed>
     */
    public function login(string $identifier, string $password): array
    {
        $clean = trim($identifier);
        if ($clean === '' || $password === '') {
            return [
                'ok' => false,
                'message' => 'Vui lòng nhập đầy đủ email và mật khẩu.',
            ];
        }

        /** @var NhanVien|null $staff */
        $staff = $this->customerRepo->findStaffByUsername($clean);
        if ($staff && $staff->trang_thai === 'Hoạt động' && Hash::check($password, $staff->mat_khau_bam)) {
            $perms = $staff->quyens->pluck('ma_quyen')->values()->all();
            $isManager = in_array('QUAN_LY_RAP', $perms, true);
            $isAccountant = ! $isManager && in_array('LICH_CHIEU_DOI_SOAT', $perms, true);
            $role = $isManager ? 'manager' : 'staff';

            $this->resetSessionForAuthenticatedUser([
                'auth_type' => 'staff',
                'auth_role' => $role,
                'auth_staff_id' => $staff->ma_nv,
                'auth_staff_name' => $staff->ho_ten,
                'auth_staff_sub' => $staff->chuc_vu.' · '.$staff->ca_lam_viec,
                'auth_permissions' => $perms,
            ]);

            $redirect = $isManager
                ? route('admin.movies')
                : ($isAccountant ? route('admin.reports') : route('ops.overview'));

            return [
                'ok' => true,
                'role' => $role,
                'redirect' => $redirect,
                'message' => 'Đã đăng nhập Không gian '.($isManager ? 'quản trị' : 'vận hành')." — {$staff->ho_ten}",
            ];
        }

        /** @var KhachHang|null $kh */
        $kh = $this->customerRepo->findByPhoneOrEmail($clean);
        if ($kh && Hash::check($password, $kh->mat_khau_bam)) {
            if ($kh->trang_thai !== 'Đã kích hoạt') {
                return [
                    'ok' => false,
                    'unverified' => true,
                    'email' => $kh->email,
                    'message' => 'Tài khoản chưa được kích hoạt qua email. Vui lòng nhập mã OTP hoặc yêu cầu gửi lại email xác thực.',
                ];
            }
            $card = $kh->theHoiVien;
            $this->resetSessionForAuthenticatedUser([
                'auth_type' => 'customer',
                'auth_role' => 'customer',
                'auth_customer_id' => $kh->ma_kh,
            ]);

            return [
                'ok' => true,
                'role' => 'customer',
                'redirect' => route('home'),
                'message' => "Chào mừng {$kh->ho_ten} (".($card?->hang_the ?? 'Member').') quay trở lại!',
            ];
        }

        return [
            'ok' => false,
            'unverified' => false,
            'message' => 'Email hoặc mật khẩu chưa chính xác.',
        ];
    }

    public function logout(): void
    {
        if (session()->isStarted()) {
            session()->flush();
            session()->invalidate();
            session()->regenerateToken();
        }
    }

    /**
     * Gửi OTP xác thực địa chỉ email mới khi hội viên đổi email (HV01).
     *
     * @return array<string, mixed>
     */
    public function requestEmailChangeOtp(KhachHang $kh, string $rawNewEmail, bool $isResend = false): array
    {
        $newEmail = $this->normalizeEmail($rawNewEmail);
        if (! filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Email mới chưa đúng định dạng.'];
        }
        if ($newEmail === $this->normalizeEmail((string) $kh->email)) {
            return ['ok' => false, 'message' => 'Email mới trùng với email đang sử dụng.'];
        }

        $dup = $this->customerRepo->findByNormalizedEmail($newEmail);
        if ($dup && $dup->ma_kh !== $kh->ma_kh) {
            return ['ok' => false, 'message' => 'Email này đã được sử dụng cho tài khoản khác.'];
        }

        $latest = EmailOtp::where('email', $newEmail)
            ->where('purpose', 'change_email')
            ->latest('id')
            ->first();

        if ($isResend && $latest && $latest->last_sent_at) {
            $elapsed = $latest->last_sent_at->diffInSeconds(now());
            if ($elapsed < self::OTP_RESEND_COOLDOWN_SECONDS) {
                $wait = self::OTP_RESEND_COOLDOWN_SECONDS - $elapsed;

                return ['ok' => false, 'message' => "Vui lòng đợi {$wait} giây trước khi gửi lại mã OTP."];
            }
        }

        $plainOtp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        EmailOtp::where('email', $newEmail)
            ->where('purpose', 'change_email')
            ->whereNull('used_at')
            ->whereNull('invalidated_at')
            ->update(['invalidated_at' => now()]);

        $otpRecord = EmailOtp::create([
            'email' => $newEmail,
            'purpose' => 'change_email',
            'otp_hash' => Hash::make($plainOtp),
            'expires_at' => now()->addMinutes(self::OTP_EXPIRE_MINUTES),
            'attempts' => 0,
            'max_attempts' => self::OTP_MAX_ATTEMPTS,
            'resend_count' => ($isResend && $latest) ? ((int) $latest->resend_count + 1) : 1,
            'last_sent_at' => now(),
        ]);

        try {
            Mail::to($newEmail)->send(new RegisterOtpMail($kh->ho_ten, $plainOtp, self::OTP_EXPIRE_MINUTES));
        } catch (Throwable $e) {
            $otpRecord->delete();

            return ['ok' => false, 'message' => 'Không gửi được email xác thực địa chỉ mới: '.$e->getMessage()];
        }

        $kh->update([
            'pending_email' => $newEmail,
            'pending_email_requested_at' => now(),
        ]);

        return [
            'ok' => true,
            'pending_email' => $newEmail,
            'masked_email' => $this->maskEmail($newEmail),
            'message' => "Đã gửi mã OTP xác thực tới địa chỉ mới {$this->maskEmail($newEmail)}. Email cũ vẫn được giữ nguyên tới khi xác thực xong.",
        ];
    }

    /**
     * Xác thực OTP cho email mới của hội viên và cập nhật chính thức sau khi khớp (HV01).
     *
     * @return array<string, mixed>
     */
    public function verifyEmailChangeOtp(KhachHang $kh, string $rawOtp): array
    {
        $pendingEmail = $this->normalizeEmail((string) $kh->pending_email);
        if ($pendingEmail === '') {
            return ['ok' => false, 'message' => 'Không có yêu cầu đổi email nào đang chờ xác thực.'];
        }

        $otpInput = preg_replace('/\D/', '', $rawOtp);
        if (strlen($otpInput) !== 6) {
            return ['ok' => false, 'message' => 'Vui lòng nhập đủ 6 chữ số OTP gửi tới email mới.'];
        }

        $activeOtp = EmailOtp::where('email', $pendingEmail)
            ->where('purpose', 'change_email')
            ->whereNull('used_at')
            ->whereNull('invalidated_at')
            ->latest('id')
            ->first();

        if (! $activeOtp) {
            return ['ok' => false, 'message' => 'Mã OTP không còn hiệu lực. Vui lòng bấm Gửi lại mã.'];
        }
        if ($activeOtp->attempts >= $activeOtp->max_attempts) {
            return ['ok' => false, 'message' => 'Bạn đã nhập sai OTP quá '.$activeOtp->max_attempts.' lần. Vui lòng gửi lại mã mới.'];
        }
        if (now()->greaterThan($activeOtp->expires_at)) {
            return ['ok' => false, 'message' => 'Mã OTP đổi email đã hết hạn. Vui lòng bấm Gửi lại mã mới.'];
        }

        if (! Hash::check($otpInput, $activeOtp->otp_hash)) {
            $activeOtp->increment('attempts');

            return ['ok' => false, 'message' => 'Mã OTP chưa chính xác. Vui lòng kiểm tra lại hộp thư email mới.'];
        }

        $dup = $this->customerRepo->findByNormalizedEmail($pendingEmail);
        if ($dup && $dup->ma_kh !== $kh->ma_kh) {
            return ['ok' => false, 'message' => 'Email mới vừa được tài khoản khác sử dụng.'];
        }

        DB::transaction(function () use ($kh, $activeOtp, $pendingEmail) {
            $activeOtp->update(['used_at' => now()]);
            $kh->update([
                'email' => $pendingEmail,
                'pending_email' => null,
                'pending_email_requested_at' => null,
                'email_verified_at' => now(),
            ]);
        });

        return [
            'ok' => true,
            'email' => $pendingEmail,
            'message' => "Đã xác thực và cập nhật email mới {$this->maskEmail($pendingEmail)} thành công!",
        ];
    }

    public function cancelPendingEmailChange(KhachHang $kh): void
    {
        if (! empty($kh->pending_email)) {
            EmailOtp::where('email', $this->normalizeEmail($kh->pending_email))
                ->where('purpose', 'change_email')
                ->whereNull('used_at')
                ->update(['invalidated_at' => now()]);
        }
        $kh->update([
            'pending_email' => null,
            'pending_email_requested_at' => null,
        ]);
    }

    /**
     * Đăng ký bằng email (không bắt buộc SĐT), chặn trùng lặp và gửi OTP kích hoạt (TK02, TK03, TK04).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function registerWithEmail(array $input): array
    {
        $name = trim((string) ($input['ho_ten'] ?? ''));
        $email = $this->normalizeEmail((string) ($input['email'] ?? ''));
        $phone = trim((string) ($input['so_dien_thoai'] ?? ''));
        $dobRaw = trim((string) ($input['ngay_sinh'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        $existing = $this->customerRepo->findByNormalizedEmail($email);
        if ($existing) {
            if ($existing->trang_thai === 'Đã kích hoạt') {
                return [
                    'ok' => false,
                    'status' => 'duplicate_active',
                    'email' => $email,
                    'message' => 'Email này đã có tài khoản CGV. Bạn có thể Đăng nhập hoặc dùng Quên mật khẩu.',
                ];
            }

            return [
                'ok' => false,
                'status' => 'duplicate_pending',
                'email' => $email,
                'message' => 'Email này đã đăng ký và đang chờ xác thực OTP. Bạn có thể bấm Gửi lại mã kích hoạt.',
            ];
        }

        if ($phone !== '' && KhachHang::where('so_dien_thoai', $phone)->exists()) {
            return [
                'ok' => false,
                'status' => 'phone_taken',
                'email' => $email,
                'message' => 'Số điện thoại này đã được sử dụng cho một tài khoản khác.',
            ];
        }

        $dob = null;
        if ($dobRaw !== '') {
            $dob = str_contains($dobRaw, '/')
                ? Carbon::createFromFormat('d/m/Y', $dobRaw)->format('Y-m-d')
                : $dobRaw;
        }

        try {
            $sendResult = DB::transaction(function () use ($name, $email, $phone, $dob, $password) {
                $next = KhachHang::count() + 1;
                $maKh = 'KH'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
                while (KhachHang::find($maKh)) {
                    $next++;
                    $maKh = 'KH'.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
                }

                $kh = KhachHang::create([
                    'ma_kh' => $maKh,
                    'ho_ten' => $name,
                    'so_dien_thoai' => $phone !== '' ? $phone : null,
                    'email' => $email,
                    'ngay_sinh' => $dob,
                    'mat_khau_bam' => Hash::make($password),
                    'trang_thai' => 'Chờ xác thực',
                    'email_verified_at' => null,
                ]);

                $age = $dob ? (2026 - (int) date('Y', strtotime($dob))) : 25;
                TheHoiVien::create([
                    'ma_the' => 'CGV-HV-'.random_int(100000, 999999),
                    'ma_kh' => $kh->ma_kh,
                    'hang_the' => $age <= 22 ? 'U22' : 'Member',
                    'diem_tich_luy' => 0,
                    'tong_chi_tieu_nam' => 0,
                    'nguong_vip' => 2500000,
                    'trang_thai' => 'Chờ kích hoạt',
                ]);

                return $this->issueAndSendOtp($email, $kh->ho_ten, false);
            });

            if (! ($sendResult['ok'] ?? false)) {
                return [
                    'ok' => false,
                    'status' => 'mail_failed',
                    'message' => $sendResult['message'] ?? 'Không thể gửi email xác thực.',
                ];
            }

            session(['register_pending_email' => $email]);

            return [
                'ok' => true,
                'email' => $email,
                'masked_email' => $this->maskEmail($email),
                'message' => "Đã gửi mã OTP kích hoạt đến {$this->maskEmail($email)}.",
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status' => 'mail_failed',
                'message' => 'Hệ thống chưa gửi được email xác thực OTP: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Phát hành và gửi mã OTP mới qua email, vô hiệu hóa các mã chưa dùng trước đó (TK04, TK05).
     *
     * @return array<string, mixed>
     */
    public function issueAndSendOtp(string $rawEmail, ?string $hoTen = null, bool $isResend = true): array
    {
        $email = $this->normalizeEmail($rawEmail);
        $kh = $this->customerRepo->findByNormalizedEmail($email);

        if (! $kh && $hoTen === null) {
            return ['ok' => false, 'message' => 'Không tìm thấy tài khoản chờ xác thực cho email này.'];
        }
        if ($kh && $kh->trang_thai === 'Đã kích hoạt') {
            return ['ok' => false, 'message' => 'Tài khoản đã được kích hoạt trước đó. Vui lòng đăng nhập.'];
        }

        $displayName = $hoTen ?? ($kh?->ho_ten ?? 'Hội viên CGV');

        $latest = EmailOtp::where('email', $email)
            ->where('purpose', 'register')
            ->latest('id')
            ->first();

        if ($isResend && $latest) {
            $elapsed = $latest->last_sent_at ? $latest->last_sent_at->diffInSeconds(now()) : self::OTP_RESEND_COOLDOWN_SECONDS;
            if ($elapsed < self::OTP_RESEND_COOLDOWN_SECONDS) {
                $wait = self::OTP_RESEND_COOLDOWN_SECONDS - $elapsed;

                return [
                    'ok' => false,
                    'wait_seconds' => $wait,
                    'message' => "Vui lòng đợi {$wait} giây trước khi yêu cầu gửi lại mã OTP.",
                ];
            }

            $recentResends = EmailOtp::where('email', $email)
                ->where('purpose', 'register')
                ->where('created_at', '>=', now()->subHour())
                ->count();
            if ($recentResends >= self::OTP_MAX_RESENDS) {
                return [
                    'ok' => false,
                    'message' => 'Bạn đã đạt giới hạn tối đa '.self::OTP_MAX_RESENDS.' lần gửi mã OTP trong 1 giờ. Vui lòng thử lại sau.',
                ];
            }
        }

        $plainOtp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $nextResend = ($isResend && $latest) ? ((int) $latest->resend_count + 1) : 1;

        $previousActiveIds = EmailOtp::where('email', $email)
            ->where('purpose', 'register')
            ->whereNull('used_at')
            ->whereNull('invalidated_at')
            ->pluck('id')
            ->all();

        if (! empty($previousActiveIds)) {
            EmailOtp::whereIn('id', $previousActiveIds)->update(['invalidated_at' => now()]);
        }

        $otpRecord = EmailOtp::create([
            'email' => $email,
            'purpose' => 'register',
            'otp_hash' => Hash::make($plainOtp),
            'expires_at' => now()->addMinutes(self::OTP_EXPIRE_MINUTES),
            'attempts' => 0,
            'max_attempts' => self::OTP_MAX_ATTEMPTS,
            'resend_count' => $nextResend,
            'last_sent_at' => now(),
        ]);

        try {
            Mail::to($email)->send(new RegisterOtpMail($displayName, $plainOtp, self::OTP_EXPIRE_MINUTES));
        } catch (Throwable $e) {
            $otpRecord->delete();
            if (! empty($previousActiveIds)) {
                EmailOtp::whereIn('id', $previousActiveIds)->update(['invalidated_at' => null]);
            }
            if (! $isResend) {
                throw $e;
            }

            return [
                'ok' => false,
                'message' => 'Không thể gửi email OTP lúc này: '.$e->getMessage(),
            ];
        }

        session(['register_pending_email' => $email]);

        return [
            'ok' => true,
            'email' => $email,
            'masked_email' => $this->maskEmail($email),
            'cooldown' => self::OTP_RESEND_COOLDOWN_SECONDS,
            'message' => "Đã gửi mã OTP mới đến {$this->maskEmail($email)}.",
        ];
    }

    /**
     * Xác thực mã OTP một lần, kiểm tra hết hạn, thay thế mã và giới hạn số lần nhập sai (TK05).
     *
     * @return array<string, mixed>
     */
    public function verifyOtp(string $rawEmail, string $rawOtp): array
    {
        $email = $this->normalizeEmail($rawEmail);
        $otpInput = preg_replace('/\D/', '', $rawOtp);

        $kh = $this->customerRepo->findByNormalizedEmail($email);
        if (! $kh) {
            return [
                'ok' => false,
                'code' => 'not_found',
                'message' => 'Không tìm thấy tài khoản chờ kích hoạt cho email này. Vui lòng đăng ký lại.',
            ];
        }
        if ($kh->trang_thai === 'Đã kích hoạt') {
            return [
                'ok' => false,
                'code' => 'already_active',
                'message' => 'Tài khoản đã được kích hoạt trước đó. Vui lòng đăng nhập.',
            ];
        }
        if (strlen($otpInput) !== 6) {
            return [
                'ok' => false,
                'code' => 'format',
                'message' => 'Vui lòng nhập đủ 6 chữ số OTP từ email của bạn.',
            ];
        }

        $activeOtp = EmailOtp::where('email', $email)
            ->where('purpose', 'register')
            ->whereNull('used_at')
            ->whereNull('invalidated_at')
            ->latest('id')
            ->first();

        if (! $activeOtp) {
            $wasUsed = EmailOtp::where('email', $email)
                ->where('purpose', 'register')
                ->whereNotNull('used_at')
                ->exists();

            return [
                'ok' => false,
                'code' => $wasUsed ? 'already_used' : 'no_active_otp',
                'message' => $wasUsed
                    ? 'Mã OTP đã được sử dụng trước đó. Vui lòng đăng nhập.'
                    : 'Chưa có mã OTP còn hiệu lực. Vui lòng bấm Gửi lại mã mới.',
            ];
        }

        if ($activeOtp->attempts >= $activeOtp->max_attempts) {
            return [
                'ok' => false,
                'code' => 'max_attempts',
                'message' => 'Bạn đã nhập sai quá '.$activeOtp->max_attempts.' lần. Vui lòng bấm Gửi lại mã OTP mới để tiếp tục.',
            ];
        }

        if (now()->greaterThan($activeOtp->expires_at)) {
            return [
                'ok' => false,
                'code' => 'expired',
                'message' => 'Mã OTP đã hết hạn sử dụng. Vui lòng bấm Gửi lại mã mới.',
            ];
        }

        if (! Hash::check($otpInput, $activeOtp->otp_hash)) {
            $supersededMatch = EmailOtp::where('email', $email)
                ->where('purpose', 'register')
                ->whereNotNull('invalidated_at')
                ->orderByDesc('id')
                ->get()
                ->contains(fn (EmailOtp $old) => Hash::check($otpInput, $old->otp_hash));

            $activeOtp->increment('attempts');
            $remaining = max(0, (int) $activeOtp->max_attempts - (int) $activeOtp->attempts);

            if ($supersededMatch) {
                return [
                    'ok' => false,
                    'code' => 'superseded',
                    'message' => $remaining > 0
                        ? "Mã OTP này đã được thay bằng mã mới hơn. Vui lòng dùng mã trong email mới nhất (còn {$remaining} lần thử)."
                        : 'Mã OTP này đã được thay bằng mã mới và đã hết lượt thử. Vui lòng bấm Gửi lại mã mới.',
                ];
            }

            return [
                'ok' => false,
                'code' => $remaining === 0 ? 'max_attempts' : 'mismatch',
                'message' => $remaining === 0
                    ? 'Bạn đã nhập sai hết '.$activeOtp->max_attempts.' lần cho phép. Vui lòng bấm Gửi lại mã mới.'
                    : "Mã OTP không đúng (còn {$remaining} lần thử). Vui lòng kiểm tra email hoặc bấm Gửi lại mã.",
            ];
        }

        DB::transaction(function () use ($activeOtp, $kh) {
            $activeOtp->update(['used_at' => now()]);
            $kh->update([
                'trang_thai' => 'Đã kích hoạt',
                'email_verified_at' => now(),
            ]);
            if ($kh->theHoiVien) {
                $kh->theHoiVien->update(['trang_thai' => 'Hoạt động']);
            }
        });

        session()->forget('register_pending_email');

        return [
            'ok' => true,
            'message' => 'Kích hoạt tài khoản thành công! Vui lòng đăng nhập bằng email và mật khẩu đã đăng ký.',
        ];
    }

    /**
     * Đổi email cho tài khoản đang chờ xác thực rồi gửi lại mã OTP (TK04: nút Sửa email).
     *
     * @return array<string, mixed>
     */
    public function changePendingEmail(string $currentRawEmail, string $newRawEmail): array
    {
        $oldEmail = $this->normalizeEmail($currentRawEmail);
        $newEmail = $this->normalizeEmail($newRawEmail);

        $pending = $this->customerRepo->findByNormalizedEmail($oldEmail);
        if (! $pending || $pending->trang_thai !== 'Chờ xác thực') {
            return ['ok' => false, 'message' => 'Không tìm thấy tài khoản chờ xác thực để đổi email.'];
        }

        if ($oldEmail === $newEmail) {
            return $this->issueAndSendOtp($newEmail, $pending->ho_ten, true);
        }

        $conflict = $this->customerRepo->findByNormalizedEmail($newEmail);
        if ($conflict) {
            return [
                'ok' => false,
                'duplicate_active' => $conflict->trang_thai === 'Đã kích hoạt',
                'message' => $conflict->trang_thai === 'Đã kích hoạt'
                    ? 'Email mới đã có tài khoản CGV hoạt động. Bạn có thể Đăng nhập hoặc dùng Quên mật khẩu.'
                    : 'Email mới đang chờ xác thực ở tài khoản khác.',
            ];
        }

        try {
            DB::transaction(function () use ($pending, $oldEmail, $newEmail) {
                EmailOtp::where('email', $oldEmail)->whereNull('used_at')->update(['invalidated_at' => now()]);
                $pending->update(['email' => $newEmail]);
                $res = $this->issueAndSendOtp($newEmail, $pending->ho_ten, false);
                if (! ($res['ok'] ?? false)) {
                    throw new \RuntimeException($res['message'] ?? 'Không thể gửi email.');
                }
            });
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Không thể đổi email và gửi OTP mới: '.$e->getMessage()];
        }

        session(['register_pending_email' => $newEmail]);

        return [
            'ok' => true,
            'email' => $newEmail,
            'masked_email' => $this->maskEmail($newEmail),
            'message' => "Đã cập nhật email sang {$this->maskEmail($newEmail)} và gửi mã OTP mới.",
        ];
    }

    /**
     * Tạo token đặt lại mật khẩu có thời hạn, dùng một lần và gửi liên kết qua email (TK07).
     *
     * @return array<string, mixed>
     */
    public function sendPasswordResetLink(string $rawEmail, bool $isResend = false): array
    {
        $email = $this->normalizeEmail($rawEmail);
        $account = $this->customerRepo->findByNormalizedEmail($email)
            ?? $this->customerRepo->findStaffByUsername($email);

        if (! $account) {
            return [
                'ok' => false,
                'code' => 'not_found',
                'message' => 'Email này chưa được đăng ký trong hệ thống CGV.',
            ];
        }

        if ($account instanceof KhachHang && $account->trang_thai !== 'Đã kích hoạt') {
            return [
                'ok' => false,
                'code' => 'unverified',
                'email' => $account->email,
                'message' => 'Tài khoản này chưa kích hoạt OTP. Vui lòng hoàn tất xác thực email trước khi đặt lại mật khẩu.',
            ];
        }

        $existingRow = DB::table('password_reset_tokens')->where('email', $email)->first();
        if ($isResend && $existingRow && ! empty($existingRow->last_sent_at)) {
            $elapsed = Carbon::parse($existingRow->last_sent_at)->diffInSeconds(now());
            if ($elapsed < self::RESET_RESEND_COOLDOWN_SECONDS) {
                $wait = self::RESET_RESEND_COOLDOWN_SECONDS - $elapsed;

                return [
                    'ok' => false,
                    'wait_seconds' => $wait,
                    'message' => "Vui lòng đợi {$wait} giây trước khi yêu cầu gửi lại liên kết.",
                ];
            }
        }

        $plainToken = Str::random(64);
        $tokenHash = hash('sha256', $plainToken);
        $expiresAt = now()->addMinutes(self::RESET_EXPIRE_MINUTES);
        $resendCount = $existingRow ? ((int) ($existingRow->resend_count ?? 0) + 1) : 1;

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            [
                'token' => $tokenHash,
                'created_at' => now(),
                'expires_at' => $expiresAt,
                'last_sent_at' => now(),
                'resend_count' => $resendCount,
                'used_at' => null,
            ]
        );

        $resetUrl = route('auth.password.reset', [
            'token' => $plainToken,
            'email' => $email,
        ]);

        try {
            Mail::to($email)->send(new ResetPasswordMail($account->ho_ten, $resetUrl, self::RESET_EXPIRE_MINUTES));
        } catch (Throwable $e) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();

            return [
                'ok' => false,
                'code' => 'mail_failed',
                'message' => 'Hệ thống chưa gửi được email đặt lại mật khẩu: '.$e->getMessage(),
            ];
        }

        session(['reset_sent_email' => $email]);

        return [
            'ok' => true,
            'email' => $email,
            'masked_email' => $this->maskEmail($email),
            'message' => "Đã gửi liên kết đặt lại mật khẩu đến {$this->maskEmail($email)}.",
        ];
    }

    /**
     * Kiểm tra token đặt lại mật khẩu còn hạn và chưa dùng (TK07).
     *
     * @return array{valid: bool, message: ?string}
     */
    public function validateResetToken(string $rawEmail, string $plainToken): array
    {
        $email = $this->normalizeEmail($rawEmail);
        $row = DB::table('password_reset_tokens')->where('email', $email)->first();

        if (! $row || ! hash_equals((string) $row->token, hash('sha256', $plainToken))) {
            return ['valid' => false, 'message' => 'Liên kết đặt lại mật khẩu không hợp lệ.'];
        }
        if (! empty($row->used_at)) {
            return ['valid' => false, 'message' => 'Liên kết đặt lại mật khẩu này đã được sử dụng.'];
        }
        if (empty($row->expires_at) || now()->greaterThan(Carbon::parse($row->expires_at))) {
            return ['valid' => false, 'message' => 'Liên kết đặt lại mật khẩu đã hết hạn. Vui lòng yêu cầu gửi lại liên kết mới.'];
        }

        return ['valid' => true, 'message' => null];
    }

    /**
     * Lưu mật khẩu mới, vô hiệu hóa mật khẩu cũ và đánh dấu token đã sử dụng một lần (TK07).
     *
     * @return array<string, mixed>
     */
    public function completePasswordReset(string $rawEmail, string $plainToken, string $newPassword): array
    {
        $email = $this->normalizeEmail($rawEmail);
        $check = $this->validateResetToken($email, $plainToken);
        if (! $check['valid']) {
            return ['ok' => false, 'message' => $check['message']];
        }

        $kh = $this->customerRepo->findByNormalizedEmail($email);
        $nv = $kh ? null : $this->customerRepo->findStaffByUsername($email);
        $account = $kh ?? $nv;

        if (! $account) {
            return ['ok' => false, 'message' => 'Không tìm thấy tài khoản tương ứng với email này.'];
        }

        DB::transaction(function () use ($account, $email, $newPassword) {
            $account->update([
                'mat_khau_bam' => Hash::make($newPassword),
            ]);

            DB::table('password_reset_tokens')
                ->where('email', $email)
                ->update(['used_at' => now()]);
        });

        session()->forget('reset_sent_email');

        return [
            'ok' => true,
            'message' => 'Đã cập nhật mật khẩu mới thành công! Vui lòng đăng nhập bằng mật khẩu mới.',
        ];
    }

    /**
     * Trả thông tin tóm tắt trạng thái OTP hiện tại để hiển thị cooldown & hướng dẫn trên màn hình xác thực.
     *
     * @return array<string, mixed>
     */
    public function otpStatusForEmail(string $rawEmail): array
    {
        $email = $this->normalizeEmail($rawEmail);
        $latest = EmailOtp::where('email', $email)
            ->where('purpose', 'register')
            ->whereNull('used_at')
            ->whereNull('invalidated_at')
            ->latest('id')
            ->first();

        $cooldownRemaining = 0;
        if ($latest && $latest->last_sent_at) {
            $elapsed = $latest->last_sent_at->diffInSeconds(now());
            $cooldownRemaining = max(0, self::OTP_RESEND_COOLDOWN_SECONDS - $elapsed);
        }

        return [
            'email' => $email,
            'masked_email' => $this->maskEmail($email),
            'cooldown' => $cooldownRemaining,
            'attempts_used' => (int) ($latest?->attempts ?? 0),
            'max_attempts' => (int) ($latest?->max_attempts ?? self::OTP_MAX_ATTEMPTS),
            'expires_at' => $latest?->expires_at?->format('H:i'),
        ];
    }

    /**
     * @param  array<string, mixed>  $authData
     */
    private function resetSessionForAuthenticatedUser(array $authData): void
    {
        session()->forget([
            'auth_type',
            'auth_role',
            'auth_customer_id',
            'auth_staff_id',
            'auth_staff_name',
            'auth_staff_sub',
            'auth_permissions',
            'booking_draft',
            'active_hold_order_id',
            'booking_hold_token',
            'payos_pending_order',
            'register_pending_email',
            'reset_sent_email',
            'checkin_state',
            'last_fb_order',
        ]);
        session()->regenerate();
        session($authData);
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function resetPassword(string $account, string $newPassword): array
    {
        $clean = trim($account);
        if ($clean === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập số điện thoại hoặc email đã đăng ký.'];
        }

        $kh = $this->customerRepo->findByPhoneOrEmail($clean);
        if ($kh) {
            $kh->update(['mat_khau_bam' => Hash::make($newPassword)]);

            return ['ok' => true, 'message' => 'Đã cập nhật mật khẩu mới thành công!'];
        }

        $staff = $this->customerRepo->findStaffByUsername($clean);
        if ($staff) {
            $staff->update(['mat_khau_bam' => Hash::make($newPassword)]);

            return ['ok' => true, 'message' => 'Đã cập nhật mật khẩu nhân viên thành công!'];
        }

        return ['ok' => false, 'message' => 'Không tìm thấy tài khoản khớp với thông tin đã nhập.'];
    }
}
