<?php

namespace Tests\Unit;

use App\Models\EmailOtp;
use App\Models\KhachHang;
use App\Services\AuthService;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Kiểm thử đơn vị & hộp trắng cho AuthService (Hàm #3: verifyEmailChangeOtp, maskEmail, normalizeEmail).
 * Áp dụng: Basis Path Testing (V(G)=8), MC/DC cho điều kiện ghép trùng email ($dup && $dup->ma_kh !== $kh->ma_kh).
 */
class AuthServiceWhiteBoxTest extends TestCase
{
    use RefreshDatabase;

    private AuthService $authService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CgvDatabaseSeeder::class);
        $this->authService = app(AuthService::class);
    }

    // === WHITE-BOX BASIS PATHS & MC/DC CHO AuthService::verifyEmailChangeOtp() ===

    /** Path P1: Không có pending_email */
    public function test_verify_email_change_otp_path1_empty_pending_email(): void
    {
        $kh = KhachHang::findOrFail('KH01');
        $kh->update(['pending_email' => null]);

        $res = $this->authService->verifyEmailChangeOtp($kh->fresh(), '123456');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('Không có yêu cầu đổi email', $res['message']);
    }

    /** Path P2: OTP không đủ 6 chữ số (biên 5 chữ số / chữ cái) */
    public function test_verify_email_change_otp_path2_invalid_otp_length(): void
    {
        $kh = KhachHang::findOrFail('KH01');
        $kh->update(['pending_email' => 'newmail@example.com']);

        $res = $this->authService->verifyEmailChangeOtp($kh->fresh(), '12a45');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('đủ 6 chữ số OTP', $res['message']);
    }

    /** Path P3: Không có bản ghi OTP còn hiệu lực trong CSDL */
    public function test_verify_email_change_otp_path3_no_active_otp_record(): void
    {
        $kh = KhachHang::findOrFail('KH01');
        $kh->update(['pending_email' => 'nootp@example.com']);

        $res = $this->authService->verifyEmailChangeOtp($kh->fresh(), '123456');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('không còn hiệu lực', $res['message']);
    }

    /** Path P4: Đã nhập sai OTP đạt ngưỡng max_attempts (5/5) */
    public function test_verify_email_change_otp_path4_max_attempts_reached(): void
    {
        $kh = KhachHang::findOrFail('KH01');
        $kh->update(['pending_email' => 'locked@example.com']);

        EmailOtp::create([
            'email' => 'locked@example.com',
            'purpose' => 'change_email',
            'otp_hash' => Hash::make('654321'),
            'expires_at' => now()->addMinutes(5),
            'attempts' => 5,
            'max_attempts' => 5,
            'resend_count' => 1,
            'last_sent_at' => now(),
        ]);

        $res = $this->authService->verifyEmailChangeOtp($kh->fresh(), '654321');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('quá 5 lần', $res['message']);
    }

    /** Path P5: Mã OTP đã hết hạn */
    public function test_verify_email_change_otp_path5_expired_otp(): void
    {
        $kh = KhachHang::findOrFail('KH01');
        $kh->update(['pending_email' => 'expired@example.com']);

        EmailOtp::create([
            'email' => 'expired@example.com',
            'purpose' => 'change_email',
            'otp_hash' => Hash::make('654321'),
            'expires_at' => now()->subMinute(),
            'attempts' => 0,
            'max_attempts' => 5,
            'resend_count' => 1,
            'last_sent_at' => now()->subMinutes(11),
        ]);

        $res = $this->authService->verifyEmailChangeOtp($kh->fresh(), '654321');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('đã hết hạn', $res['message']);
    }

    /** Path P6: Mã OTP sai -> tăng attempts thêm 1 */
    public function test_verify_email_change_otp_path6_wrong_otp_increments_attempts(): void
    {
        $kh = KhachHang::findOrFail('KH01');
        $kh->update(['pending_email' => 'wrong@example.com']);

        $otp = EmailOtp::create([
            'email' => 'wrong@example.com',
            'purpose' => 'change_email',
            'otp_hash' => Hash::make('654321'),
            'expires_at' => now()->addMinutes(5),
            'attempts' => 1,
            'max_attempts' => 5,
            'resend_count' => 1,
            'last_sent_at' => now(),
        ]);

        $res = $this->authService->verifyEmailChangeOtp($kh->fresh(), '000000');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('chưa chính xác', $res['message']);
        $this->assertSame(2, $otp->fresh()->attempts);
    }

    /** Path P7 (MC/DC A=True, B=True): Email mới trùng tài khoản KHÁC (KH02) */
    public function test_verify_email_change_otp_path7_duplicate_email_owned_by_other_customer(): void
    {
        $kh1 = KhachHang::findOrFail('KH01');
        $kh2 = KhachHang::findOrFail('KH02');
        $kh1->update(['pending_email' => $kh2->email]);

        EmailOtp::create([
            'email' => $kh2->email,
            'purpose' => 'change_email',
            'otp_hash' => Hash::make('777888'),
            'expires_at' => now()->addMinutes(5),
            'attempts' => 0,
            'max_attempts' => 5,
            'resend_count' => 1,
            'last_sent_at' => now(),
        ]);

        $res = $this->authService->verifyEmailChangeOtp($kh1->fresh(), '777888');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('tài khoản khác sử dụng', $res['message']);
    }

    /** Path P8 (MC/DC A=False): Email mới chưa ai dùng -> cập nhật thành công */
    public function test_verify_email_change_otp_path8_valid_otp_updates_email(): void
    {
        $kh = KhachHang::findOrFail('KH01');
        $kh->update(['pending_email' => 'verified.new@example.com']);

        $otp = EmailOtp::create([
            'email' => 'verified.new@example.com',
            'purpose' => 'change_email',
            'otp_hash' => Hash::make('246810'),
            'expires_at' => now()->addMinutes(5),
            'attempts' => 0,
            'max_attempts' => 5,
            'resend_count' => 1,
            'last_sent_at' => now(),
        ]);

        $res = $this->authService->verifyEmailChangeOtp($kh->fresh(), '246810');
        $this->assertTrue($res['ok']);
        $this->assertSame('verified.new@example.com', $kh->fresh()->email);
        $this->assertNull($kh->fresh()->pending_email);
        $this->assertNotNull($otp->fresh()->used_at);
    }

    /** MC/DC bổ sung (A=True, B=False): Email pending trùng chính tài khoản hiện tại -> cho phép hoàn tất */
    public function test_verify_email_change_otp_mcdc_same_owner_passes(): void
    {
        $kh = KhachHang::findOrFail('KH01');
        $kh->update(['pending_email' => $kh->email]);

        EmailOtp::create([
            'email' => $kh->email,
            'purpose' => 'change_email',
            'otp_hash' => Hash::make('112233'),
            'expires_at' => now()->addMinutes(5),
            'attempts' => 0,
            'max_attempts' => 5,
            'resend_count' => 1,
            'last_sent_at' => now(),
        ]);

        $res = $this->authService->verifyEmailChangeOtp($kh->fresh(), '112233');
        $this->assertTrue($res['ok']);
    }

    // === BIÊN CHO maskEmail & normalizeEmail ===

    public function test_normalize_and_mask_email_boundaries(): void
    {
        $this->assertSame('user@cgv.vn', $this->authService->normalizeEmail('  USER@CGV.VN  '));
        $this->assertSame('plainstring', $this->authService->maskEmail('PlainString'));
        $this->assertSame('a***@cgv.vn', $this->authService->maskEmail('ab@cgv.vn'));
        $this->assertSame('mi*****@gmail.com', $this->authService->maskEmail('minhanh@gmail.com'));
    }
}
