// @ts-check
const { test, expect } = require('@playwright/test');

test.describe('CGV Cinemas API & HTTP Endpoint Tests', () => {
  test('API-01 [CN1]: Endpoint bảo vệ trả 302 chuyển hướng /auth/login khi chưa đăng nhập', async ({ request }) => {
    for (const ep of ['/', '/tickets', '/admin/movies', '/ops/refund']) {
      const res = await request.get(ep, { maxRedirects: 0 });
      expect(res.status(), `Endpoint ${ep} phải chặn khách chưa đăng nhập`).toBe(302);
      expect(res.headers()['location']).toContain('/auth/login');
    }
  });

  test('API-02 [CN2]: API tải lịch chiếu cục bộ /movie/PH01?partial=1 trả về JSON hợp lệ', async ({ page }) => {
    // Đăng nhập để lấy session hợp lệ
    await page.goto('/auth/login');
    await page.fill('#login-identifier', '0909123456');
    await page.fill('#login-password-input', 'cgv2026demo');
    await page.click('button[type="submit"]');
    await expect(page).toHaveURL(/\/$/);

    const res = await page.request.get('/movie/PH01?partial=1', {
      headers: { Accept: 'application/json' },
    });
    expect(res.status()).toBe(200);
    const body = await res.json();
    expect(body.ok).toBe(true);
    expect(body).toHaveProperty('selectedDate');
    expect(body).toHaveProperty('html');
  });

  test('API-03 [CN1]: Phân quyền chặt chẽ — Khách hàng truy cập /admin/movies và /ops/refund bị chặn 403', async ({ page }) => {
    await page.goto('/auth/login');
    await page.fill('#login-identifier', '0909123456');
    await page.fill('#login-password-input', 'cgv2026demo');
    await page.click('button[type="submit"]');
    await expect(page).toHaveURL(/\/$/);

    const adminRes = await page.request.get('/admin/movies');
    expect(adminRes.status()).toBe(403);

    const opsRes = await page.request.get('/ops/refund');
    expect(opsRes.status()).toBe(403);
  });

  test('API-04 [CN3]: API /ops/pos/quote trả về JSON báo giá chính xác cho nhân viên POS', async ({ page }) => {
    await page.goto('/auth/login');
    await page.fill('#login-identifier', 'NV01');
    await page.fill('#login-password-input', 'cgv2026demo');
    await page.click('button[type="submit"]');
    await expect(page).toHaveURL(/\/ops/);

    const res = await page.request.get('/ops/pos/quote?showtime=SC-101&seats=D1,D3', {
      headers: { Accept: 'application/json' },
    });
    expect(res.status()).toBe(200);
    const json = await res.json();
    expect(json.ok).toBe(true);
    expect(json.summary).toHaveProperty('ticketSubtotal');
    expect(json.summary.ticketSubtotal).toBe(270000);
  });

  test('API-05 [CN4]: Quản lý rạp xuất báo cáo CSV /admin/reports/export-csv trả về 200 text/csv', async ({ page }) => {
    await page.goto('/auth/login');
    await page.fill('#login-identifier', 'QL01');
    await page.fill('#login-password-input', 'cgv2026demo');
    await page.click('button[type="submit"]');
    await expect(page).toHaveURL(/\/admin\/movies/);

    const res = await page.request.get('/admin/reports/export-csv');
    expect(res.status()).toBe(200);
    expect(res.headers()['content-type']).toContain('text/csv');
  });

  test('API-06 [CN5]: Webhook /payos/webhook và /payment/gateway/webhook từ chối chữ ký không hợp lệ', async ({ request }) => {
    const gatewayRes = await request.post('/payment/gateway/webhook', {
      data: {
        order_id: 'DH-FAKE-001',
        status: 'PAID',
        amount: 135000,
        signature: 'invalid-hmac-signature',
      },
      headers: { Accept: 'application/json' },
    });
    expect(gatewayRes.status(), '/payment/gateway/webhook phải trả 400 khi sai chữ ký').toBe(400);
    const gatewayJson = await gatewayRes.json();
    expect(gatewayJson.ok).toBe(false);
    expect(gatewayJson.message).toContain('Chữ ký');

    const payosRes = await request.post('/payos/webhook', {
      data: {
        code: '00',
        desc: 'success',
        success: true,
        data: {
          orderCode: 99999901,
          amount: 135000,
          description: 'CGV FAKE WEBHOOK',
        },
        signature: 'invalid-payos-signature',
      },
      headers: { Accept: 'application/json' },
    });
    expect(payosRes.status(), '/payos/webhook phải trả 400 khi sai chữ ký').toBe(400);
    const payosJson = await payosRes.json();
    expect(payosJson.success).toBe(false);
    expect(payosJson.message).toBe('Invalid signature');
  });
});
