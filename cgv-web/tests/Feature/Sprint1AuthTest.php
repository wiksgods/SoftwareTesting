<?php

namespace Tests\Feature;

use App\Mail\RegisterOtpMail;
use App\Mail\ResetPasswordMail;
use App\Models\EmailOtp;
use App\Models\KhachHang;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Sprint1AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CgvDatabaseSeeder::class);
    }

    public function test_tk01_first_screen_redirects_guests_to_empty_login_and_allows_auth_pages(): void
    {
        foreach (['/', '/movie/PH01', '/booking/SC-101/seats', '/booking/SC-101/payment', '/tickets', '/promotions', '/ops', '/admin/movies'] as $protectedUrl) {
            $this->get($protectedUrl)->assertRedirect(route('auth.login'));
        }

        $loginHtml = $this->get('/auth/login')->assertStatus(200)->getContent();
        $this->assertStringNotContainsString('value="0909123456"', $loginHtml);
        $this->assertStringNotContainsString('value="cgv2026demo"', $loginHtml);
        $this->assertStringContainsString('data-password-toggle="login-password-input"', $loginHtml);

        $registerHtml = $this->get('/auth/register')->assertStatus(200)->getContent();
        $this->assertStringContainsString('data-password-toggle="reg-password-input"', $registerHtml);
        $this->assertStringContainsString('data-password-toggle="reg-password-confirm-input"', $registerHtml);
        $this->get('/auth/forgot-password')->assertStatus(200);
    }

    public function test_tk02_tk03_email_registration_optional_phone_and_duplicate_checks(): void
    {
        Mail::fake();

        // Lỗi email sai định dạng và mật khẩu không khớp hiển thị ngay tại ô tương ứng
        $this->post('/auth/register', [
            'ho_ten' => 'Lê Gia Huy',
            'email' => 'not-an-email',
            'password' => 'abc12345',
            'password_confirmation' => 'khacnhau99',
            'agreed' => '1',
        ])->assertSessionHasErrors(['email', 'password']);

        // Đăng ký thành công bằng email KHÔNG cần số điện thoại (TK02)
        $this->post('/auth/register', [
            'ho_ten' => 'Lê Gia Huy',
            'email' => '  GiaHuy.Test@Example.COM  ',
            'password' => 'Passw0rd123',
            'password_confirmation' => 'Passw0rd123',
            'agreed' => '1',
        ])->assertRedirect(route('auth.verify'));

        $this->assertDatabaseHas('khach_hang', [
            'email' => 'giahuy.test@example.com',
            'so_dien_thoai' => null,
            'trang_thai' => 'Chờ xác thực',
        ]);
        Mail::assertSent(RegisterOtpMail::class, fn (RegisterOtpMail $m) => $m->hasTo('giahuy.test@example.com'));

        // Đăng ký lại với email đang Chờ xác thực -> chặn tạo trùng & hướng dẫn gửi lại mã (TK03)
        $this->post('/auth/register', [
            'ho_ten' => 'Người Khác',
            'email' => 'giahuy.test@example.com',
            'password' => 'Passw0rd123',
            'password_confirmation' => 'Passw0rd123',
            'agreed' => '1',
        ])->assertSessionHasErrors('email')
            ->assertSessionHas('duplicate_pending_email', 'giahuy.test@example.com');
        $this->assertSame(1, KhachHang::where('email', 'giahuy.test@example.com')->count());

        // Đăng ký trùng email đã kích hoạt (minhanh@gmail.com) -> hướng dẫn Đăng nhập / Quên mật khẩu (TK03)
        $this->post('/auth/register', [
            'ho_ten' => 'Trùng Email',
            'email' => 'MINHANH@gmail.com',
            'password' => 'Passw0rd123',
            'password_confirmation' => 'Passw0rd123',
            'agreed' => '1',
        ])->assertSessionHasErrors('email')
            ->assertSessionHas('duplicate_active_email', 'minhanh@gmail.com');
    }

    public function test_tk04_tk05_otp_masking_edit_email_expiry_replacement_and_attempt_limits(): void
    {
        Mail::fake();

        $this->post('/auth/register', [
            'ho_ten' => 'Ngọc Lan',
            'email' => 'ngoclan@example.com',
            'password' => 'Passw0rd123',
            'password_confirmation' => 'Passw0rd123',
            'agreed' => '1',
        ])->assertRedirect(route('auth.verify'));

        $verifyPage = $this->get('/auth/verify-otp')->assertStatus(200);
        $verifyPage->assertSee('ng*****@example.com');
        $verifyPage->assertSee('Sửa email');
        $verifyPage->assertSee('Gửi lại mã OTP mới');

        $sent = Mail::sent(RegisterOtpMail::class);
        $this->assertCount(1, $sent);
        $firstOtp = $sent->last()->otpCode;
        $this->assertMatchesRegularExpression('/^\d{6}$/', $firstOtp);

        // Kiểm tra sửa email đang chờ xác thực (TK04)
        $this->post('/auth/verify-otp/email', [
            'new_email' => 'lan.correct@example.com',
        ])->assertRedirect(route('auth.verify'));
        $this->assertDatabaseHas('khach_hang', [
            'email' => 'lan.correct@example.com',
            'trang_thai' => 'Chờ xác thực',
        ]);
        $secondOtp = Mail::sent(RegisterOtpMail::class)->last()->otpCode;

        // Thử gửi lại trong vòng cooldown 60s -> bị chặn (TK05)
        $this->post('/auth/verify-otp/resend')
            ->assertRedirect(route('auth.verify'))
            ->assertSessionHas('toast_warning');

        // Qua 60s cho phép gửi lại -> mã thứ 2 bị thay thế (invalidated_at)
        $latestRecord = EmailOtp::where('email', 'lan.correct@example.com')->latest('id')->first();
        $latestRecord->update(['last_sent_at' => now()->subSeconds(65)]);

        $this->post('/auth/verify-otp/resend')
            ->assertRedirect(route('auth.verify'))
            ->assertSessionHas('toast_success');
        $thirdOtp = Mail::sent(RegisterOtpMail::class)->last()->otpCode;

        // Nhập mã cũ đã bị thay thế -> từ chối và báo rõ mã đã thay bằng mã mới (TK05)
        $this->post('/auth/verify-otp', ['otp' => $secondOtp])
            ->assertSessionHasErrors('otp')
            ->assertSessionHas('otp_error_code', 'superseded');

        // Nhập sai 4 lần nữa -> chạm giới hạn 5 lần thử -> khóa mã hiện tại
        for ($i = 0; $i < 4; $i++) {
            $this->post('/auth/verify-otp', ['otp' => '000000'])->assertSessionHasErrors('otp');
        }
        $this->post('/auth/verify-otp', ['otp' => $thirdOtp])
            ->assertSessionHasErrors('otp')
            ->assertSessionHas('otp_error_code', 'max_attempts');

        // Qua 60s xin mã thứ 4, kích hoạt thành công -> chuyển về Đăng nhập và chỉ dùng 1 lần (TK05)
        $lockedOtp = EmailOtp::where('email', 'lan.correct@example.com')->latest('id')->first();
        $lockedOtp->update(['last_sent_at' => now()->subSeconds(65)]);
        $this->post('/auth/verify-otp/resend')->assertRedirect(route('auth.verify'));
        $fourthOtp = Mail::sent(RegisterOtpMail::class)->last()->otpCode;

        // Nếu hết hạn -> báo hết hạn
        $activeOtp = EmailOtp::where('email', 'lan.correct@example.com')->latest('id')->first();
        $activeOtp->update(['expires_at' => now()->subMinute()]);
        $this->post('/auth/verify-otp', ['otp' => $fourthOtp])
            ->assertSessionHasErrors('otp')
            ->assertSessionHas('otp_error_code', 'expired');

        // Gia hạn lại rồi xác nhận đúng -> kích hoạt thành công & chuyển về /auth/login
        $activeOtp->update(['expires_at' => now()->addMinutes(5)]);
        $this->post('/auth/verify-otp', ['otp' => $fourthOtp])
            ->assertRedirect(route('auth.login'))
            ->assertSessionHas('toast_success');

        $this->assertDatabaseHas('khach_hang', [
            'email' => 'lan.correct@example.com',
            'trang_thai' => 'Đã kích hoạt',
        ]);

        // Không tự đăng nhập ngay (phải vào bằng đăng nhập), và tái sử dụng mã không hoạt động
        $this->get('/')->assertRedirect(route('auth.login'));
    }

    public function test_tk06_tk07_login_verification_guard_and_password_reset_single_use(): void
    {
        // Tài khoản mới chưa kích hoạt không được đăng nhập và có gợi ý gửi lại email
        $this->post('/auth/register', [
            'ho_ten' => 'Minh Đức',
            'email' => 'minhduc@example.com',
            'password' => 'OldPass123',
            'password_confirmation' => 'OldPass123',
            'agreed' => '1',
        ]);

        $this->post('/auth/login', [
            'identifier' => 'minhduc@example.com',
            'password' => 'OldPass123',
        ])->assertSessionHas('unverified_email', 'minhduc@example.com');
        $this->get('/')->assertRedirect(route('auth.login'));

        // Kích hoạt minhduc@example.com và đăng nhập thành công
        KhachHang::where('email', 'minhduc@example.com')->update([
            'trang_thai' => 'Đã kích hoạt',
            'email_verified_at' => now(),
        ]);

        // Nhập sai mật khẩu -> ở lại trang đăng nhập
        $this->post('/auth/login', [
            'identifier' => 'minhduc@example.com',
            'password' => 'WrongPass999',
        ])->assertSessionHasErrors('identifier');

        // Không còn backdoor mặc định 'cgv2026demo' cho tài khoản đặt mật khẩu riêng (TK06)
        $this->post('/auth/login', [
            'identifier' => 'minhduc@example.com',
            'password' => 'cgv2026demo',
        ])->assertSessionHasErrors('identifier');

        // Đúng email & mật khẩu -> vào Khám phá
        $this->post('/auth/login', [
            'identifier' => 'minhduc@example.com',
            'password' => 'OldPass123',
        ])->assertRedirect(route('home'));
        $this->post('/auth/logout')->assertRedirect(route('auth.login'));

        // TK07: Quên mật khẩu gửi liên kết có hạn, dùng một lần
        Mail::fake();

        $this->post('/auth/forgot-password', ['email' => 'minhduc@example.com'])
            ->assertRedirect(route('auth.forgot'));
        $resetMails = Mail::sent(ResetPasswordMail::class);
        $this->assertCount(1, $resetMails);
        $capturedResetUrl = $resetMails->last()->resetUrl;
        $this->assertNotNull($capturedResetUrl);

        $parts = parse_url($capturedResetUrl);
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $qs);
        $token = basename($path);

        // Mở liên kết đặt lại hợp lệ
        $this->get($capturedResetUrl)->assertStatus(200);

        // Đặt mật khẩu mới
        $this->post('/auth/reset-password', [
            'token' => $token,
            'email' => $qs['email'],
            'password' => 'NewPass999',
            'password_confirmation' => 'NewPass999',
        ])->assertRedirect(route('auth.login'));

        // Mật khẩu cũ hết hiệu lực, mật khẩu mới đăng nhập được
        $this->post('/auth/login', ['identifier' => 'minhduc@example.com', 'password' => 'OldPass123'])
            ->assertSessionHasErrors('identifier');
        $this->post('/auth/login', ['identifier' => 'minhduc@example.com', 'password' => 'NewPass999'])
            ->assertRedirect(route('home'));
        $this->post('/auth/logout');

        // Mở lại liên kết cũ không còn hợp lệ (single-use)
        $this->get($capturedResetUrl)->assertSee('đã được sử dụng');
        $this->post('/auth/reset-password', [
            'token' => $token,
            'email' => $qs['email'],
            'password' => 'HackPass999',
            'password_confirmation' => 'HackPass999',
        ])->assertSessionHas('toast_error');

        // Kiểm tra liên kết hết hạn bị từ chối
        DB::table('password_reset_tokens')->where('email', 'minhduc@example.com')->update([
            'used_at' => null,
            'expires_at' => now()->subMinute(),
        ]);
        $this->get($capturedResetUrl)->assertSee('hết hạn');
    }

    public function test_tk08_tk09_session_isolation_logout_no_cache_and_strict_role_permissions(): void
    {
        // Người 1 (KH01) đăng nhập -> thấy vé VE-88412 và KHÔNG thấy nút chuyển Vận hành rạp
        $this->post('/auth/login', ['identifier' => 'minhanh@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        $ticketsKh01 = $this->get('/tickets')->assertStatus(200);
        $ticketsKh01->assertSee('VE-88412');
        $this->assertStringContainsString('no-store', (string) $ticketsKh01->headers->get('Cache-Control'));

        $exploreHtml = $this->get('/')->assertStatus(200)->getContent();
        $this->assertStringNotContainsString('Vận hành rạp', $exploreHtml);

        // Khách không được tự đổi vai trò qua /portal/switch hoặc mở trực tiếp /ops, /admin
        $this->post('/portal/switch', ['role' => 'manager']);
        $this->get('/ops')->assertStatus(403);
        $this->get('/ops/pos')->assertStatus(403);
        $this->get('/admin/movies')->assertStatus(403);

        // Đăng xuất -> quay về Login và mất quyền xem /tickets
        $this->post('/auth/logout')->assertRedirect(route('auth.login'));
        $this->get('/tickets')->assertRedirect(route('auth.login'));

        // Người 2 (KH02) đăng nhập trên cùng thiết bị -> vào /tickets nhưng KHÔNG thấy vé DH20261130-01 / VE-88412 của KH01
        $this->post('/auth/login', ['identifier' => 'quocbao@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('tickets.index'));
        $ticketsKh02 = $this->get('/tickets')->assertStatus(200);
        $ticketsKh02->assertSee('Trần Quốc Bảo');
        $ticketsKh02->assertDontSee('VE-88412');

        // Đăng xuất rồi mở thẳng /auth/login -> đăng nhập vào trang Khám phá (/)
        $this->post('/auth/logout')->assertRedirect(route('auth.login'));
        $this->get('/auth/login')->assertStatus(200);
        $this->post('/auth/login', ['identifier' => 'quocbao@gmail.com', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('home'));

        // Nhân viên bán vé NV01 -> vào được /ops/pos, bị chặn 403 ở / và /admin/*
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));
        $this->get('/ops/pos')->assertStatus(200);
        $this->get('/admin/movies')->assertStatus(403);
        $this->get('/admin/reports')->assertStatus(403);
        $this->get('/')->assertStatus(403);

        // Nhân viên soát vé NV02 -> chỉ có SOAT_VE: vào được /ops/checkin, bị chặn ở /ops/pos và /admin/*
        $this->post('/auth/login', ['identifier' => 'NV02', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('ops.overview'));
        $this->get('/ops/checkin')->assertStatus(200);
        $this->get('/ops/pos')->assertStatus(403);
        $this->get('/admin/movies')->assertStatus(403);

        // Kế toán rạp NV03 -> có LICH_CHIEU_DOI_SOAT: vào được /admin/reports, bị chặn ở /admin/people
        $this->post('/auth/login', ['identifier' => 'NV03', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.reports'));
        $this->get('/admin/reports')->assertStatus(200);
        $this->get('/admin/people')->assertStatus(403);

        // Quản lý rạp QL01 -> vào được toàn bộ /admin/*, /ops/* và xem trước trang công khai (/, /schedule, /movie/PH01)
        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));
        $this->get('/admin/movies')
            ->assertStatus(200)
            ->assertSee('Trang khách hàng');
        $this->get('/admin/people')->assertStatus(200);
        $this->get('/ops')->assertStatus(200);

        $this->get('/')->assertStatus(200)->assertSee('Quản trị hệ thống');
        $this->get('/schedule')->assertStatus(200);
        $this->get('/movie/PH01')->assertStatus(200);
        $this->get('/tickets')->assertStatus(403);
        $this->get('/promotions')->assertStatus(403);
        $this->get('/booking/SC-101/seats')->assertStatus(403);
    }

    public function test_tk04_mail_failure_does_not_claim_otp_was_sent_and_rolls_back(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP refused'));

        $this->post('/auth/register', [
            'ho_ten' => 'Mail Fail User',
            'email' => 'mailfail@example.com',
            'password' => 'Passw0rd123',
            'password_confirmation' => 'Passw0rd123',
            'agreed' => '1',
        ])->assertRedirect()
            ->assertSessionHas('toast_error')
            ->assertSessionMissing('toast_success');

        $this->assertDatabaseMissing('khach_hang', [
            'email' => 'mailfail@example.com',
        ]);
    }

    public function test_logout_via_get_and_expired_csrf_post_clears_session_cleanly(): void
    {
        $this->post('/auth/login', [
            'identifier' => 'minhanh@gmail.com',
            'password' => 'cgv2026demo',
        ])->assertRedirect(route('home'));

        $this->assertSame('customer', session('auth_type'));
        $this->assertSame('KH01', session('auth_customer_id'));

        $getLogout = $this->get('/auth/logout')
            ->assertRedirect(route('auth.login'));
        $this->assertStringContainsString('no-store', (string) $getLogout->headers->get('Cache-Control'));
        $this->assertNull(session('auth_type'));
        $this->assertNull(session('auth_customer_id'));

        // Expired/stale CSRF token on POST /auth/logout must still log out and redirect cleanly instead of 419
        $this->post('/auth/login', [
            'identifier' => 'minhanh@gmail.com',
            'password' => 'cgv2026demo',
        ])->assertRedirect(route('home'));

        $handler = app(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        $logoutRequest = \Illuminate\Http\Request::create('/auth/logout', 'POST');
        $logoutRequest->setLaravelSession(app('session.store'));
        $csrfResponse = $handler->render($logoutRequest, new \Illuminate\Session\TokenMismatchException('CSRF token mismatch.'));

        $this->assertSame(302, $csrfResponse->getStatusCode());
        $this->assertStringContainsString('/auth/login', (string) $csrfResponse->headers->get('Location'));
        $this->assertNull(session('auth_type'));
        $this->assertNull(session('auth_customer_id'));
    }

    public function test_staff_email_management_and_dual_identifier_login_with_single_password(): void
    {
        $loginHtml = $this->get('/auth/login')->assertStatus(200)->getContent();
        $this->assertStringContainsString('placeholder="ten@email.com"', $loginHtml);
        $this->assertStringNotContainsString('Mã nhân viên', $loginHtml);
        $this->assertStringNotContainsString('Email / SĐT', $loginHtml);

        $this->post('/auth/login', ['identifier' => 'QL01', 'password' => 'cgv2026demo'])
            ->assertRedirect(route('admin.movies'));

        $peopleHtml = $this->get('/admin/people?staff=NV01')->assertStatus(200)->getContent();
        $this->assertStringContainsString('name="email"', $peopleHtml);
        $this->assertStringContainsString('nv01@cgv.vn', $peopleHtml);

        $searchHtml = $this->get('/admin/people?sq=nv02@cgv.vn')->assertStatus(200)->getContent();
        $this->assertStringContainsString('NV02', $searchHtml);

        // Email không hợp lệ phải bị từ chối rõ ràng
        $this->post('/admin/people', [
            'action' => 'save_staff',
            'ma_nv' => 'NV01',
            'ho_ten' => 'Trần Hùng',
            'email' => 'not-an-email',
            'chuc_vu' => 'Nhân viên bán vé',
            'ma_rap' => 'RAP01',
            'ca_lam_viec' => 'Ca tối',
            'trang_thai' => 'Hoạt động',
            'perm_pos' => '1',
        ])->assertRedirect(route('admin.people', ['staff' => 'NV01']))
            ->assertSessionHas('toast_error');
        $this->assertDatabaseHas('nhan_vien', ['ma_nv' => 'NV01', 'email' => 'nv01@cgv.vn']);

        // Email trùng với nhân sự khác (NV02) phải bị từ chối không gây lỗi CSDL
        $this->post('/admin/people', [
            'action' => 'save_staff',
            'ma_nv' => 'NV01',
            'ho_ten' => 'Trần Hùng',
            'email' => 'NV02@cgv.vn',
            'chuc_vu' => 'Nhân viên bán vé',
            'ma_rap' => 'RAP01',
            'ca_lam_viec' => 'Ca tối',
            'trang_thai' => 'Hoạt động',
            'perm_pos' => '1',
        ])->assertRedirect(route('admin.people', ['staff' => 'NV01']))
            ->assertSessionHas('toast_error');
        $this->assertDatabaseHas('nhan_vien', ['ma_nv' => 'NV01', 'email' => 'nv01@cgv.vn']);

        // Cập nhật email mới và mật khẩu dùng chung cho NV01
        $this->post('/admin/people', [
            'action' => 'save_staff',
            'ma_nv' => 'NV01',
            'ho_ten' => 'Trần Hùng',
            'email' => '  HUNG.TRAN.STAFF@CGV.VN ',
            'new_password' => 'StaffPass2026!',
            'chuc_vu' => 'Nhân viên bán vé',
            'ma_rap' => 'RAP01',
            'ca_lam_viec' => 'Ca tối',
            'trang_thai' => 'Hoạt động',
            'perm_pos' => '1',
            'perm_member' => '1',
        ])->assertRedirect(route('admin.people', ['staff' => 'NV01']))
            ->assertSessionHas('toast_success');

        $this->assertDatabaseHas('nhan_vien', [
            'ma_nv' => 'NV01',
            'email' => 'hung.tran.staff@cgv.vn',
        ]);

        // Thêm nhân sự mới (+ Thêm) tự sinh email mặc định duy nhất và cho phép cập nhật email + mật khẩu
        $this->post('/admin/people', ['action' => 'add_staff'])
            ->assertRedirect()
            ->assertSessionHas('toast_success');
        $addedStaff = \App\Models\NhanVien::orderByDesc('ma_nv')->first();
        $this->assertNotNull($addedStaff);
        $this->assertNotEmpty($addedStaff->email);

        $this->post('/admin/people', [
            'action' => 'save_staff',
            'ma_nv' => $addedStaff->ma_nv,
            'ho_ten' => 'Nhân viên Ca Đêm',
            'email' => 'staff.moi@cgv.vn',
            'new_password' => 'NewStaff999!',
            'chuc_vu' => 'Nhân viên soát vé',
            'ma_rap' => 'RAP01',
            'ca_lam_viec' => 'Ca tối',
            'trang_thai' => 'Hoạt động',
            'perm_checkin' => '1',
        ])->assertRedirect(route('admin.people', ['staff' => $addedStaff->ma_nv]))
            ->assertSessionHas('toast_success');

        $this->post('/auth/logout')->assertRedirect(route('auth.login'));

        // Lựa chọn 1: đăng nhập NV01 bằng Mã nhân viên + mật khẩu dùng chung
        $this->post('/auth/login', [
            'identifier' => 'nv01',
            'password' => 'StaffPass2026!',
        ])->assertRedirect(route('ops.overview'))
            ->assertSessionHas('auth_staff_id', 'NV01');
        $this->post('/auth/logout')->assertRedirect(route('auth.login'));

        // Lựa chọn 2: đăng nhập NV01 bằng Email + cùng 1 mật khẩu đó
        $this->post('/auth/login', [
            'identifier' => 'HUNG.TRAN.STAFF@CGV.VN',
            'password' => 'StaffPass2026!',
        ])->assertRedirect(route('ops.overview'))
            ->assertSessionHas('auth_staff_id', 'NV01');
        $this->get('/ops/pos')->assertStatus(200);
        $this->post('/auth/logout')->assertRedirect(route('auth.login'));

        // Mật khẩu cũ không còn hợp lệ ở cả 2 cách nhập
        $this->post('/auth/login', ['identifier' => 'NV01', 'password' => 'cgv2026demo'])
            ->assertSessionHasErrors('identifier');
        $this->post('/auth/login', ['identifier' => 'hung.tran.staff@cgv.vn', 'password' => 'cgv2026demo'])
            ->assertSessionHasErrors('identifier');

        // Nhân sự mới cũng đăng nhập được bằng cả Mã NV lẫn Email với cùng 1 mật khẩu
        $this->post('/auth/login', [
            'identifier' => $addedStaff->ma_nv,
            'password' => 'NewStaff999!',
        ])->assertRedirect(route('ops.overview'))
            ->assertSessionHas('auth_staff_id', $addedStaff->ma_nv);
        $this->post('/auth/logout');

        $this->post('/auth/login', [
            'identifier' => 'staff.moi@cgv.vn',
            'password' => 'NewStaff999!',
        ])->assertRedirect(route('ops.overview'))
            ->assertSessionHas('auth_staff_id', $addedStaff->ma_nv);
    }
}
