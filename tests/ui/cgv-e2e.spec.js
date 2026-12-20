// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { LoginPage } = require('./pages/LoginPage');
const { ExplorePage } = require('./pages/ExplorePage');
const { BookingPage } = require('./pages/BookingPage');
const { AdminMoviesPage } = require('./pages/AdminMoviesPage');

const evidenceDir = process.env.EVIDENCE_DIR || '';
async function snap(page, filename) {
  if (!evidenceDir) return;
  fs.mkdirSync(evidenceDir, { recursive: true });
  await page.screenshot({ path: path.join(evidenceDir, filename), fullPage: false });
}

test.describe('CGV Cinemas UI E2E Tests (Page Object Model - CN1 to CN6)', () => {
  test('UI-01 [CN1]: Khách vãng lai bị chuyển hướng về trang Đăng nhập với form rỗng', async ({ page }) => {
    await page.goto('/');
    await expect(page).toHaveURL(/\/auth\/login/);
    const loginPage = new LoginPage(page);
    await expect(loginPage.identifierInput).toHaveValue('');
    await expect(loginPage.passwordInput).toHaveValue('');
    await snap(page, 'ui01-login-page.png');
  });

  test('UI-02 [CN1]: Đăng nhập thất bại khi sai mật khẩu và hiển thị thông báo lỗi cụ thể', async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.loginAs('0909123456', 'sai-mat-khau-999');
    await expect(page).toHaveURL(/\/auth\/login/);
    await expect(page.locator('body')).toContainText('Email hoặc mật khẩu chưa chính xác');
    await snap(page, 'ui02-login-error.png');
  });

  test('UI-03 [CN1]: Khách hàng đăng nhập thành công và vào trang Khám phá phim', async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.loginAs('0909123456', 'cgv2026demo');
    await expect(page).toHaveURL(/\/$/);
    await expect(page.locator('body')).toContainText('Lật Mặt 8');
    await snap(page, 'ui03-customer-explore.png');
  });

  test('UI-04 [CN2]: Tìm kiếm phim theo từ khóa và lọc phim tại trang Khám phá', async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.loginAs('0909123456', 'cgv2026demo');

    const explore = new ExplorePage(page);
    await explore.goto('q=Dune');
    await expect(page.locator('body')).toContainText('Dune: Phần Hai');

    await explore.goto('q=KhongTonTaiPhim999');
    await expect(page.locator('body')).not.toContainText('Dune: Phần Hai');
  });

  test('UI-05 [CN2]: Xem chi tiết phim PH01 và lịch chiếu theo cụm rạp tại /schedule', async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.loginAs('0909123456', 'cgv2026demo');

    const explore = new ExplorePage(page);
    await explore.gotoMovieDetail('PH01');
    await expect(page.locator('body')).toContainText('Lật Mặt 8');
    await expect(page.locator('body')).toContainText('T16');
    await snap(page, 'ui05-movie-detail.png');

    await explore.gotoSchedule();
    await expect(page.locator('body')).toContainText('CGV Hùng Vương Plaza');
  });

  test('UI-06 [CN3]: Mở sơ đồ ghế suất SC-101 hiển thị đúng thông tin phòng, màn hình và loại ghế', async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.loginAs('0909123456', 'cgv2026demo');

    const booking = new BookingPage(page);
    await booking.gotoSeats('SC-101');
    await expect(booking.seatMapPanel).toBeVisible();
    await expect(booking.showtimeConfirmation).toContainText('Lật Mặt 8');
    await expect(booking.showtimeConfirmation).toContainText('IMAX');
    await expect(page.locator('body')).toContainText('MÀN HÌNH');
    await snap(page, 'ui06-seat-map.png');
  });

  test('UI-07 [CN5]: Xem trang Ưu đãi /promotions và trang Vé của tôi /tickets', async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.loginAs('0909123456', 'cgv2026demo');

    await page.goto('/promotions');
    await expect(page.locator('body')).toContainText('CGV-GOLD-50K');
    await expect(page.locator('body')).not.toContainText('OLD-EXP-20');

    await page.goto('/tickets');
    await expect(page.locator('body')).toContainText('Nguyễn Minh Anh');
    await snap(page, 'ui07-customer-tickets.png');
  });

  test('UI-08 [CN4]: Quản lý rạp (QL01) đăng nhập vào Không gian Quản trị Phim, Phòng & Bảng giá', async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.loginAs('QL01', 'cgv2026demo');
    await expect(page).toHaveURL(/\/admin\/movies/);
    await expect(page.locator('body')).toContainText('Lật Mặt 8');
    await snap(page, 'ui08-admin-movies.png');

    const adminPage = new AdminMoviesPage(page);
    await adminPage.gotoPricing();
    await expect(page.locator('body')).toContainText('BG03');

    await adminPage.gotoRooms();
    await expect(page.locator('body')).toContainText('Phòng 03');
  });

  test('UI-09 [CN6]: Nhân viên vận hành (NV01) truy cập màn hình POS và Hoàn vé /ops/refund', async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.loginAs('NV01', 'cgv2026demo');
    await expect(page).toHaveURL(/\/ops/);

    await page.goto('/ops/pos');
    await expect(page.locator('body')).toContainText('Lật Mặt 8');

    await page.goto('/ops/refund');
    await expect(page.locator('body')).toContainText('Hoàn');
    await snap(page, 'ui09-ops-refund.png');
  });

  test('UI-10 [CN1]: Đăng xuất xóa phiên làm việc và chặn quay lại trang bảo vệ', async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.loginAs('0909123456', 'cgv2026demo');
    await expect(page).toHaveURL(/\/$/);

    await page.goto('/auth/logout');
    await expect(page).toHaveURL(/\/auth\/login/);

    await page.goto('/tickets');
    await expect(page).toHaveURL(/\/auth\/login/);
  });
});
