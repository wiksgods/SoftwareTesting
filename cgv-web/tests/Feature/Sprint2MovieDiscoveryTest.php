<?php

namespace Tests\Feature;

use App\Models\DonHang;
use App\Models\SuatChieu;
use Carbon\Carbon;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Sprint2MovieDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CgvDatabaseSeeder::class);
        $this->post('/auth/login', [
            'identifier' => 'minhanh@gmail.com',
            'password' => 'cgv2026demo',
        ])->assertRedirect(route('home'));
    }

    public function test_ph01_explore_shows_showing_upcoming_search_cinema_tickets_and_conditional_buy_cta(): void
    {
        $resp = $this->get('/')->assertStatus(200);
        $resp->assertSee('Đang chiếu');
        $resp->assertSee('Sắp chiếu');
        $resp->assertSee('Lật Mặt 8');
        $resp->assertSee('CGV Hùng Vương Plaza');
        $resp->assertSee('Vé của tôi');
        $resp->assertSee('Chọn suất chiếu');

        // Tab Sắp chiếu chỉ hiển thị phim sắp chiếu, không có nút mua vé mở bán
        $upcoming = $this->get('/?tab=upcoming')->assertStatus(200);
        $upcoming->assertSee('Địa Đạo: Mặt Trời Trong Bóng Tối');
        $upcoming->assertSee('Thám Tử Lừng Danh Conan 28');
        $upcoming->assertSee('Chưa mở bán vé');
        $upcoming->assertDontSee('Chọn suất chiếu');
    }

    public function test_ph02_search_filter_empty_state_keeps_keyword_and_back_link_retains_filters(): void
    {
        // Tìm & lọc theo định dạng, thể loại -> có nút Xóa bộ lọc
        $filtered = $this->get('/?q=Dune&format=IMAX&genre=Khoa+h%E1%BB%8Dc')->assertStatus(200);
        $filtered->assertSee('Dune: Phần Hai');
        $filtered->assertDontSee('Lật Mặt 8');
        $filtered->assertSee('Xóa bộ lọc');

        // Kết quả rỗng -> giữ nguyên từ khóa trong ô tìm kiếm + gợi ý + Xóa bộ lọc
        $empty = $this->get('/?q=PhimKhongTonTai&genre=H%C3%A0nh+%C4%91%E1%BB%99ng')->assertStatus(200);
        $empty->assertSee('value="PhimKhongTonTai"', false);
        $empty->assertSee('Không tìm thấy phim nào khớp với từ khóa');
        $empty->assertSee('Xóa bộ lọc');

        // Từ Khám phá đi vào Chi tiết -> link quay lại giữ bộ lọc cũ
        $this->get('/?q=Dune&format=IMAX&genre=Khoa+h%E1%BB%8Dc')->assertStatus(200);
        $detailHtml = $this->get('/movie/PH03')->assertStatus(200)->getContent();
        $this->assertStringContainsString('q=Dune', $detailHtml);
        $this->assertStringContainsString('format=IMAX', $detailHtml);
    }

    public function test_ph03_movie_detail_metadata_trailer_playback_and_hide_when_missing(): void
    {
        // Cố định đầu ngày (00:01 VN) để suất mở bán hôm nay (seeded >= 02:00) luôn nằm ở tương lai ở mọi khung giờ chạy CI
        Carbon::setTestNow(Carbon::today('Asia/Ho_Chi_Minh')->setTime(0, 1));
        try {
            // Phim có video hero MP4 -> hiện mô tả, thời lượng, nhãn tuổi, ngôn ngữ, định dạng, nút Chọn suất & nền video MP4 (không nhúng YouTube / không nút Xem trailer)
            $withTrailer = $this->get('/movie/PH01')->assertStatus(200);
            $withTrailer->assertSee('132 phút');
            $withTrailer->assertSee('T16');
            $withTrailer->assertSee('Tiếng Việt · Phụ đề Tiếng Anh');
            $withTrailer->assertDontSee('Xem trailer');
            $withTrailer->assertSee('id="showtimes-section"', false);
            $withTrailer->assertSee('/booking/', false);
            $withTrailer->assertDontSee('youtube.com/embed');
            if (is_file(public_path('videos/ph01-gatto-1080p.mp4'))) {
                $withTrailer->assertSee('/videos/ph01-gatto-1080p.mp4', false);
            }

            // Phim sắp chiếu chưa mở bán & không có trailer (PH05: trailer_url = null) -> ẩn nút đặt vé & video
            $noTrailer = $this->get('/movie/PH05')->assertStatus(200);
            $noTrailer->assertSee('Thám Tử Lừng Danh Conan 28');
            $noTrailer->assertSee('Tiếng Nhật · Phụ đề Tiếng Việt');
            $noTrailer->assertSee('110 phút');
            $noTrailer->assertDontSee('Xem trailer');
            $noTrailer->assertDontSee('/booking/', false);
            $noTrailer->assertDontSee('data-hero-mode="video"', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_ph04_cinema_or_movie_first_updates_by_cinema_and_vn_timezone(): void
    {
        $this->assertSame('Asia/Ho_Chi_Minh', config('app.timezone'));

        $todayVn = Carbon::today('Asia/Ho_Chi_Minh');
        $tomorrowYmd = $todayVn->copy()->addDay()->format('Y-m-d');
        $todayLabel = $todayVn->format('d/m').' · Hôm nay';

        // Nhãn Hôm nay chạy theo ngày Việt Nam thực tế
        $explore = $this->get('/')->assertStatus(200);
        $explore->assertSee($todayLabel);

        // Đổi rạp trên trang Chi tiết phim PH01 -> cập nhật đúng suất của rạp đó
        $hv = $this->get("/movie/PH01?cinema=CGV+H%C3%B9ng+V%C6%B0%C6%A1ng+Plaza&date={$tomorrowYmd}")->assertStatus(200);
        $hv->assertSee('Phòng 03');
        $hv->assertDontSee('Phòng 05 · Crescent');

        $crescent = $this->get("/movie/PH01?cinema=CGV+Crescent+Mall&date={$tomorrowYmd}")->assertStatus(200);
        $crescent->assertDontSee('Phòng 03');
        $crescent->assertSee('Chưa có suất chiếu cho Lật Mặt 8');

        $vincom = $this->get("/movie/PH01?cinema=CGV+Vincom+%C4%90%E1%BB%93ng+Kh%E1%BB%9Fi&date={$tomorrowYmd}")->assertStatus(200);
        $vincom->assertSee('Phòng 08 · Đồng Khởi 3D');

        // Mua theo rạp trước (/schedule)
        $sched = $this->get("/schedule?cinema=CGV+Crescent+Mall&date={$tomorrowYmd}")->assertStatus(200);
        $sched->assertSee('Kung Fu Panda 4');
        $sched->assertSee('Phòng 05 · Crescent');
        $sched->assertSee('Dune: Phần Hai');
        $sched->assertSee('Phòng 06 · Crescent IMAX');
    }

    public function test_ph05_sold_out_past_and_closed_showtimes_block_booking_and_redirect(): void
    {
        $tomorrowYmd = Carbon::today('Asia/Ho_Chi_Minh')->addDay()->format('Y-m-d');
        $pastShow = SuatChieu::findOrFail('SC-199');
        $pastDateYmd = $pastShow->ngay_chieu->format('Y-m-d');

        // Suất hết ghế SC-190 hiển thị Hết ghế và không tạo link chọn ghế
        $detailTomorrow = $this->get("/movie/PH01?cinema=CGV+H%C3%B9ng+V%C6%B0%C6%A1ng+Plaza&date={$tomorrowYmd}")
            ->assertStatus(200);
        $detailTomorrow->assertSee('Hết ghế');
        $detailTomorrow->assertDontSee('/booking/SC-190/seats');

        // Suất đã qua giờ SC-199 hiển thị Ngừng nhận đặt và không tạo link chọn ghế
        $detailPast = $this->get("/movie/PH01?cinema=CGV+H%C3%B9ng+V%C6%B0%C6%A1ng+Plaza&date={$pastDateYmd}")
            ->assertStatus(200);
        $detailPast->assertSee('Ngừng nhận đặt');
        $detailPast->assertDontSee('/booking/SC-199/seats');

        // Mở trực tiếp URL chọn ghế/thanh toán của suất hết ghế hoặc đã qua giờ -> thông báo & đưa về danh sách suất phim
        $this->get('/booking/SC-190/seats')
            ->assertRedirectContains('/movie/PH01')
            ->assertSessionHas('toast_error');
        $this->get('/booking/SC-199/seats')
            ->assertRedirectContains('/movie/PH01')
            ->assertSessionHas('toast_error');
        $this->get('/booking/SC-199/payment')
            ->assertRedirectContains('/movie/PH01')
            ->assertSessionHas('toast_error');

        // Giả lập khách đã mở SC-101 rồi suất vừa đóng bán -> tiếp tục phải báo lỗi & đưa về danh sách suất
        $this->get('/booking/SC-101/seats')->assertStatus(200);
        SuatChieu::where('ma_suat', 'SC-101')->update(['trang_thai' => 'Ngừng mở bán']);

        $this->postJson('/booking/draft', [
            'showtime_id' => 'SC-101',
            'seats' => ['A1'],
        ])->assertStatus(422)
            ->assertJsonPath('closed', true);

        $beforeOrders = DonHang::count();
        $this->post('/booking/SC-101/complete', [
            'seats' => 'A1',
            'payment_method' => 'VietQR / Ngân hàng (payOS)',
        ])->assertRedirectContains('/movie/PH01')
            ->assertSessionHas('toast_error');
        $this->assertSame($beforeOrders, DonHang::count());
    }

    public function test_ph06_mobile_navigation_accessible_filter_close_and_live_alerts(): void
    {
        $exploreHtml = $this->get('/')->assertStatus(200)->getContent();

        $this->assertStringContainsString('Điều hướng di động', $exploreHtml);
        $this->assertStringContainsString('aria-label="Đóng bộ lọc"', $exploreHtml);
        $this->assertStringContainsString('role="status" aria-live="polite"', $exploreHtml);
        $this->assertStringContainsString('overflow-x-clip', $exploreHtml);
    }
}
