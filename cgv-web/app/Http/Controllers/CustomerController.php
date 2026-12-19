<?php

namespace App\Http\Controllers;

use App\Exceptions\SeatConflictException;
use App\Models\ChiTietCombo;
use App\Models\DonHang;
use App\Models\RapChieu;
use App\Models\SuatChieu;
use App\Models\ThamSo;
use App\Models\Ve;
use App\Models\Voucher;
use App\Repositories\BangGiaKhuyenMaiRepository;
use App\Repositories\DonHangVeRepository;
use App\Repositories\KhachHangRepository;
use App\Repositories\PhimRepository;
use App\Repositories\SuatChieuRepository;
use App\Services\AuthService;
use App\Services\BookingService;
use App\Services\CinemaAdminService;
use App\Services\PayosService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Tầng giao tiếp / điều phối (PL / Controller): Luồng Khách hàng (01 KHÁCH HÀNG).
 */
class CustomerController extends Controller
{
    public function __construct(
        private PhimRepository $phimRepo,
        private SuatChieuRepository $showtimeRepo,
        private DonHangVeRepository $orderRepo,
        private KhachHangRepository $customerRepo,
        private BangGiaKhuyenMaiRepository $pricingRepo,
        private BookingService $bookingService,
        private CinemaAdminService $adminService,
        private PayosService $payosService,
        private AuthService $authService,
    ) {}

    private function defaultBookingDraft(string $showtimeId): array
    {
        return [
            'showtimeId' => $showtimeId,
            'selectedSeats' => [],
            'comboQuantities' => [],
            'voucherCode' => '',
            'redeemPoints' => false,
            'paymentMethod' => 'VietQR / Ngân hàng (payOS)',
        ];
    }

    public function explore(Request $request): View
    {
        if ($request->filled('cinema')) {
            session(['selected_cinema' => $request->input('cinema')]);
        }

        $dateOptions = $this->showtimeRepo->discoveryDateOptions(7);
        $defaultDate = $dateOptions[0]['key'];
        $selectedCinema = (string) ($request->input('cinema') ?: session('selected_cinema', 'CGV Hùng Vương Plaza'));

        $tab = $request->input('tab', 'showing');
        $statusFilter = $tab === 'upcoming' ? 'Sắp chiếu' : 'Đang chiếu';
        $search = trim((string) $request->input('q', ''));
        $formatFilter = (string) $request->input('format', 'ALL');
        $genreFilter = (string) $request->input('genre', 'ALL');
        $selectedDateRaw = (string) $request->input('date', $defaultDate);
        $selectedDate = $this->showtimeRepo->normalizeDateYmd($selectedDateRaw) ?? $defaultDate;

        session(['explore_filters' => [
            'tab' => $tab,
            'q' => $search,
            'format' => $formatFilter,
            'genre' => $genreFilter,
            'date' => $selectedDate,
            'cinema' => $selectedCinema,
        ]]);

        $allMovies = $this->phimRepo->allOrdered();
        $maxHeroSlides = max(1, ThamSo::intValue('HERO_MAX_SLIDES', 3));
        $pinnedHeroCode = strtoupper(trim(ThamSo::strValue('HERO_PINNED_MOVIE', 'AUTO')));
        $nowShowingForHero = $allMovies->where('trang_thai', 'Đang chiếu')->values();
        $heroPool = $nowShowingForHero->isNotEmpty()
            ? $nowShowingForHero
            : $allMovies->where('trang_thai', '!=', 'Ngừng chiếu')->values();
        if ($pinnedHeroCode !== '' && $pinnedHeroCode !== 'AUTO') {
            $pinned = $heroPool->first(fn ($m) => strtoupper((string) $m->ma_phim) === $pinnedHeroCode)
                ?? $allMovies->first(fn ($m) => strtoupper((string) $m->ma_phim) === $pinnedHeroCode);
            if ($pinned) {
                $heroPool = collect([$pinned])
                    ->concat($heroPool->reject(fn ($m) => strtoupper((string) $m->ma_phim) === $pinnedHeroCode))
                    ->values();
            }
        }
        $heroMovies = $heroPool->take($maxHeroSlides)->values();

        $filteredMovies = $allMovies->filter(function ($m) use ($statusFilter, $search, $formatFilter, $genreFilter) {
            if ($m->trang_thai !== $statusFilter) {
                return false;
            }
            if ($search !== '') {
                $needle = mb_strtolower(trim($search));
                $hay = mb_strtolower($m->ten_phim.' '.($m->dien_vien ?? '').' '.($m->dao_dien ?? '').' '.$m->the_loai.' '.($m->ngon_ngu ?? ''));
                if (! str_contains($hay, $needle)) {
                    return false;
                }
            }
            if ($formatFilter !== 'ALL') {
                $fmts = implode(' ', $m->dinh_dang_ho_tro ?? []);
                if (! str_contains($fmts, $formatFilter)) {
                    return false;
                }
            }
            if ($genreFilter !== 'ALL' && ! str_contains(mb_strtolower($m->the_loai), mb_strtolower($genreFilter))) {
                return false;
            }

            return true;
        })->values();

        $allShowtimes = $this->showtimeRepo->allWithRelations();
        $cinemaDateShowtimes = $this->showtimeRepo->filterShowtimes(
            $selectedCinema,
            $selectedDate,
            null,
            $formatFilter
        );

        // Đếm số suất còn mở bán theo từng phim (PH01: chỉ hiện nút mua khi có suất mở bán)
        $bookableByMovie = [];
        foreach ($allMovies as $mv) {
            $bookableByMovie[$mv->ma_phim] = $allShowtimes
                ->where('ma_phim', $mv->ma_phim)
                ->filter(fn ($st) => $st->isBookable())
                ->count();
        }

        $upcomingMovies = $allMovies->where('trang_thai', 'Sắp chiếu')->values();
        $dynamicGenres = $allMovies->where('trang_thai', '!=', 'Ngừng chiếu')
            ->pluck('the_loai')
            ->filter()
            ->flatMap(fn (string $g) => array_map('trim', explode(',', $g)))
            ->filter()
            ->merge(['Tâm lý', 'Hoạt hình', 'Khoa học viễn tưởng'])
            ->unique()
            ->values();

        return view('customer.explore', [
            'heroMovies' => $heroMovies,
            'filteredMovies' => $filteredMovies,
            'upcomingMovies' => $upcomingMovies,
            'showtimes' => $cinemaDateShowtimes,
            'allShowtimes' => $allShowtimes,
            'bookableByMovie' => $bookableByMovie,
            'dateOptions' => $dateOptions,
            'dynamicGenres' => $dynamicGenres,
            'tab' => $tab,
            'search' => $search,
            'formatFilter' => $formatFilter,
            'genreFilter' => $genreFilter,
            'selectedDate' => $selectedDate,
            'selectedCinema' => $selectedCinema,
            'navActive' => 'explore',
        ]);
    }

