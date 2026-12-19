<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\GatewayController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\PayosController;
use Illuminate\Support\Facades\Route;

// 01 XÁC THỰC CÔNG KHAI (TK01 - TK08)
Route::prefix('auth')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('auth.login');
    Route::post('/login', [AuthController::class, 'login'])->name('auth.login.post');
    Route::match(['GET', 'POST'], '/logout', [AuthController::class, 'logout'])->name('auth.logout');

    Route::get('/register', [AuthController::class, 'showRegister'])->name('auth.register');
    Route::post('/register', [AuthController::class, 'register'])->name('auth.register.post');

    Route::get('/verify-otp', [AuthController::class, 'showVerifyOtp'])->name('auth.verify');
    Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->name('auth.verify.post');
    Route::post('/verify-otp/resend', [AuthController::class, 'resendOtp'])->name('auth.verify.resend');
    Route::post('/verify-otp/email', [AuthController::class, 'changePendingEmail'])->name('auth.verify.change_email');

    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('auth.forgot');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('auth.forgot.post');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPasswordForm'])->name('auth.password.reset');
    Route::post('/reset-password', [AuthController::class, 'submitResetPassword'])->name('auth.password.update');
});

// Webhook máy chủ payOS & cổng thử nghiệm (xác thực chữ ký HMAC-SHA256)
Route::post('/payos/webhook', [PayosController::class, 'webhook'])->name('payos.webhook');
Route::post('/payment/gateway/webhook', [GatewayController::class, 'webhook'])->name('gateway.webhook');

