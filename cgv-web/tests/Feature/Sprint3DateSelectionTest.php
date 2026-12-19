<?php

namespace Tests\Feature;

use App\Models\SuatChieu;
use Carbon\Carbon;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Sprint3DateSelectionTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $frozenNow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->frozenNow = Carbon::now('Asia/Ho_Chi_Minh')->startOfDay()->setTime(14, 0, 0);
        Carbon::setTestNow($this->frozenNow);
        $this->seed(CgvDatabaseSeeder::class);
        $this->post('/auth/login', [
            'identifier' => 'minhanh@gmail.com',
            'password' => 'cgv2026demo',
        ])->assertRedirect(route('home'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_ng01_seven_day_strip_uses_vietnam_today_and_renders_navigation_controls(): void
    {
        $today = $this->frozenNow->copy();

        $response = $this->get('/movie/PH01');

        $response->assertOk();
        $response->assertSee('id="movie-date-strip"', false);
        $response->assertSee('Hôm nay', false);
        $response->assertSee($today->format('d/m'), false);

        for ($i = 0; $i < 7; $i++) {
            $day = $today->copy()->addDays($i);
            $response->assertSee('data-date-chip="'.$day->toDateString().'"', false);
            $response->assertSee($day->format('d/m'), false);
        }

        // Day +7 must not appear inside the 7-day strip chips.
        $dayEight = $today->copy()->addDays(7)->toDateString();
        $response->assertDontSee('data-date-chip="'.$dayEight.'"', false);
    }

    public function test_ng02_selecting_date_preserves_movie_cinema_format_and_supports_partial_async_updates(): void
    {
        $tomorrowYmd = $this->frozenNow->copy()->addDay()->toDateString();

        $response = $this->get('/movie/PH01?cinema='.urlencode('CGV Vincom Đồng Khởi').'&format=IMAX&date='.$tomorrowYmd);

        $response->assertOk();
        $response->assertSee('CGV Vincom Đồng Khởi');
        $response->assertSee('IMAX');
        $response->assertSee('data-date-chip="'.$tomorrowYmd.'"', false);

        // Partial async endpoint used for rapid consecutive date switching (AbortController + sequence guard).
        $response->assertSee('AbortController', false);
        $response->assertSee('dateRequestSeq', false);

        $partial = $this->getJson('/movie/PH01?cinema='.urlencode('CGV Vincom Đồng Khởi').'&format=IMAX&date='.$tomorrowYmd.'&partial=1');

        $partial->assertOk()
            ->assertJson([
                'ok' => true,
                'selectedDate' => $tomorrowYmd,
                'formatFilter' => 'IMAX',
                'selectedCinema' => 'CGV Vincom Đồng Khởi',
            ]);
        $this->assertIsString($partial->json('html'));
    }

    public function test_ng03_empty_date_remains_selectable_does_not_auto_switch_and_suggests_nearest_open_date(): void
    {
        $emptyDateYmd = $this->frozenNow->copy()->addDays(4)->toDateString();
        $tomorrowShort = $this->frozenNow->copy()->addDay()->format('d/m');

        $response = $this->get('/movie/PH01?cinema='.urlencode('CGV Hùng Vương Plaza').'&date='.$emptyDateYmd);

        $response->assertOk();
        $response->assertSee('Chưa có suất chiếu cho ngày này');
        $response->assertSee($tomorrowShort);

        // Selected date must remain the requested empty day (never auto-jumped on initial load).
        $partial = $this->getJson('/movie/PH01?cinema='.urlencode('CGV Hùng Vương Plaza').'&date='.$emptyDateYmd.'&partial=1');

        $partial->assertOk()
            ->assertJson([
                'ok' => true,
                'selectedDate' => $emptyDateYmd,
            ]);
    }

    public function test_ng04_today_past_and_sold_out_shows_lock_booking_while_tomorrow_remains_open(): void
    {
        $todayYmd = $this->frozenNow->toDateString();
        $tomorrowYmd = $this->frozenNow->copy()->addDay()->toDateString();

        // Today at 14:00: SC-199 (01:00 Today) must be marked as ended / stopped selling.
        $todayResp = $this->get('/movie/PH01?cinema='.urlencode('CGV Hùng Vương Plaza').'&date='.$todayYmd);

        $todayResp->assertOk();
        $todayResp->assertSee('Ngừng nhận đặt');

        // Tomorrow: SC-190 is sold out ("Hết ghế"), while open showtimes remain clickable.
        $tomorrowResp = $this->get('/movie/PH01?cinema='.urlencode('CGV Hùng Vương Plaza').'&date='.$tomorrowYmd);

        $tomorrowResp->assertOk();
        $tomorrowResp->assertSee('Hết ghế');
        $tomorrowResp->assertSee('Chọn ghế');
    }

    public function test_ng05_returning_from_seats_or_reloading_preserves_context_and_past_saved_date_resets_to_today(): void
    {
        $todayYmd = $this->frozenNow->toDateString();
        $yesterdayYmd = $this->frozenNow->copy()->subDay()->toDateString();

        /** @var SuatChieu $openShowtime */
        $openShowtime = SuatChieu::query()
            ->with('phongChieu.rapChieu')
            ->where('ma_phim', 'PH01')
            ->where('trang_thai', 'Mở bán')
            ->where('bat_dau', '>', $this->frozenNow)
            ->orderBy('bat_dau')
            ->get()
            ->first(fn (SuatChieu $sc) => $sc->isBookable());

        $this->assertNotNull($openShowtime);

        $cinemaName = $openShowtime->phongChieu->rapChieu->ten_rap;
        $showDateYmd = $openShowtime->ngay_chieu->format('Y-m-d');
        $format = $openShowtime->dinh_dang_chieu;

        // 1. Select cinema, date, format on movie detail, then enter seat selection.
        $this->get('/movie/'.$openShowtime->ma_phim.'?cinema='.urlencode($cinemaName).'&date='.$showDateYmd.'&format='.urlencode($format))
            ->assertOk();

        $seatsResp = $this->get('/booking/'.$openShowtime->ma_suat.'/seats');

        $seatsResp->assertOk();
        $seatsResp->assertSee('Quay lại chọn suất chiếu');
        $seatsResp->assertSee('date='.$showDateYmd, false);
        $seatsResp->assertSee('format='.rawurlencode($format), false);

        // 2. Reloading /movie/{id} without query params restores cinema, date, and format from session.
        $reloadResp = $this->getJson('/movie/'.$openShowtime->ma_phim.'?partial=1');
        $reloadResp->assertOk()
            ->assertJson([
                'ok' => true,
                'selectedDate' => $showDateYmd,
                'selectedCinema' => $cinemaName,
                'formatFilter' => $format,
            ]);

        // 3. Stale past date in saved session notifies customer and resets to Today VN.
        $this->session([
            'movie_schedule_context' => [
                'movie_id' => 'PH01',
                'cinema' => 'CGV Hùng Vương Plaza',
                'date' => $yesterdayYmd,
                'format' => 'ALL',
            ],
        ]);
        $staleResp = $this->get('/movie/PH01');

        $staleResp->assertOk();
        $staleResp->assertSee('đã qua');
        $staleResp->assertSeeInOrder([
            'data-date-chip="'.$todayYmd.'"',
            'aria-pressed="true"',
        ], false);

        // Reload after reset keeps Today VN in session.
        $this->getJson('/movie/PH01?partial=1')
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'selectedDate' => $todayYmd,
            ]);
    }

    public function test_ng06_custom_date_picker_locks_past_dates_and_handles_dates_beyond_seven_days(): void
    {
        $todayYmd = $this->frozenNow->toDateString();
        $tenDaysYmd = $this->frozenNow->copy()->addDays(10)->toDateString();
        $twentyDaysYmd = $this->frozenNow->copy()->addDays(20)->toDateString();

        $initialResp = $this->get('/movie/PH01');

        $initialResp->assertOk();
        $initialResp->assertSee('Lịch khác');
        $initialResp->assertSee('min="'.$todayYmd.'"', false);
        $initialResp->assertSee($tenDaysYmd, false);

        // Future open date beyond 7 days (SC-110 on +10 days, 19:30, Phòng 03, IMAX).
        $openFutureResp = $this->get('/movie/PH01?cinema='.urlencode('CGV Hùng Vương Plaza').'&date='.$tenDaysYmd);

        $openFutureResp->assertOk();
        $openFutureResp->assertSee('id="movie-outside-date-chip"', false);
        $openFutureResp->assertSee('19:30');
        $openFutureResp->assertSee('Phòng 03');

        // Future date without data renders empty state.
        $emptyFutureResp = $this->get('/movie/PH01?cinema='.urlencode('CGV Hùng Vương Plaza').'&date='.$twentyDaysYmd);

        $emptyFutureResp->assertOk();
        $emptyFutureResp->assertSee('Chưa có suất chiếu cho ngày này');
    }
}
