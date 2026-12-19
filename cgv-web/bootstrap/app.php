<?php

use App\Http\Middleware\CgvAuthenticate;
use App\Http\Middleware\CgvRequireRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->validateCsrfTokens(except: [
            'payos/webhook',
            'payment/gateway/webhook',
        ]);
        $middleware->alias([
            'auth.cgv' => CgvAuthenticate::class,
            'role.cgv' => CgvRequireRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $handleExpiredCsrf = function (Request $request) {
            if ($request->is('auth/logout')) {
                try {
                    if ($request->hasSession()) {
                        $request->session()->flush();
                        $request->session()->invalidate();
                        $request->session()->regenerateToken();
                    }
                } catch (Throwable) {
                }

                if ($request->expectsJson()) {
                    return response()->json([
                        'ok' => true,
                        'message' => 'Bạn đã đăng xuất an toàn.',
                        'redirect' => route('auth.login'),
                    ], 200);
                }

                return redirect()->route('auth.login')
                    ->with('toast_success', 'Bạn đã đăng xuất an toàn.');
            }

            if ($request->hasSession()) {
                $request->session()->regenerateToken();
            }

            $msg = 'Phiên làm việc đã hết hạn hoặc vừa thay đổi ở tab khác. Vui lòng thử lại.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 419);
            }

            return ($request->is('auth/*') ? redirect()->route('auth.login') : redirect()->back(fallback: route('auth.login')))
                ->with('toast_warning', $msg);
        };

        $exceptions->render(function (TokenMismatchException $e, Request $request) use ($handleExpiredCsrf) {
            return $handleExpiredCsrf($request);
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($handleExpiredCsrf) {
            if ($e->getStatusCode() === 419) {
                return $handleExpiredCsrf($request);
            }

            return null;
        });
    })->create();