    public function schedule(Request $request): View
    {
        $allCinemas = RapChieu::orderBy('ma_rap')->get();
        $cities = $allCinemas->pluck('thanh_pho')->unique()->values()->all();

        $cityFilter = $request->has('city') ? trim((string) $request->input('city')) : 'ALL';
        if ($cityFilter === '') {
            $cityFilter = 'ALL';
        }
        $cinemaSearch = trim((string) $request->input('cinema_q', ''));

        $filteredCinemas = $allCinemas->filter(function (RapChieu $rap) use ($cityFilter, $cinemaSearch) {
            if ($cityFilter !== 'ALL' && $rap->thanh_pho !== $cityFilter) {
                return false;
            }
            if ($cinemaSearch !== '') {
                $needle = mb_strtolower($cinemaSearch);
                $haystack = mb_strtolower($rap->ten_rap.' '.$rap->dia_chi.' '.$rap->thanh_pho);
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        })->values();

        $requestedCinema = trim((string) $request->input('cinema', ''));
        $compareAllCinemas = ($requestedCinema === 'ALL');

        if ($compareAllCinemas) {
            $selectedCinema = 'ALL';
        } elseif ($filteredCinemas->isEmpty()) {
            $selectedCinema = null;
        } elseif ($requestedCinema !== '' && $filteredCinemas->contains('ten_rap', $requestedCinema)) {
            $selectedCinema = $requestedCinema;
            session(['selected_cinema' => $selectedCinema]);
        } else {
            $sessionCinema = (string) session('selected_cinema', 'CGV Hùng Vương Plaza');
            $selectedCinema = $filteredCinemas->contains('ten_rap', $sessionCinema)
                ? $sessionCinema
                : $filteredCinemas->first()->ten_rap;
            session(['selected_cinema' => $selectedCinema]);
        }

        if ($cityFilter !== 'ALL' && in_array($cityFilter, $cities, true)) {
            session(['selected_city' => $cityFilter]);
        }

        $dateOptions = $this->showtimeRepo->discoveryDateOptions(7);
        $defaultDate = $dateOptions[0]['key'];
        $selectedDate = $this->showtimeRepo->normalizeDateYmd((string) $request->input('date', $defaultDate)) ?? $defaultDate;
        $formatFilter = (string) $request->input('format', 'ALL');
        $movieFilter = (string) $request->input('movie', 'ALL');

        $allMovies = $this->phimRepo->allOrdered()->where('trang_thai', 'Đang chiếu')->values();

        // Đếm số suất mở bán theo từng rạp trong ngày đã chọn (RP01)
        $openOnDateAllCinemas = $this->showtimeRepo
            ->filterShowtimes(null, $selectedDate, null, 'ALL')
            ->filter(fn (SuatChieu $st) => $st->isBookable())
            ->values();

        $openCountByCinema = [];
        foreach ($allCinemas as $rap) {
            $openCountByCinema[$rap->ma_rap] = $openOnDateAllCinemas
                ->filter(fn (SuatChieu $st) => $st->phongChieu?->ma_rap === $rap->ma_rap)
                ->count();
        }

        // Lọc các suất mở bán cho rạp đang chọn hoặc so sánh tất cả rạp khớp bộ lọc (RP01, RP02)
        $allowedRapIds = $compareAllCinemas
            ? $filteredCinemas->pluck('ma_rap')->all()
            : ($selectedCinema ? [$filteredCinemas->firstWhere('ten_rap', $selectedCinema)?->ma_rap] : []);
        $allowedRapIds = array_values(array_filter($allowedRapIds));

        $openMatchingShowtimes = empty($allowedRapIds)
            ? collect()
            : $this->showtimeRepo->filterShowtimes(
                null,
                $selectedDate,
                $movieFilter !== 'ALL' ? $movieFilter : null,
                $formatFilter
            )->filter(fn (SuatChieu $st) => $st->isBookable() && in_array($st->phongChieu?->ma_rap, $allowedRapIds, true))
                ->values();

        // Nhóm giờ chiếu theo rạp -> phim -> định dạng (2D / 3D / IMAX / 4DX) cho RP02
        $groupedByCinema = $openMatchingShowtimes
            ->groupBy(fn (SuatChieu $st) => $st->phongChieu?->rapChieu?->ten_rap ?? 'CGV Cinemas')
            ->map(function ($cinemaShows) {
                return [
                    'cinema' => $cinemaShows->first()?->phongChieu?->rapChieu,
                    'movies' => $cinemaShows->groupBy('ma_phim')->map(function ($movieShows) {
                        return [
                            'movie' => $movieShows->first()?->phim,
                            'formats' => $movieShows->groupBy(fn (SuatChieu $st) => $st->baseFormatLabel()),
                        ];
                    }),
                ];
            });

        $selectedCinemaObj = ($selectedCinema && $selectedCinema !== 'ALL')
            ? $allCinemas->firstWhere('ten_rap', $selectedCinema)
            : null;

        return view('customer.schedule', [
            'moviesList' => $allMovies,
            'citiesList' => $cities,
            'cityFilter' => $cityFilter,
            'cinemaSearch' => $cinemaSearch,
            'filteredCinemas' => $filteredCinemas,
            'compareAllCinemas' => $compareAllCinemas,
            'openCountByCinema' => $openCountByCinema,
            'groupedByCinema' => $groupedByCinema,
            'selectedCinemaObj' => $selectedCinemaObj,
            'dateOptions' => $dateOptions,
            'selectedCinema' => $selectedCinema ?? '',
            'selectedDate' => $selectedDate,
            'formatFilter' => $formatFilter,
            'movieFilter' => $movieFilter,
            'navActive' => 'schedule',
        ]);
    }

    public function movieDetail(Request $request, string $id): View|JsonResponse
    {
        $movie = $this->phimRepo->findOrFail($id);
        $dateOptions = $this->showtimeRepo->discoveryDateOptions(7);
        $todayYmd = $dateOptions[0]['key'];
        $lastStripDate = $dateOptions[count($dateOptions) - 1]['key'];

        $savedCtx = session('movie_schedule_context', []);
        $sameMovieCtx = is_array($savedCtx) && ($savedCtx['movie_id'] ?? '') === $movie->ma_phim ? $savedCtx : null;

        $selectedCinema = (string) ($request->filled('cinema')
            ? $request->input('cinema')
            : ($sameMovieCtx['cinema'] ?? session('selected_cinema', 'CGV Hùng Vương Plaza')));
        if ($request->filled('cinema') && $selectedCinema !== 'ALL') {
            session(['selected_cinema' => $selectedCinema]);
        }

        $formatFilter = (string) ($request->filled('format')
            ? $request->input('format')
            : ($sameMovieCtx['format'] ?? 'ALL'));

        $dateNotice = null;
        if ($request->filled('date')) {
            $parsedDate = $this->showtimeRepo->normalizeDateYmd((string) $request->input('date'));
            if ($parsedDate && $parsedDate < $todayYmd) {
                $selectedDate = $todayYmd;
                $dateNotice = 'Ngày chiếu bạn chọn trước đó đã qua. Hệ thống đã chuyển lịch về Hôm nay.';
            } else {
                $selectedDate = $parsedDate ?? $todayYmd;
            }
        } elseif ($sameMovieCtx && ! empty($sameMovieCtx['date'])) {
            $savedDate = (string) $sameMovieCtx['date'];
            if ($savedDate < $todayYmd) {
                $selectedDate = $todayYmd;
                $savedFormatted = Carbon::parse($savedDate, 'Asia/Ho_Chi_Minh')->format('d/m/Y');
                $dateNotice = "Ngày chiếu đã chọn trước đó ({$savedFormatted}) đã qua. Hệ thống đã đưa lịch về Hôm nay.";
            } else {
                $selectedDate = $savedDate;
            }
        } else {
            $selectedDate = $todayYmd;
        }

        session(['movie_schedule_context' => [
            'movie_id' => $movie->ma_phim,
            'cinema' => $selectedCinema,
            'date' => $selectedDate,
            'format' => $formatFilter,
        ]]);

        $movieShowtimes = $this->showtimeRepo->filterShowtimes(
            $selectedCinema,
            $selectedDate,
            $movie->ma_phim,
            $formatFilter
        );

        // Tính ngày/rạp khác có suất mở bán của phim để gợi ý khi ngày đang chọn trống (NG03, NG06)
        $allMovieShowtimes = $this->showtimeRepo->allWithRelations()
            ->where('ma_phim', $movie->ma_phim)
            ->values();
        $openMovieShowtimes = $allMovieShowtimes->filter(fn ($st) => $st->isBookable())->values();

        $openCountByDateAtCinema = [];
        foreach ($dateOptions as $opt) {
            $openCountByDateAtCinema[$opt['key']] = $openMovieShowtimes
                ->filter(fn ($st) => $st->ngay_chieu->format('Y-m-d') === $opt['key']
                    && ($selectedCinema === 'ALL' || $st->phongChieu?->rapChieu?->ten_rap === $selectedCinema))
                ->count();
        }

        $hasAnyBookableOnSelectedDate = $movieShowtimes->filter(fn ($st) => $st->isBookable())->isNotEmpty();
        $nearestOpenDate = ($movieShowtimes->isEmpty() || ! $hasAnyBookableOnSelectedDate)
            ? $this->showtimeRepo->findNearestOpenDateForMovieAtCinema($movie->ma_phim, $selectedCinema, $selectedDate, $formatFilter)
            : null;

        $beyondSevenDaysDates = $openMovieShowtimes
            ->filter(fn ($st) => $st->ngay_chieu->format('Y-m-d') > $lastStripDate
                && ($selectedCinema === 'ALL' || $st->phongChieu?->rapChieu?->ten_rap === $selectedCinema))
            ->map(fn ($st) => $st->ngay_chieu->format('Y-m-d'))
            ->unique()
            ->sort()
            ->values()
            ->map(fn (string $d) => [
                'key' => $d,
                'label' => Carbon::parse($d, 'Asia/Ho_Chi_Minh')->format('d/m/Y'),
            ])
            ->all();

        $exploreFilters = array_filter(session('explore_filters', []), fn ($v) => $v !== null && $v !== '' && $v !== 'ALL');
        $backExploreUrl = route('home', $exploreFilters);

        $viewData = [
            'movie' => $movie,
            'movieShowtimes' => $movieShowtimes,
            'openMovieShowtimesCount' => $openMovieShowtimes->count(),
            'openCountByDateAtCinema' => $openCountByDateAtCinema,
            'nearestOpenDate' => $nearestOpenDate,
            'beyondSevenDaysDates' => $beyondSevenDaysDates,
            'isOutsideSevenDays' => $selectedDate > $lastStripDate,
            'dateNotice' => $dateNotice,
            'todayYmd' => $todayYmd,
            'dateOptions' => $dateOptions,
            'formatFilter' => $formatFilter,
            'selectedDate' => $selectedDate,
            'selectedCinema' => $selectedCinema,
            'backExploreUrl' => $backExploreUrl,
            'navActive' => $request->boolean('schedule') ? 'schedule' : 'explore',
        ];

        if ($request->expectsJson() || $request->boolean('partial')) {
            $weekdays = [0 => 'CN', 1 => 'Th 2', 2 => 'Th 3', 3 => 'Th 4', 4 => 'Th 5', 5 => 'Th 6', 6 => 'Th 7'];
            $selCarbon = Carbon::parse($selectedDate, 'Asia/Ho_Chi_Minh');

            return response()->json([
                'ok' => true,
                'selectedDate' => $selectedDate,
                'selectedCinema' => $selectedCinema,
                'formatFilter' => $formatFilter,
                'dateNotice' => $dateNotice,
                'isOutsideSevenDays' => $viewData['isOutsideSevenDays'],
                'selectedDateShort' => $selCarbon->format('d/m'),
                'selectedDateWeekday' => $weekdays[$selCarbon->dayOfWeek] ?? '',
                'html' => view('customer.partials.movie-showtimes-list', $viewData)->render(),
            ]);
        }

        return view('customer.movie-detail', $viewData);
    }

    private function holdToken(): string
    {
        $tok = (string) session('booking_hold_token', '');
        if ($tok === '') {
            $tok = Str::random(32);
            session(['booking_hold_token' => $tok]);
        }

        return $tok;
    }

    public function seats(Request $request, string $showtimeId): View|RedirectResponse
    {
        $this->bookingService->releaseExpiredHolds($showtimeId);
        $showtime = $this->showtimeRepo->findDetailed($showtimeId);
        $cinemaName = $showtime->phongChieu?->rapChieu?->ten_rap ?? session('selected_cinema', 'CGV Hùng Vương Plaza');
        $showtimeDateYmd = $showtime->ngay_chieu->format('Y-m-d');
        $savedFormat = session('movie_schedule_context.movie_id') === $showtime->ma_phim
            ? (string) session('movie_schedule_context.format', 'ALL')
            : 'ALL';

        if ($reason = $showtime->bookingBlockReason()) {
            if (session('booking_draft.showtimeId') === $showtime->ma_suat) {
                session()->forget(['booking_draft', 'active_hold_order_id']);
            }

            return redirect()->route('movie.detail', [
                'id' => $showtime->ma_phim,
                'date' => $showtimeDateYmd,
                'cinema' => $cinemaName,
                'format' => $savedFormat,
            ])->with('toast_error', $reason);
        }

        $holdExpiredNotice = null;
        $sessionHoldId = (string) session('active_hold_order_id', '');
        if ($sessionHoldId !== '') {
            $maybeExpired = DonHang::find($sessionHoldId);
            if ($maybeExpired && $maybeExpired->ma_suat === $showtime->ma_suat && $maybeExpired->trang_thai === 'Hết hạn') {
                session()->forget('active_hold_order_id');
                $holdExpiredNotice = 'Đã hết thời gian giữ ghế. Các ghế trước đó đã được mở bán lại, vui lòng chọn lại ghế.';
            }
        }

        $activeHold = $this->bookingService->findActiveHold(
            session('active_hold_order_id'),
            $showtime->ma_suat,
            session('auth_customer_id'),
            $this->holdToken()
        );
        if ($activeHold) {
            session(['active_hold_order_id' => $activeHold->ma_don]);
        }

        session([
            'selected_cinema' => $cinemaName,
            'movie_schedule_context' => [
                'movie_id' => $showtime->ma_phim,
                'cinema' => $cinemaName,
                'date' => $showtimeDateYmd,
                'format' => $savedFormat,
            ],
        ]);

        $combos = $this->pricingRepo->allCombos()->where('trang_thai', 'Đang bán')->values();
        $vouchers = $this->pricingRepo->filterVouchers(null, null, null, true);
        $tickets = $this->orderRepo->ticketsForShowtime($showtime->ma_suat);
        $customer = $this->customerRepo->findCustomerWithCard(session('auth_customer_id'));

        $seatInventory = [];
        $heldBySelfCodes = [];
        foreach ($tickets as $ve) {
            if ($ve->ghe) {
                $code = $ve->ghe->hang_ghe.$ve->ghe->so_thu_tu;
                $isRoomMaint = $ve->ghe->trang_thai === 'Bảo trì' || in_array($ve->trang_thai, ['Bảo trì', 'Đã hủy'], true);
                $isHeldBySelf = $activeHold && $ve->trang_thai === 'Đang giữ' && $ve->ma_don === $activeHold->ma_don;
                if ($isHeldBySelf) {
                    $heldBySelfCodes[] = $code;
                }

                $seatInventory[$code] = [
                    'type' => $ve->ghe->loai_ghe,
                    'status' => $isRoomMaint ? 'Bảo trì' : ($isHeldBySelf ? 'Trống' : $ve->trang_thai),
                    'rawStatus' => $ve->trang_thai,
                    'roomMaintenance' => $isRoomMaint,
                    'heldBySelf' => $isHeldBySelf,
                ];
            }
        }

        $seatTierPrices = [
            'Thường' => $this->pricingRepo->resolveSeatPriceForShowtime('Thường', $showtime),
            'VIP' => $this->pricingRepo->resolveSeatPriceForShowtime('VIP', $showtime),
            'Sweetbox' => $this->pricingRepo->resolveSeatPriceForShowtime('Sweetbox', $showtime),
        ];

        $draft = session('booking_draft') ?: $this->defaultBookingDraft($showtime->ma_suat);

        if ($holdExpiredNotice) {
            $draft['selectedSeats'] = [];
            unset($draft['holdOrderId']);
            $draft['showtimeId'] = $showtime->ma_suat;
            session(['booking_draft' => $draft]);
        } elseif ($activeHold && $activeHold->ma_suat === $showtime->ma_suat) {
            $draft['showtimeId'] = $showtime->ma_suat;
            $draft['holdOrderId'] = $activeHold->ma_don;
            if (! $request->old() && empty($draft['selectedSeats']) && count($heldBySelfCodes) > 0) {
                $draft['selectedSeats'] = $heldBySelfCodes;
            }
            $draft['selectedSeats'] = array_values(array_filter(
                $draft['selectedSeats'] ?: $heldBySelfCodes,
                fn (string $c) => ($seatInventory[$c]['status'] ?? '') === 'Trống'
            ));
            session(['booking_draft' => $draft]);
        } elseif (session('conflict_seats')) {
            // Loại bỏ các ghế không còn khả dụng khỏi draft để người dùng chọn lại ngay
            $draft['showtimeId'] = $showtime->ma_suat;
            $draft['selectedSeats'] = array_values(array_filter(
                $draft['selectedSeats'] ?? [],
                fn (string $c) => ($seatInventory[$c]['status'] ?? '') === 'Trống'
            ));
            session(['booking_draft' => $draft]);
        } else {
            // Mới vào phần chọn ghế (chưa giữ đơn): không tự chọn sẵn ghế, combo hay mã giảm giá
            $draft = $this->defaultBookingDraft($showtime->ma_suat);
            $promoVoucher = strtoupper(trim((string) session()->pull('applied_promo_voucher', '')));
            if ($promoVoucher !== '') {
                $vObj = $this->pricingRepo->findVoucher($promoVoucher);
                if ($vObj && $vObj->checkEligibility($customer)['ok']) {
                    $draft['voucherCode'] = $vObj->ma_voucher;
                }
            }
            session(['booking_draft' => $draft]);
        }

        $summary = $this->bookingService->calculateSummary(
            $showtime,
            $draft['selectedSeats'],
            $draft['comboQuantities'] ?? [],
            $draft['voucherCode'] ?? '',
            (bool) ($draft['redeemPoints'] ?? false),
            $customer
        );

        $holdMinutes = ThamSo::intValue('THOI_GIAN_GIU_GHE', 10);
        $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
        $remainingSeconds = ($activeHold && $activeHold->han_giu_cho)
            ? max(0, $nowVn->diffInSeconds($activeHold->han_giu_cho, false))
            : $holdMinutes * 60;

        return view('customer.seats', [
            'showtime' => $showtime,
            'combos' => $combos,
            'vouchers' => $vouchers,
            'savedVouchers' => $this->pricingRepo->savedVouchersForCustomer($customer),
            'seatInventory' => $seatInventory,
            'seatTierPrices' => $seatTierPrices,
            'draft' => $draft,
            'summary' => $summary,
            'activeHold' => $activeHold,
            'hasActiveHold' => $activeHold !== null,
            'holdExpiresAtIso' => $activeHold?->han_giu_cho?->copy()->timezone('Asia/Ho_Chi_Minh')->toIso8601String(),
            'remainingSeconds' => $remainingSeconds,
            'holdExpiredNotice' => $holdExpiredNotice,
            'maxSeats' => ThamSo::intValue('SO_GHE_TOI_DA', 8),
            'backToMovieUrl' => route('movie.detail', [
                'id' => $showtime->ma_phim,
                'cinema' => $cinemaName,
                'date' => $showtimeDateYmd,
                'format' => $savedFormat,
            ]),
            'navActive' => 'schedule',
        ]);
    }

    public function saveDraft(Request $request): JsonResponse|RedirectResponse
    {
        $draft = session('booking_draft') ?: $this->defaultBookingDraft((string) $request->input('showtime_id', 'SC-101'));

        if ($request->filled('showtime_id')) {
            $draft['showtimeId'] = $request->input('showtime_id');
        }
        if ($request->has('seats')) {
            $rawSeats = $request->input('seats');
            $draft['selectedSeats'] = is_array($rawSeats)
                ? array_values(array_filter(array_map('strtoupper', $rawSeats)))
                : array_values(array_filter(array_map('strtoupper', explode(',', (string) $rawSeats))));
        }
        if ($request->has('combo_quantities')) {
            $draft['comboQuantities'] = $request->input('combo_quantities');
        }
        if ($request->has('voucher_code')) {
            $draft['voucherCode'] = strtoupper(trim((string) $request->input('voucher_code')));
        }
        if ($request->has('redeem_points')) {
            $draft['redeemPoints'] = $request->boolean('redeem_points');
        }
        if ($request->has('payment_method')) {
            $draft['paymentMethod'] = (string) $request->input('payment_method');
        }

        session(['booking_draft' => $draft]);

        $showtime = $this->showtimeRepo->findDetailed((string) $draft['showtimeId']);
        if ($reason = $showtime->bookingBlockReason()) {
            session()->forget(['booking_draft', 'active_hold_order_id']);
            $redirectUrl = route('movie.detail', [
                'id' => $showtime->ma_phim,
                'date' => $showtime->ngay_chieu->format('Y-m-d'),
                'cinema' => $showtime->phongChieu?->rapChieu?->ten_rap,
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'closed' => true,
                    'message' => $reason,
                    'redirectUrl' => $redirectUrl,
                ], 422);
            }

            return redirect($redirectUrl)->with('toast_error', $reason);
        }

        $activeHold = $this->bookingService->findActiveHold(
            session('active_hold_order_id') ?: ($draft['holdOrderId'] ?? null),
            $showtime->ma_suat,
            session('auth_customer_id'),
            $this->holdToken()
        );
        if ($activeHold) {
            $draft['holdOrderId'] = $activeHold->ma_don;
            if (! $request->has('seats') && empty($draft['selectedSeats'])) {
                $heldCodes = Ve::with('ghe')
                    ->where('ma_suat', $showtime->ma_suat)
                    ->where('ma_don', $activeHold->ma_don)
                    ->where('trang_thai', 'Đang giữ')
                    ->get()
                    ->map(fn ($v) => $v->ghe ? $v->ghe->hang_ghe.$v->ghe->so_thu_tu : null)
                    ->filter()
                    ->values()
                    ->all();
                if (count($heldCodes) > 0) {
                    $draft['selectedSeats'] = $heldCodes;
                }
            }
            session([
                'active_hold_order_id' => $activeHold->ma_don,
                'booking_draft' => $draft,
            ]);
        }

        if ($request->expectsJson()) {
            $customer = $this->customerRepo->findCustomerWithCard(session('auth_customer_id'));
            $summary = $this->bookingService->calculateSummary(
                $showtime,
                $draft['selectedSeats'],
                $draft['comboQuantities'] ?? [],
                $draft['voucherCode'] ?? '',
                (bool) ($draft['redeemPoints'] ?? false),
                $customer
            );

            if ($activeHold && ($request->has('voucher_code') || $request->has('redeem_points') || $request->has('payment_method') || $request->has('combo_quantities'))) {
                $activeHold->update([
                    'ma_voucher' => $summary['appliedVoucher']?->ma_voucher,
                    'tong_tien_ve' => $summary['ticketSubtotal'],
                    'tong_tien_combo' => $summary['comboSubtotal'],
                    'tien_giam_gia' => $summary['discount'],
                    'tong_thanh_toan' => $summary['totalPayable'],
                    'phuong_thuc' => $draft['paymentMethod'] ?? $activeHold->phuong_thuc ?? 'VietQR / Ngân hàng (payOS)',
                    'combo_tom_tat' => $summary['comboSummary'],
                    'so_luong_combo' => $summary['comboCount'],
                ]);
                if ($request->has('combo_quantities')) {
                    ChiTietCombo::where('ma_don', $activeHold->ma_don)->delete();
                    foreach ($summary['comboLines'] as $line) {
                        ChiTietCombo::create([
                            'ma_don' => $activeHold->ma_don,
                            'ma_combo' => $line['ma_combo'],
                            'so_luong' => $line['so_luong'],
                            'don_gia' => $line['don_gia'],
                            'thanh_tien' => $line['thanh_tien'],
                        ]);
                    }
                }
            }

            $payos = null;
            if ($request->boolean('refresh_payos') && ($draft['paymentMethod'] ?? '') !== 'ATM / Visa / Mastercard') {
                $payos = $this->payosService->getOrCreateForBookingDraft(
                    $showtime->ma_suat,
                    $draft,
                    $summary,
                    session('auth_customer_id'),
                    false,
                    ['timeout' => 15, 'retries' => 1]
                );
            }

            return response()->json([
                'ok' => true,
                'draft' => $draft,
                'summary' => $summary,
                'payos' => $payos,
            ]);
        }

        if ($request->boolean('from_promotions') && ($draft['voucherCode'] ?? '') !== '') {
            $customer = $this->customerRepo->findCustomerWithCard(session('auth_customer_id'));
            $vObj = $this->pricingRepo->findVoucher((string) $draft['voucherCode']);
            if ($vObj) {
                $elig = $vObj->checkEligibility($customer);
                if (! $elig['ok']) {
                    $draft['voucherCode'] = '';
                    session(['booking_draft' => $draft]);

                    return back()->with('toast_error', $elig['message']);
                }
                session()->flash('applied_promo_voucher', $vObj->ma_voucher);
            }
        }

        return redirect()->route('booking.seats', $draft['showtimeId']);
    }