// CÁC TUYẾN ĐƯỜNG YÊU CẦU ĐĂNG NHẬP (TK01, TK08, TK09)
Route::middleware('auth.cgv')->group(function () {
    // Ngữ cảnh rạp/thành phố (không cho tự chuyển vai trò)
    Route::post('/portal/switch', [AuthController::class, 'switchContext'])->name('portal.switch');

    // Cổng thanh toán VietQR payOS
    Route::prefix('payos')->middleware('role.cgv:payos')->group(function () {
        Route::post('/create', [PayosController::class, 'createPaymentLink'])->name('payos.create');
        Route::get('/status/{orderCode}', [PayosController::class, 'status'])->name('payos.status');
        Route::get('/return', [PayosController::class, 'handleReturn'])->name('payos.return');
        Route::get('/cancel', [PayosController::class, 'handleCancel'])->name('payos.cancel');
    });

    // 01 KHÁCH HÀNG - Trang công khai (Khách hàng + Quản lý rạp xem trước giao diện web)
    Route::middleware('role.cgv:customer_public')->group(function () {
        Route::get('/', [CustomerController::class, 'explore'])->name('home');
        Route::get('/schedule', [CustomerController::class, 'schedule'])->name('customer.schedule');
        Route::get('/movie/{id}', [CustomerController::class, 'movieDetail'])->name('movie.detail');
    });

    // 01 KHÁCH HÀNG - Đặt vé & Hội viên (chỉ tài khoản khách hàng)
    Route::middleware('role.cgv:customer')->group(function () {
        Route::get('/booking/{showtimeId}/seats', [CustomerController::class, 'seats'])->name('booking.seats');
        Route::post('/booking/draft', [CustomerController::class, 'saveDraft'])->name('booking.draft');
        Route::post('/booking/{showtimeId}/hold', [CustomerController::class, 'holdSeats'])->name('booking.hold');
        Route::post('/booking/{showtimeId}/release', [CustomerController::class, 'releaseHold'])->name('booking.release');
        Route::get('/booking/{showtimeId}/payment', [CustomerController::class, 'payment'])->name('booking.payment');
        Route::post('/booking/{showtimeId}/gateway', [GatewayController::class, 'startGateway'])->name('booking.gateway');
        Route::get('/payment/gateway/{maDon}', [GatewayController::class, 'showSandbox'])->name('gateway.sandbox');
        Route::post('/payment/gateway/{maDon}/confirm', [GatewayController::class, 'confirmSandbox'])->name('gateway.confirm');
        Route::get('/payment/gateway/{maDon}/cancel', [GatewayController::class, 'cancelSandbox'])->name('gateway.cancel');
        Route::post('/payment/gateway/{maDon}/reconcile', [GatewayController::class, 'reconcileSandbox'])->name('gateway.reconcile');
        Route::get('/payment/result/{maDon}', [GatewayController::class, 'showResult'])->name('gateway.result');
        Route::post('/booking/{showtimeId}/complete', [CustomerController::class, 'completePayment'])->name('booking.complete');
        Route::get('/tickets', [CustomerController::class, 'tickets'])->name('tickets.index');
        Route::post('/tickets/{maDon}/resend-email', [CustomerController::class, 'resendTicketEmail'])->name('tickets.resend_email');
        Route::post('/tickets/{maDon}/support', [CustomerController::class, 'requestSupport'])->name('tickets.support');
        Route::post('/tickets/profile', [CustomerController::class, 'updateProfile'])->name('tickets.profile');
        Route::post('/tickets/profile/verify-email', [CustomerController::class, 'verifyProfileEmail'])->name('tickets.profile.verify_email');
        Route::post('/tickets/profile/resend-email-otp', [CustomerController::class, 'resendProfileEmailOtp'])->name('tickets.profile.resend_email_otp');
        Route::post('/tickets/profile/cancel-email', [CustomerController::class, 'cancelProfileEmailChange'])->name('tickets.profile.cancel_email');
        Route::get('/promotions', [CustomerController::class, 'promotions'])->name('promotions.index');
        Route::post('/promotions/redeem', [CustomerController::class, 'redeemPoints'])->name('promotions.redeem');
        Route::post('/promotions/{voucherId}/toggle', [CustomerController::class, 'toggleVoucher'])->name('promotions.toggle');
    });

    // 02 VẬN HÀNH RẠP (Nhân viên / Quản lý theo quyền)
    Route::prefix('ops')->middleware('role.cgv:ops')->group(function () {
        Route::get('/', [OperationsController::class, 'overview'])->name('ops.overview');

        Route::middleware('role.cgv:pos')->group(function () {
            Route::get('/pos', [OperationsController::class, 'pos'])->name('ops.pos');
            Route::get('/pos/quote', [OperationsController::class, 'posQuote'])->name('ops.pos.quote');
            Route::post('/pos', [OperationsController::class, 'submitPos'])->name('ops.pos.post');
            Route::get('/concessions', [OperationsController::class, 'concessions'])->name('ops.concessions');
            Route::post('/concessions', [OperationsController::class, 'submitConcessions'])->name('ops.concessions.post');
            Route::post('/concessions/recipe', [OperationsController::class, 'saveInventoryRecipe'])->name('ops.concessions.recipe');
            Route::post('/concessions/stock-in', [OperationsController::class, 'stockInInventory'])->name('ops.concessions.stock_in');
            Route::post('/concessions/audit', [OperationsController::class, 'auditInventory'])->name('ops.concessions.audit');
            Route::get('/refund', [OperationsController::class, 'refund'])->name('ops.refund');
            Route::post('/refund', [OperationsController::class, 'submitRefund'])->name('ops.refund.post');
            Route::post('/refund/support', [OperationsController::class, 'updateSupportStatus'])->name('ops.refund.support');
            Route::get('/shift', [OperationsController::class, 'shift'])->name('ops.shift');
            Route::post('/shift', [OperationsController::class, 'submitShift'])->name('ops.shift.post');
        });

        Route::middleware('role.cgv:checkin')->group(function () {
            Route::get('/checkin', [OperationsController::class, 'checkin'])->name('ops.checkin');
            Route::post('/checkin', [OperationsController::class, 'submitCheckin'])->name('ops.checkin.post');
        });
    });

    // 03 QUẢN TRỊ & BÁO CÁO (Quản lý / Kế toán theo quyền)
    Route::prefix('admin')->group(function () {
        Route::middleware('role.cgv:reports')->group(function () {
            Route::get('/reports', [AdminController::class, 'reports'])->name('admin.reports');
            Route::post('/reports/approve', [AdminController::class, 'approveReport'])->name('admin.reports.approve');
            Route::get('/reports/export-csv', [AdminController::class, 'exportCsv'])->name('admin.reports.export');
        });

        Route::middleware('role.cgv:admin')->group(function () {
            Route::get('/movies', [AdminController::class, 'movies'])->name('admin.movies');
            Route::post('/movies', [AdminController::class, 'submitMovies'])->name('admin.movies.post');
            Route::get('/rooms', [AdminController::class, 'rooms'])->name('admin.rooms');
            Route::post('/rooms', [AdminController::class, 'submitRooms'])->name('admin.rooms.post');
            Route::get('/pricing', [AdminController::class, 'pricing'])->name('admin.pricing');
            Route::post('/pricing', [AdminController::class, 'submitPricing'])->name('admin.pricing.post');
            Route::get('/people', [AdminController::class, 'people'])->name('admin.people');
            Route::post('/people', [AdminController::class, 'submitPeople'])->name('admin.people.post');
            Route::post('/reports/refund', [AdminController::class, 'refundOrder'])->name('admin.reports.refund');
            Route::get('/settings', [AdminController::class, 'settings'])->name('admin.settings');
            Route::post('/settings', [AdminController::class, 'submitSettings'])->name('admin.settings.post');
            Route::get('/notifications', [AdminController::class, 'notifications'])->name('admin.notifications');
        });
    });
});

Route::fallback(fn () => redirect()->route('home'));
