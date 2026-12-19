<?php

namespace Tests\Unit;

use App\Models\PhongChieu;
use App\Models\SuatChieu;
use App\Services\CinemaAdminService;
use Carbon\Carbon;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Kiểm thử đơn vị & hộp trắng cho CinemaAdminService (Hàm #1: validateSchedule, resolveTierByPoints, deleteRoom).
 * Áp dụng: Basis Path Testing (V(G)=6), MC/DC cho điều kiện ghép ngày/giờ, EP + BVA từ CSV.
 */
class CinemaAdminServiceWhiteBoxTest extends TestCase
{
    use RefreshDatabase;

    private CinemaAdminService $adminService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CgvDatabaseSeeder::class);
        $this->adminService = app(CinemaAdminService::class);
    }

    /**
     * Đọc dữ liệu EP + BVA xếp hạng thành viên theo điểm từ tests/data/ep_bva_member_tier.csv.
     *
     * @return array<string, array{0: int, 1: string, 2: string}>
     */
    public static function memberTierCsvProvider(): array
    {
        $path = dirname(__DIR__, 3).'/tests/data/ep_bva_member_tier.csv';
        $rows = [];
        if (($h = fopen($path, 'r')) !== false) {
            fgetcsv($h, 0, ',', '"', ''); // header
            while (($data = fgetcsv($h, 0, ',', '"', '')) !== false) {
                if (count($data) < 4) {
                    continue;
                }
                $rows[$data[0]] = [(int) $data[1], (string) $data[2], (string) $data[3]];
            }
            fclose($h);
        }

        return $rows;
    }

    #[DataProvider('memberTierCsvProvider')]
    public function test_resolve_tier_by_points_ep_bva_from_csv(int $points, string $expectedTier, string $note): void
    {
        $this->assertSame($expectedTier, $this->adminService->resolveTierByPoints($points), $note);
    }

    // === WHITE-BOX BASIS PATHS & MC/DC CHO CinemaAdminService::validateSchedule() ===

    /** Path P1 (MC/DC C1=True, C2=False): Ngày sai định dạng, giờ đúng định dạng */
    public function test_validate_schedule_path1_invalid_date_format(): void
    {
        $res = $this->adminService->validateSchedule('PH01', 'P03', 'ngay-khong-hop-le', '19:45');

        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('Ngày hoặc giờ chiếu chưa đúng định dạng', $res['message']);
        $this->assertNull($res['conflict']);
    }

    /** Path P2 (MC/DC C1=False, C2=True): Ngày đúng định dạng, giờ sai regex */
    public function test_validate_schedule_path2_invalid_time_regex(): void
    {
        $tomorrow = Carbon::tomorrow('Asia/Ho_Chi_Minh')->toDateString();
        $res = $this->adminService->validateSchedule('PH01', 'P03', $tomorrow, '19h45');

        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('Ngày hoặc giờ chiếu chưa đúng định dạng', $res['message']);
    }

    /** Path P3 (Carbon::parse catch): Giờ khớp regex \d{1,2}:\d{2} nhưng vượt 23:59 */
    public function test_validate_schedule_path3_invalid_clock_hour_triggers_parse_catch(): void
    {
        $tomorrow = Carbon::tomorrow('Asia/Ho_Chi_Minh')->toDateString();
        $res = $this->adminService->validateSchedule('PH01', 'P03', $tomorrow, '25:99');

        $this->assertFalse($res['ok']);
        $this->assertSame('Giờ bắt đầu không hợp lệ.', $res['message']);
    }

    /** Path P4: Định dạng phòng chiếu không tương thích phim (PH02 chỉ hỗ trợ 2D, 3D; P03 là IMAX) */
    public function test_validate_schedule_path4_incompatible_room_format(): void
    {
        $futureDate = Carbon::now('Asia/Ho_Chi_Minh')->addDays(5)->toDateString();
        $res = $this->adminService->validateSchedule('PH02', 'P03', $futureDate, '14:00');

        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('chưa hỗ trợ định dạng IMAX', $res['message']);
    }

    /** Path P5: Trùng khung giờ / vi phạm khoảng dọn phòng 15 phút (SC-101 ở P03 từ 19:45–21:57) */
    public function test_validate_schedule_path5_overlapping_showtime_conflict(): void
    {
        $sc101 = SuatChieu::findOrFail('SC-101');
        $date = $sc101->ngay_chieu->format('Y-m-d');
        // 22:05 nằm trong 15 phút dọn phòng sau 21:57 (21:57 + 15p = 22:12)
        $res = $this->adminService->validateSchedule('PH01', 'P03', $date, '22:05');

        $this->assertFalse($res['ok']);
        $this->assertNotNull($res['conflict']);
        $this->assertSame('SC-101', $res['conflict']->ma_suat);
        $this->assertStringContainsString('trùng với', $res['message']);
    }

    /** Path P6 (MC/DC C1=False, C2=False, tương thích, không trùng): Hợp lệ hoàn toàn */
    public function test_validate_schedule_path6_valid_non_overlapping_schedule(): void
    {
        $futureDate = Carbon::now('Asia/Ho_Chi_Minh')->addDays(6)->toDateString();
        $res = $this->adminService->validateSchedule('PH01', 'P03', $futureDate, '15:00');

        $this->assertTrue($res['ok']);
        $this->assertNull($res['conflict']);
        $this->assertStringContainsString('Không trùng giờ', $res['message']);
        // Thời lượng PH01 = 132p + 10p quảng cáo = 142p -> 15:00 + 142p = 17:22
        $this->assertSame('17:22', $res['end']->format('H:i'));
    }

    /** Kiểm tra loại trừ chính suất chiếu khi cập nhật (excludeMaSuat) */
    public function test_validate_schedule_excludes_self_on_update(): void
    {
        $sc101 = SuatChieu::findOrFail('SC-101');
        $res = $this->adminService->validateSchedule(
            'PH01',
            'P03',
            $sc101->ngay_chieu->format('Y-m-d'),
            '19:45',
            'SC-101'
        );

        $this->assertTrue($res['ok']);
        $this->assertNull($res['conflict']);
    }

    // === WHITE-BOX CHO CinemaAdminService::deleteRoom() ===

    public function test_delete_room_returns_false_when_room_not_found(): void
    {
        $res = $this->adminService->deleteRoom('P999');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('Không tìm thấy phòng chiếu', $res['message']);
    }

    public function test_delete_room_blocks_room_with_active_showtimes(): void
    {
        $res = $this->adminService->deleteRoom('P03');
        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('vẫn còn suất chiếu đang mở', $res['message']);
    }

    public function test_delete_room_succeeds_when_room_has_no_showtimes(): void
    {
        PhongChieu::create([
            'ma_phong' => 'P99',
            'ma_rap' => 'RAP01',
            'ten_phong' => 'Phòng Test 99',
            'dinh_dang_phong' => '2D',
            'so_hang' => 5,
            'so_cot' => 5,
            'so_ghe' => 25,
            'trang_thai' => 'Hoạt động',
        ]);

        $res = $this->adminService->deleteRoom('P99');
        $this->assertTrue($res['ok']);
        $this->assertNull(PhongChieu::find('P99'));
    }
}