    /**
     * Tạo hoặc cập nhật đơn chờ giữ ghế tại máy chủ khi khách bấm Tiếp tục (GH02, GH03, GH06).
     */
    public function holdSeats(Request $request, string $showtimeId): JsonResponse|RedirectResponse
    {
        $draft = session('booking_draft') ?: $this->defaultBookingDraft($showtimeId);

        $seats = $request->has('seats')
            ? (is_array($request->input('seats'))
                ? $request->input('seats')
                : array_filter(explode(',', (string) $request->input('seats'))))
            : ($draft['selectedSeats'] ?? []);
        $combos = $request->has('combo_quantities')
            ? (array) $request->input('combo_quantities')
            : ($draft['comboQuantities'] ?? []);
        $voucherCode = $request->has('voucher_code')
            ? strtoupper(trim((string) $request->input('voucher_code')))
            : ($draft['voucherCode'] ?? '');
        $redeemPoints = $request->has('redeem_points')
            ? $request->boolean('redeem_points')
            : (bool) ($draft['redeemPoints'] ?? false);
        $paymentMethod = $request->has('payment_method')
            ? (string) $request->input('payment_method')
            : ($draft['paymentMethod'] ?? 'VietQR / Ngân hàng (payOS)');

        try {
            $res = $this->bookingService->holdOrUpdateOrder([
                'ma_suat' => $showtimeId,
                'ma_kh' => session('auth_customer_id'),
                'hold_token' => $this->holdToken(),
                'hold_order_id' => session('active_hold_order_id'),
                'seats' => $seats,
                'combo_quantities' => $combos,
                'voucher_code' => $voucherCode,
                'redeem_points' => $redeemPoints,
                'payment_method' => $paymentMethod,
            ]);

            $holdOrder = $res['order'];
            $summary = $res['summary'];
            $nextDraft = [
                'showtimeId' => $showtimeId,
                'holdOrderId' => $holdOrder->ma_don,
                'selectedSeats' => $summary['seats'],
                'comboQuantities' => $combos,
                'voucherCode' => $voucherCode,
                'redeemPoints' => $redeemPoints,
                'paymentMethod' => $paymentMethod,
            ];
            session([
                'active_hold_order_id' => $holdOrder->ma_don,
                'booking_draft' => $nextDraft,
            ]);

            $paymentUrl = route('booking.payment', $showtimeId);
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'orderCode' => $holdOrder->ma_don,
                    'expiresAt' => $res['expiresAt']->toIso8601String(),
                    'remainingSeconds' => $res['remainingSeconds'],
                    'summary' => $summary,
                    'redirectUrl' => $paymentUrl,
                ]);
            }

            return redirect($paymentUrl);
        } catch (SeatConflictException $e) {
            $cleanSeats = array_values(array_diff(
                array_map('strtoupper', (array) $seats),
                $e->conflictSeats
            ));
            $draft['showtimeId'] = $showtimeId;
            $draft['selectedSeats'] = $cleanSeats;
            session(['booking_draft' => $draft]);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'conflict' => true,
                    'conflictSeats' => $e->conflictSeats,
                    'remainingSeats' => $cleanSeats,
                    'message' => $e->getMessage(),
                ], 409);
            }

            return redirect()->route('booking.seats', $showtimeId)
                ->with('toast_error', $e->getMessage())
                ->with('conflict_seats', $e->conflictSeats);
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return redirect()->route('booking.seats', $showtimeId)->with('toast_error', $e->getMessage());
        }
    }

    public function releaseHold(Request $request, string $showtimeId): JsonResponse|RedirectResponse
    {
        $holdOrderId = (string) session('active_hold_order_id', '');
        if ($holdOrderId !== '') {
            $this->bookingService->releaseHoldOrder($holdOrderId, session('auth_customer_id'));
        }
        session()->forget(['active_hold_order_id', 'booking_draft', 'payos_pending_order']);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'redirectUrl' => route('booking.seats', $showtimeId),
            ]);
        }

        return redirect()->route('booking.seats', $showtimeId)
            ->with('toast_info', 'Đã hủy lượt giữ ghế và mở bán lại các ghế vừa chọn.');
    }

    public function payment(string $showtimeId): View|RedirectResponse
    {
        $this->bookingService->releaseExpiredHolds($showtimeId);
        $showtime = $this->showtimeRepo->findDetailed($showtimeId);
        if ($reason = $showtime->bookingBlockReason()) {
            if (session('booking_draft.showtimeId') === $showtime->ma_suat) {
                session()->forget(['booking_draft', 'active_hold_order_id']);
            }

            return redirect()->route('movie.detail', [
                'id' => $showtime->ma_phim,
                'date' => $showtime->ngay_chieu->format('Y-m-d'),
                'cinema' => $showtime->phongChieu?->rapChieu?->ten_rap,
            ])->with('toast_error', $reason);
        }

        // Kiểm tra nếu đơn giữ trước đó vừa hết hạn -> báo người dùng & mở lại ghế để chọn lại (GH03)
        $sessionHoldId = (string) session('active_hold_order_id', '');
        if ($sessionHoldId !== '') {
            $prevHold = DonHang::find($sessionHoldId);
            if ($prevHold && $prevHold->ma_suat === $showtime->ma_suat && $prevHold->trang_thai === 'Hết hạn') {
                session()->forget('active_hold_order_id');
                $draft = session('booking_draft', []);
                $draft['selectedSeats'] = [];
                unset($draft['holdOrderId']);
                session(['booking_draft' => $draft]);

                return redirect()->route('booking.seats', $showtime->ma_suat)
                    ->with('toast_error', 'Đã hết thời gian giữ ghế. Các ghế đã được mở bán lại, vui lòng chọn lại ghế.');
            }
        }

        $combos = $this->pricingRepo->allCombos()->where('trang_thai', 'Đang bán')->values();
        $vouchers = $this->pricingRepo->filterVouchers(null, null, null, true);
        $customer = $this->customerRepo->findCustomerWithCard(session('auth_customer_id'));
        $seatInventory = $this->bookingService->buildSeatInventory($showtime);

        $activeHold = $this->bookingService->findActiveHold(
            session('active_hold_order_id'),
            $showtime->ma_suat,
            session('auth_customer_id'),
            $this->holdToken()
        );

        $draft = session('booking_draft') ?: $this->defaultBookingDraft($showtime->ma_suat);

        if ($activeHold) {
            $heldSeats = Ve::with('ghe')
                ->where('ma_suat', $showtime->ma_suat)
                ->where('ma_don', $activeHold->ma_don)
                ->where('trang_thai', 'Đang giữ')
                ->get()
                ->map(fn ($v) => $v->ghe ? $v->ghe->hang_ghe.$v->ghe->so_thu_tu : null)
                ->filter()
                ->values()
                ->all();
            if (count($heldSeats) > 0) {
                $draft['selectedSeats'] = $heldSeats;
            }
            $draft['holdOrderId'] = $activeHold->ma_don;
        } else {
            $validSelected = array_values(array_filter(
                $draft['selectedSeats'] ?? [],
                fn (string $code) => ($seatInventory[$code]['status'] ?? '') === 'Trống'
                    && empty($seatInventory[$code]['roomMaintenance'])
            ));
            if (($draft['showtimeId'] ?? '') !== $showtime->ma_suat || empty($validSelected)) {
                $draft['selectedSeats'] = $this->bookingService->pickDefaultAvailableSeats($seatInventory);
            } else {
                $draft['selectedSeats'] = $validSelected;
            }
        }
        $draft['showtimeId'] = $showtime->ma_suat;

        if (! $activeHold) {
            if (empty($draft['selectedSeats'])) {
                return redirect()->route('booking.seats', $showtime->ma_suat)
                    ->with('toast_warning', 'Vui lòng chọn ít nhất 1 ghế trước khi xác nhận thanh toán.');
            }
            try {
                $holdRes = $this->bookingService->holdOrUpdateOrder([
                    'ma_suat' => $showtime->ma_suat,
                    'ma_kh' => session('auth_customer_id'),
                    'hold_token' => $this->holdToken(),
                    'seats' => $draft['selectedSeats'],
                    'combo_quantities' => $draft['comboQuantities'] ?? [],
                    'voucher_code' => $draft['voucherCode'] ?? '',
                    'redeem_points' => (bool) ($draft['redeemPoints'] ?? false),
                    'payment_method' => $draft['paymentMethod'] ?? 'VietQR / Ngân hàng (payOS)',
                ]);
                $activeHold = $holdRes['order'];
            } catch (Throwable $e) {
                return redirect()->route('booking.seats', $showtime->ma_suat)->with('toast_error', $e->getMessage());
            }
        }

        $draft['holdOrderId'] = $activeHold->ma_don;
        session([
            'active_hold_order_id' => $activeHold->ma_don,
            'booking_draft' => $draft,
        ]);

        $summary = $this->bookingService->calculateSummary(
            $showtime,
            $draft['selectedSeats'],
            $draft['comboQuantities'] ?? [],
            $draft['voucherCode'] ?? '',
            (bool) ($draft['redeemPoints'] ?? false),
            $customer
        );

        $payos = ($draft['paymentMethod'] ?? '') !== 'ATM / Visa / Mastercard'
            ? $this->payosService->getOrCreateForBookingDraft(
                $showtime->ma_suat,
                $draft,
                $summary,
                session('auth_customer_id'),
                false,
                ['timeout' => 10, 'retries' => 1]
            )
            : ['ok' => false, 'configured' => $this->payosService->configStatus()['configured']];

        $nowVn = Carbon::now('Asia/Ho_Chi_Minh');
        $maxHoldSeconds = max(60, ThamSo::intValue('THOI_GIAN_GIU_GHE', 10) * 60);
        $remainingSeconds = $activeHold->han_giu_cho
            ? ($nowVn->greaterThanOrEqualTo($activeHold->han_giu_cho)
                ? 0
                : min($maxHoldSeconds, (int) ceil($nowVn->diffInSeconds($activeHold->han_giu_cho, false))))
            : 0;

        return view('customer.payment', [
            'showtime' => $showtime,
            'customer' => $customer,
            'holdOrder' => $activeHold,
            'holdExpiresAtIso' => $activeHold->han_giu_cho?->copy()->timezone('Asia/Ho_Chi_Minh')->toIso8601String(),
            'remainingSeconds' => $remainingSeconds,
            'combos' => $combos,
            'vouchers' => $vouchers,
            'savedVouchers' => $this->pricingRepo->savedVouchersForCustomer($customer),
            'draft' => $draft,
            'summary' => $summary,
            'payos' => $payos,
            'navActive' => 'schedule',
        ]);
    }

    public function completePayment(Request $request, string $showtimeId): RedirectResponse
    {
        if (! ThamSo::boolValue('ONLINE_BOOKING_ENABLED', true)) {
            return back()->with('toast_error', 'Đặt vé trực tuyến đang tạm bảo trì theo cấu hình quản trị. Vui lòng đặt vé trực tiếp tại quầy rạp.');
        }

        $draft = session('booking_draft') ?: $this->defaultBookingDraft($showtimeId);

        try {
            $payosOrderCode = trim((string) $request->input('payos_order_code', ''));
            if ($payosOrderCode !== '' && ! $request->boolean('demo_simulate')) {
                $existing = $this->orderRepo->findOrderByPaymentReference('PAYOS-'.$payosOrderCode);
                if ($existing) {
                    session()->forget(['booking_draft', 'active_hold_order_id', 'payos_pending_order']);

                    if ($existing->needsRefund() || $existing->trang_thai_cong === 'AUTO_REFUNDED') {
                        return redirect()->route('gateway.result', $existing->ma_don)
                            ->with('toast_warning', $existing->isFullyRefunded()
                                ? 'Thanh toán đến sau khi hết hạn giữ ghế. Hệ thống đã tự động hoàn tiền cho đơn '.$existing->ma_don.'.'
                                : 'Thanh toán đến sau khi hết hạn giữ ghế — đơn '.$existing->ma_don.' đã được ghi nhận Cần hoàn tiền.');
                    }

                    return redirect()->route('tickets.index', ['ticket' => $existing->ma_don])
                        ->with('toast_success', 'Thanh toán thành công! Đã xuất vé QR '.$existing->ma_ve_hien_thi.'.')
                        ->with('active_modal', 'payment-success');
                }

                $statusRes = $this->payosService->getPaymentStatus($payosOrderCode);
                if (! ($statusRes['ok'] ?? false)) {
                    return back()->with('toast_warning', ($statusRes['message'] ?? 'Không thể kiểm tra trạng thái payOS lúc này.').' Vui lòng thử lại sau vài giây.');
                }

                $status = strtoupper((string) ($statusRes['data']['status'] ?? 'PENDING'));
                if ($status === 'PAID') {
                    $meta = $this->payosService->extractPaymentMeta($statusRes['data'] ?? []);
                    $don = $this->payosService->finalizePaidOrder($payosOrderCode, $meta);
                    session()->forget(['booking_draft', 'active_hold_order_id', 'payos_pending_order']);

                    if ($don && ($don->needsRefund() || $don->trang_thai_cong === 'AUTO_REFUNDED')) {
                        return redirect()->route('gateway.result', $don->ma_don)
                            ->with('toast_warning', $don->isFullyRefunded()
                                ? 'Thanh toán đến sau khi quá hạn giữ ghế. Hệ thống đã tự động hoàn tiền cho đơn '.$don->ma_don.'.'
                                : 'Thanh toán đến sau khi quá hạn giữ ghế — đơn '.$don->ma_don.' đã được ghi nhận Cần hoàn tiền.');
                    }

                    return redirect()->route('tickets.index', ['ticket' => $don?->ma_don])
                        ->with('toast_success', 'Thanh toán VietQR payOS thành công! Đã xuất vé QR '.$don?->ma_ve_hien_thi.'.')
                        ->with('active_modal', 'payment-success');
                }

                if (in_array($status, ['CANCELLED', 'EXPIRED'], true)) {
                    if ((string) session('payos_pending_order.orderCode') === (string) $payosOrderCode) {
                        session()->forget('payos_pending_order');
                    }

                    return back()->with('toast_warning', "Mã VietQR payOS #{$payosOrderCode} đã hết hạn hoặc bị hủy. Vui lòng bấm \"Tạo lại mã QR\".");
                }

                return back()->with('toast_warning', "Giao dịch payOS #{$payosOrderCode} hiện ở trạng thái {$status}. Vui lòng quét mã VietQR trên app ngân hàng (hoặc bấm Hoàn tất qua cổng thử nghiệm).");
            }

            $seats = $request->filled('seats')
                ? array_filter(explode(',', (string) $request->input('seats')))
                : ($draft['selectedSeats'] ?? []);
            $combos = $request->input('combo_quantities', $draft['comboQuantities'] ?? []);
            $voucherCode = $request->input('voucher_code', $draft['voucherCode'] ?? '');
            $redeemPoints = $request->has('redeem_points') ? $request->boolean('redeem_points') : ($draft['redeemPoints'] ?? false);
            $paymentMethod = (string) $request->input('payment_method', $draft['paymentMethod'] ?? 'MoMo / ZaloPay');

            if ($request->boolean('from_payment_page') && ! $request->boolean('demo_simulate') && $payosOrderCode === '') {
                $showtime = $this->showtimeRepo->findDetailed($showtimeId);
                $customer = $this->customerRepo->findCustomerWithCard(session('auth_customer_id'));
                $summaryCheck = $this->bookingService->calculateSummary($showtime, $seats, $combos, (string) $voucherCode, (bool) $redeemPoints, $customer);
                if ((int) ($summaryCheck['totalPayable'] ?? 0) > 0) {
                    return redirect()->route('booking.payment', $showtimeId)
                        ->with('toast_warning', 'Chưa nhận được mã VietQR hoặc xác nhận thanh toán. Vui lòng bấm "Tạo lại mã QR" hoặc dùng cổng thanh toán thử nghiệm.');
                }
            }

            $don = $this->bookingService->completeOrder([
                'ma_suat' => $showtimeId,
                'ma_kh' => session('auth_customer_id'),
                'hold_order_id' => session('active_hold_order_id') ?: ($draft['holdOrderId'] ?? null),
                'seats' => $seats,
                'combo_quantities' => $combos,
                'voucher_code' => $voucherCode,
                'redeem_points' => $redeemPoints,
                'payment_method' => $paymentMethod,
                'is_pos' => false,
            ]);

            session()->forget(['booking_draft', 'active_hold_order_id', 'payos_pending_order']);

            return redirect()->route('tickets.index', ['ticket' => $don->ma_don])
                ->with('toast_success', 'Thanh toán thành công! Đã xuất vé QR '.$don->ma_ve_hien_thi.'.')
                ->with('active_modal', 'payment-success');
        } catch (Throwable $e) {
            $showtime = SuatChieu::with('phongChieu.rapChieu')->find($showtimeId);
            if ($showtime && ($showtime->isPast() || $showtime->isClosed())) {
                session()->forget(['booking_draft', 'active_hold_order_id']);

                return redirect()->route('movie.detail', [
                    'id' => $showtime->ma_phim,
                    'date' => $showtime->ngay_chieu->format('Y-m-d'),
                    'cinema' => $showtime->phongChieu?->rapChieu?->ten_rap,
                ])->with('toast_error', $e->getMessage());
            }

            if (str_contains(mb_strtolower($e->getMessage()), 'hết thời gian giữ ghế')) {
                session()->forget('active_hold_order_id');
                $draft['selectedSeats'] = [];
                unset($draft['holdOrderId']);
                session(['booking_draft' => $draft]);

                return redirect()->route('booking.seats', $showtimeId)->with('toast_error', $e->getMessage());
            }

            return back()->with('toast_error', $e->getMessage());
        }
    }

    public function tickets(Request $request): View|RedirectResponse
    {
        $customer = $this->customerRepo->findCustomerWithCard(session('auth_customer_id'));
        if (! $customer) {
            return redirect()->route('auth.login');
        }
        $query = $request->input('q');
        $status = $request->input('status', 'ALL');

        $selectedId = (string) $request->input('ticket', '');
        if ($selectedId !== '') {
            $explicitOrder = DonHang::find($selectedId);
            if ($explicitOrder && $explicitOrder->ma_kh !== $customer->ma_kh) {
                abort(403, 'Bạn không có quyền truy cập vé hoặc lịch sử đơn hàng của tài khoản khác.');
            }
        }

        $tickets = $this->orderRepo->ordersForMemberOrAll($customer->ma_kh, $query, $status);
        $paymentTransactions = $this->orderRepo->paymentHistoryForCustomer($customer->ma_kh, $query);
        $activeTicket = ($selectedId !== '' ? $tickets->firstWhere('ma_don', $selectedId) : null) ?? $tickets->first();
        $upcomingTickets = $tickets->filter(fn ($t) => in_array($t->display_status, ['Sắp chiếu', 'Hoàn tiền một phần', 'Chờ thanh toán', 'Chờ xác nhận cổng', 'Cần hoàn tiền'], true))->values();
        $historyTickets = $tickets->filter(fn ($t) => in_array($t->display_status, ['Đã sử dụng', 'Hoàn tiền', 'Đã hoàn vé', 'Đã hủy', 'Hết hạn'], true))->values();
        $selectedQr = trim((string) $request->input('qr', ''));
        $supportReasons = [
            'Hủy vé và hoàn tiền trước giờ chiếu',
            'Bị trừ tiền nhưng chưa nhận được vé',
            'Chưa nhận được email xác nhận vé',
            'Sự cố ghế / phòng chiếu / lịch chiếu',
            'Khác',
        ];

        return view('customer.tickets', [
            'customer' => $customer,
            'card' => $customer->theHoiVien,
            'pointActivities' => $customer->theHoiVien?->lichSuDiems ?? collect(),
            'tickets' => $tickets,
            'paymentTransactions' => $paymentTransactions,
            'upcomingTickets' => $upcomingTickets,
            'historyTickets' => $historyTickets,
            'activeTicket' => $activeTicket,
            'selectedQr' => $selectedQr,
            'supportReasons' => $supportReasons,
            'ticketQuery' => $query ?? '',
            'statusFilter' => $status,
            'minRefundHours' => ThamSo::intValue('GIO_HOAN_TOI_THIEU', 2),
            'navActive' => 'tickets',
        ]);
    }

    public function resendTicketEmail(Request $request, string $maDon): RedirectResponse
    {
        $customerId = (string) session('auth_customer_id', '');
        $order = DonHang::findOrFail($maDon);
        if ($order->ma_kh !== $customerId) {
            abort(403, 'Bạn không có quyền gửi lại email cho đơn hàng khác.');
        }
        if (! $order->hasActiveTicketsStatus()) {
            return back()->with('toast_error', 'Chỉ gửi lại email xác nhận cho đơn đã thanh toán thành công.');
        }

        $validator = Validator::make($request->only('recipient_email'), [
            'recipient_email' => ['nullable', 'email:rfc', 'max:150'],
        ], [
            'recipient_email.email' => 'Email nhận vé không đúng định dạng.',
        ]);
        if ($validator->fails()) {
            return redirect()->route('tickets.index', ['ticket' => $order->ma_don])
                ->withErrors($validator)
                ->with('toast_error', $validator->errors()->first());
        }

        $overrideEmail = trim((string) $request->input('recipient_email', ''));
        if ($overrideEmail !== '' && $overrideEmail !== trim((string) $order->email_nhan_ve)) {
            $order->update(['email_nhan_ve' => $overrideEmail]);
            $order->refresh();
        }

        $res = $this->bookingService->sendConfirmationEmail($order);

        return redirect()->route('tickets.index', ['ticket' => $order->ma_don])
            ->with($res['ok'] ? 'toast_success' : 'toast_error', $res['message']);
    }

    public function requestSupport(Request $request, string $maDon): RedirectResponse
    {
        $customerId = (string) session('auth_customer_id', '');
        $order = DonHang::findOrFail($maDon);
        if ($order->ma_kh !== $customerId) {
            abort(403, 'Bạn không có quyền gửi yêu cầu hỗ trợ cho đơn hàng khác.');
        }

        $reason = trim((string) $request->input('support_reason', ''));
        $note = trim((string) $request->input('support_note', ''));
        if ($reason === '' && $note === '') {
            $reason = 'Yêu cầu hỗ trợ hoàn vé / đổi suất';
        }

        $combinedReason = match (true) {
            $reason !== '' && $note !== '' => "[{$reason}] {$note}",
            $reason !== '' => $reason,
            default => $note,
        };

        $trackingCode = $order->ma_yeu_cau ?: ('HT-' . strtoupper(substr(md5($order->ma_don . '|' . microtime(true)), 0, 6)));

        $order->update([
            'ma_yeu_cau' => $trackingCode,
            'trang_thai_ho_tro' => 'Đang chờ xử lý',
            'yeu_cau_ho_tro' => $combinedReason,
            'thoi_gian_ho_tro' => Carbon::now('Asia/Ho_Chi_Minh'),
        ]);

        return redirect()->route('tickets.index', ['ticket' => $order->ma_don])
            ->with('toast_success', "Đã tiếp nhận yêu cầu hỗ trợ {$trackingCode} cho đơn {$order->ma_don}.");
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $customerId = (string) session('auth_customer_id', '');
        if ($customerId === '') {
            return redirect()->route('auth.login');
        }
        $customer = $this->customerRepo->findCustomerWithCard($customerId);
        if (! $customer) {
            return redirect()->route('auth.login');
        }

        $name = trim((string) $request->input('ho_ten', ''));
        $phone = trim((string) $request->input('so_dien_thoai', ''));
        $email = mb_strtolower(trim((string) $request->input('email', '')));

        if ($phone !== '' && $phone !== $customer->so_dien_thoai) {
            $dupPhone = \App\Models\KhachHang::where('so_dien_thoai', $phone)->where('ma_kh', '!=', $customerId)->exists();
            if ($dupPhone) {
                return back()->with('toast_error', 'Số điện thoại này đã được sử dụng cho tài khoản khác.');
            }
        }

        $directFields = array_filter([
            'ho_ten' => $name ?: null,
            'so_dien_thoai' => $phone ?: null,
        ]);
        if (! empty($directFields)) {
            $this->customerRepo->updateCustomerAndCard($customerId, $directFields);
        }

        if ($email !== '' && $email !== mb_strtolower((string) $customer->email)) {
            $res = $this->authService->requestEmailChangeOtp($customer->fresh(), $email);
            if (! $res['ok']) {
                return back()->with('toast_error', $res['message']);
            }

            return back()
                ->with('toast_info', $res['message'])
                ->with('active_modal', 'cgv-member-profile-modal');
        }

        return back()->with('toast_success', 'Đã cập nhật hồ sơ hội viên.');
    }

    public function verifyProfileEmail(Request $request): RedirectResponse
    {
        $customer = $this->customerRepo->findCustomerWithCard(session('auth_customer_id'));
        if (! $customer) {
            return redirect()->route('auth.login');
        }

        $res = $this->authService->verifyEmailChangeOtp($customer, (string) $request->input('otp', ''));

        return back()->with($res['ok'] ? 'toast_success' : 'toast_error', $res['message']);
    }

    public function resendProfileEmailOtp(): RedirectResponse
    {
        $customer = $this->customerRepo->findCustomerWithCard(session('auth_customer_id'));
        if (! $customer || empty($customer->pending_email)) {
            return back()->with('toast_error', 'Không có email mới đang chờ xác thực.');
        }

        $res = $this->authService->requestEmailChangeOtp($customer, $customer->pending_email, true);

        return back()->with($res['ok'] ? 'toast_success' : 'toast_error', $res['message']);
    }

    public function cancelProfileEmailChange(): RedirectResponse
    {
        $customer = $this->customerRepo->findCustomerWithCard(session('auth_customer_id'));
        if ($customer) {
            $this->authService->cancelPendingEmailChange($customer);
        }

        return back()->with('toast_info', 'Đã hủy yêu cầu thay đổi email.');
    }

    public function promotions(Request $request): View|RedirectResponse
    {
        $customer = $this->customerRepo->findCustomerWithCard(session('auth_customer_id'));
        if (! $customer) {
            return redirect()->route('auth.login');
        }
        $search = $request->input('q');
        $tierFilter = $request->input('tier', 'ALL');
        $typeFilter = $request->input('type', 'ALL');

        $vouchers = $this->pricingRepo->filterVouchers($search, $tierFilter, $typeFilter, true);
        $selectedId = $request->input('voucher');
        $featuredVoucher = $vouchers->firstWhere('ma_voucher', $selectedId) ?? $vouchers->first();
        $savedVoucherCodes = $this->pricingRepo->savedVoucherCodesForCustomer($customer->ma_kh);
        $promoShowtimeId = $this->showtimeRepo->allWithRelations()
            ->first(fn (SuatChieu $st) => $st->isBookable())
            ?->ma_suat ?? 'SC-101';

        return view('customer.promotions', [
            'customer' => $customer,
            'card' => $customer->theHoiVien,
            'vouchers' => $vouchers,
            'featuredVoucher' => $featuredVoucher,
            'savedVoucherCodes' => $savedVoucherCodes,
            'promoShowtimeId' => $promoShowtimeId,
            'promoSearch' => $search ?? '',
            'tierFilter' => $tierFilter,
            'typeFilter' => $typeFilter,
            'navActive' => 'promotions',
        ]);
    }

    public function toggleVoucher(string $voucherId): RedirectResponse
    {
        $customer = $this->customerRepo->findCustomerWithCard(session('auth_customer_id'));
        if (! $customer) {
            return redirect()->route('auth.login');
        }

        $v = $this->pricingRepo->findVoucher($voucherId);
        if (! $v) {
            return back()->with('toast_error', 'Không tìm thấy mã ưu đãi.');
        }

        $alreadySaved = $this->pricingRepo->isVoucherSavedByCustomer($customer->ma_kh, $v->ma_voucher);
        if (! $alreadySaved && ($v->trang_thai !== 'Còn hiệu lực' || $v->isExpired())) {
            return back()->with('toast_error', "Mã {$v->ma_voucher} đã hết hạn hoặc không còn hiệu lực.");
        }
        $elig = $v->checkEligibility($customer);
        if (! $alreadySaved && ! $elig['ok']) {
            return back()->with('toast_error', $elig['message']);
        }

        $saved = $this->pricingRepo->toggleSavedVoucherForCustomer($customer->ma_kh, $v->ma_voucher);

        return back()->with('toast_success', $saved ? "Đã lưu mã {$v->ma_voucher} vào ví voucher của bạn." : "Đã bỏ lưu mã {$v->ma_voucher}.");
    }

    public function redeemPoints(Request $request): RedirectResponse
    {
        $customerId = (string) session('auth_customer_id', '');
        if ($customerId === '') {
            return redirect()->route('auth.login');
        }

        $defaultCost = ThamSo::intValue('REDEEM_POINTS_COST', 500);
        $cost = (int) $request->input('points_cost', $defaultCost);
        $res = $this->adminService->redeemPointsForVoucher($customerId, $cost);

        return back()->with($res['ok'] ? 'toast_success' : 'toast_error', $res['message']);
    }
}
