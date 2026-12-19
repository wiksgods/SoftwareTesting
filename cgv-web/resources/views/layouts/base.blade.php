<!doctype html>
<html lang="vi">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>@yield('title', 'CGV Cinemas — Cinematic Experience')</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:ital,wght@0,400;0,500;0,600;0,700;0,800;1,400&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="antialiased @yield('body_class')">
    @yield('shell')

    {{-- Global Toast Container (bottom-right on desktop, bottom-center on mobile) --}}
    <div id="cgv-toast-container" role="status" aria-live="polite" class="pointer-events-none fixed inset-x-3 sm:inset-x-auto bottom-4 sm:bottom-5 sm:right-5 z-[100] flex flex-col-reverse gap-2 sm:max-w-sm sm:w-full"></div>

    {{-- Global System Modals Dialog (SystemModalsDialog.tsx equivalent) --}}
    <div id="cgv-system-modal-overlay" data-cgv-modal class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-black/60 backdrop-blur-[2px]">
        <div data-cgv-backdrop class="absolute inset-0"></div>
        <div class="relative z-10 w-full max-w-md">
            @php
                $isStaffSession = session('auth_type') === 'staff';
                $allowedModalKinds = $isStaffSession
                    ? ['payment-success', 'payment-pending', 'payment-error', 'cancel-confirm', 'age-denied', 'schedule-conflict', 'unsaved-changes', 'delete-room', 'email-invalid']
                    : ['payment-success', 'payment-pending', 'payment-error', 'cancel-confirm', 'email-invalid'];
            @endphp
            @foreach (\App\Support\CgvFormat::systemModals() as $spec)
                @if (in_array($spec['kind'], $allowedModalKinds, true))
                    <div data-system-modal-item="{{ $spec['kind'] }}" class="hidden">
                        <x-system-modal-card :spec="$spec" :overlay="true" />
                    </div>
                @endif
            @endforeach
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            @if (session('toast_success'))
                window.cgvToast(@json(session('toast_success')), 'success');
            @endif
            @if (session('toast_error'))
                window.cgvToast(@json(session('toast_error')), 'error');
            @endif
            @if (session('toast_warning'))
                window.cgvToast(@json(session('toast_warning')), 'warning');
            @endif
            @if (session('toast_info'))
                window.cgvToast(@json(session('toast_info')), 'info');
            @endif
            @if (session('active_modal'))
                window.cgvOpenSystemModal(@json(session('active_modal')));
            @endif
        });
    </script>
    @stack('scripts')
</body>
</html>
