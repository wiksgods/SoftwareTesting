<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Sprint4CinemaComparisonTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $frozenMonday;

    protected function setUp(): void
    {
        parent::setUp();

        // Đóng băng vào Thứ Hai 14:00 giờ VN để Ngày mai là Thứ Ba (Ngày thường -> test rõ giá Trước/Sau 17:00)
        $this->frozenMonday = Carbon::now('Asia/Ho_Chi_Minh')->next(Carbon::MONDAY)->setTime(14, 0, 0);
        Carbon::setTestNow($this->frozenMonday);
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

    public function test_rp01_cinema_directory_lists_name_area_address_filters_and_shows_cinema_open_shows(): void
    {
        $tomorrowYmd = $this->frozenMonday->copy()->addDay()->toDateString();

        // 1. Trang Tìm rạp (/schedule) hiển thị tên rạp, khu vực và địa chỉ đầy đủ
        $allResp = $this->get('/schedule?date='.$tomorrowYmd);
        $allResp->assertOk();
        $allResp->assertSee('CGV Hùng Vương Plaza');
        $allResp->assertSee('TP. Hồ Chí Minh');
        $allResp->assertSee('126 Hồng Bàng, Phường 12, Quận 5, TP.HCM');
        $allResp->assertSee('CGV Vincom Bà Triệu');
        $allResp->assertSee('Hà Nội');
        $allResp->assertSee('191 Bà Triệu, Hai Bà Trưng, Hà Nội');
        $allResp->assertSee('CGV Vĩnh Trung Plaza');
        $allResp->assertSee('Đà Nẵng');

        // 2. Chọn khu vực Hà Nội -> chỉ hiện rạp Hà Nội và suất mở bán của rạp đó trong ngày đã chọn
        $hnResp = $this->get('/schedule?city='.urlencode('Hà Nội').'&date='.$tomorrowYmd);
        $hnResp->assertOk();
        $hnResp->assertSee('data-cinema-card="RAP04"', false);
        $hnResp->assertDontSee('data-cinema-card="RAP01"', false);
        $hnResp->assertSee('CGV Vincom Bà Triệu');
        $hnResp->assertSee('Phòng 09 · Bà Triệu 2D');
        $hnResp->assertSee('Lật Mặt 8');
        $hnResp->assertDontSee('Phòng 03');
        $hnResp->assertDontSee('Phòng 05 · Crescent');

        // 3. Tìm theo tên rạp ("Vincom") -> ra đúng 2 cụm Vincom (Đồng Khởi & Bà Triệu)
        $searchResp = $this->get('/schedule?cinema_q=Vincom&date='.$tomorrowYmd);
        $searchResp->assertOk();
        $searchResp->assertSee('data-cinema-card="RAP03"', false);
        $searchResp->assertSee('data-cinema-card="RAP04"', false);
        $searchResp->assertDontSee('data-cinema-card="RAP01"', false);

        // 4. Chọn một rạp cụ thể có cả suất mở bán & hết ghế (RAP01): chỉ hiển thị suất mở bán của riêng rạp đó
        $hvResp = $this->get('/schedule?cinema='.urlencode('CGV Hùng Vương Plaza').'&date='.$tomorrowYmd);
        $hvResp->assertOk();
        $hvResp->assertSee('Phòng 03');
        $hvResp->assertSee('19:45');
        $hvResp->assertDontSee('/booking/SC-190/seats');
        $hvResp->assertDontSee('Phòng 05 · Crescent');
        $hvResp->assertDontSee('Phòng 09 · Bà Triệu 2D');

        // 5. Tìm rạp không tồn tại -> trạng thái trống rõ ràng, không hiện nhầm lịch rạp khác
        $emptySearch = $this->get('/schedule?cinema_q=RapKhongTonTai&date='.$tomorrowYmd);
        $emptySearch->assertOk();
        $emptySearch->assertSee('Không tìm thấy rạp phù hợp');
        $emptySearch->assertDontSee('/booking/');
    }

    public function test_rp02_groups_showtimes_by_cinema_and_format_with_start_end_audio_and_min_price(): void
    {
        $tomorrowYmd = $this->frozenMonday->copy()->addDay()->toDateString();

        // 1. So sánh PH01 tại RAP01 ngày thường (Thứ Ba):
        //    - Nhóm 2D: SC-102 (16:30 ~ 18:42, Trước 17:00 => Từ 75.000 đ) vs SC-104 (21:15 ~ 23:27, Sau 17:00 => Từ 95.000 đ)
        //    - Nhóm IMAX: SC-101 (19:45 ~ 21:57, ghế Thường IMAX => Từ 120.000 đ dù gia_co_ban là 135.000 đ)
        $ph01Schedule = $this->get('/schedule?cinema='.urlencode('CGV Hùng Vương Plaza').'&movie=PH01&date='.$tomorrowYmd);
        $ph01Schedule->assertOk();
        $ph01Schedule->assertSeeInOrder(['2D', 'Phụ đề', '16:30', '~ 18:42', '75.000 đ']);
        $ph01Schedule->assertSeeInOrder(['21:15', '~ 23:27', '95.000 đ']);
        $ph01Schedule->assertSeeInOrder(['IMAX', '19:45', '~ 21:57', '120.000 đ']);

        // 2. So sánh nhiều rạp cùng lúc cho PH02 (?cinema=ALL): nhóm rõ theo từng rạp và định dạng 2D / 3D, có Phụ đề / Lồng tiếng
        $compareResp = $this->get('/schedule?cinema=ALL&movie=PH02&date='.$tomorrowYmd);
        $compareResp->assertOk();
        $compareResp->assertSee('CGV Hùng Vương Plaza');
        $compareResp->assertSee('CGV Crescent Mall');
        $compareResp->assertSee('CGV Vincom Đồng Khởi');
        $compareResp->assertSee('2D');
        $compareResp->assertSee('3D');
        $compareResp->assertSee('Phụ đề');
        $compareResp->assertSee('Lồng tiếng');
        $compareResp->assertSee('19:30');
        $compareResp->assertSee('~ 21:14');

        // 3. Trang chi tiết phim /movie/PH02?cinema=ALL cũng nhóm theo rạp & định dạng với giá thấp nhất
        $movieCompare = $this->get('/movie/PH02?cinema=ALL&date='.$tomorrowYmd);
        $movieCompare->assertOk();
        $movieCompare->assertSee('CGV Hùng Vương Plaza');
        $movieCompare->assertSee('CGV Vincom Đồng Khởi');
        $movieCompare->assertSee('19:30');
        $movieCompare->assertSee('~ 21:14');
        $movieCompare->assertSee('Phụ đề');
        $movieCompare->assertSee('Lồng tiếng');
    }

    public function test_rp03_clicking_1930_confirms_movie_cinema_date_time_room_and_opens_distinct_room_layouts(): void
    {
        $tomorrow = $this->frozenMonday->copy()->addDay();
        $tomorrowYmd = $tomorrow->toDateString();
        $tomorrowDmy = $tomorrow->format('d/m/Y');

        // Hai suất cùng giờ 19:30 ngày mai cho Kung Fu Panda 4 ở 2 rạp khác nhau:
        // - SC-111: CGV Hùng Vương Plaza · Phòng 11 · Hùng Vương Gold (6x8 = 48 ghế)
        // - SC-702: CGV Vincom Đồng Khởi · Phòng 07 · Đồng Khởi (8x10 = 80 ghế)
        $compare = $this->get('/schedule?cinema=ALL&movie=PH02&date='.$tomorrowYmd);
        $compare->assertOk();
        $compare->assertSee('/booking/SC-111/seats', false);
        $compare->assertSee('/booking/SC-702/seats', false);

        // 1. Mở suất 19:30 tại CGV Hùng Vương Plaza (Phòng 11, 6x8)
        $seatsHv = $this->get('/booking/SC-111/seats');
        $seatsHv->assertOk();
        $seatsHv->assertSee('id="seat-showtime-confirmation"', false);
        $seatsHv->assertSee('Kung Fu Panda 4');
        $seatsHv->assertSee('CGV Hùng Vương Plaza');
        $seatsHv->assertSee($tomorrowDmy);
        $seatsHv->assertSee('19:30');
        $seatsHv->assertSee('Phòng 11 · Hùng Vương Gold');
        $seatsHv->assertSee('data-room-id="P11"', false);
        $seatsHv->assertSee('data-room-rows="6"', false);
        $seatsHv->assertSee('data-room-cols="8"', false);
        $seatsHv->assertSee('data-code="F8"', false);
        $seatsHv->assertDontSee('data-code="H10"', false);

        // 2. Mở suất 19:30 cùng giờ tại CGV Vincom Đồng Khởi (Phòng 07, 8x10)
        $seatsDk = $this->get('/booking/SC-702/seats');
        $seatsDk->assertOk();
        $seatsDk->assertSee('id="seat-showtime-confirmation"', false);
        $seatsDk->assertSee('Kung Fu Panda 4');
        $seatsDk->assertSee('CGV Vincom Đồng Khởi');
        $seatsDk->assertSee($tomorrowDmy);
        $seatsDk->assertSee('19:30');
        $seatsDk->assertSee('Phòng 07 · Đồng Khởi');
        $seatsDk->assertSee('data-room-id="P07"', false);
        $seatsDk->assertSee('data-room-rows="8"', false);
        $seatsDk->assertSee('data-room-cols="10"', false);
        $seatsDk->assertSee('data-code="H10"', false);
    }
}
