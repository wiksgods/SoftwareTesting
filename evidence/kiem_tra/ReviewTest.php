<?php
namespace Tests\Feature;
use App\Models\{KhachHang,SuatChieu,BangGia};
use App\Services\BookingService;
use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReviewTest extends TestCase {
    use RefreshDatabase;
    protected function setUp(): void {
        parent::setUp();
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') throw new \LogicException('Use SQLite in memory');
        Mail::fake();
        $this->seed(CgvDatabaseSeeder::class);
    }
    public static function inputs(): array {
        return ['BUG-01a'=>['abc123',10,false], 'BUG-01b'=>['090912345',10,false],
            'BUG-02'=>['',33,false], 'PW09'=>['',9,true], 'PW31'=>['',31,true]];
    }
    #[DataProvider('inputs')]
    public function test_registration(string $phone,int $len,bool $allowed): void {
        $pw='Aa1!'.str_repeat('b',$len-4);
        $email='case@example.com';
        $this->post('/auth/register',['email'=>$email,'ho_ten'=>'Kiểm Thử','so_dien_thoai'=>$phone,'password'=>$pw,'password_confirmation'=>$pw,'agreed'=>'1'])->assertRedirect();
        $row=KhachHang::where('email',$email)->first();
        printf("phone=%s length=%d created=%s status=%s\n",$phone,$len,$row?'yes':'no',$row?->trang_thai);
        self::assertSame($allowed,(bool)$row);
    }
    public function test_age_04(): void {
        $show=SuatChieu::findOrFail('SC-101');
        $dob='2011-05-01';
        KhachHang::where('ma_kh','KH01')->update(['ngay_sinh'=>$dob]);
        $movie=\App\Models\Phim::findOrFail($show->ma_phim);
        printf("DOB=%s movie=%s rating=%s show=%s\n",$dob,$movie->ma_phim,$movie->nhan_do_tuoi,$show->ngay_chieu);
        try {
            $a=app(BookingService::class)->holdOrUpdateOrder(['ma_suat'=>'SC-101','ma_kh'=>'KH01','seats'=>['A1'],'hold_token'=>'review-a1']);
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('tuổi',$e->getMessage());
            return;
        }
        self::fail('Hold accepted: '.json_encode($a['summary']['seats']));
    }
    public function test_price_11(): void {
        $this->post('/auth/login',['identifier'=>'QL01','password'=>'cgv2026demo'])->assertRedirect(route('admin.movies'));
        $prices=[];
        foreach([-50000,0] as $v){
            $this->post('/admin/pricing',['action'=>'save_rule','ma_bang_gia'=>'BG03','gia_co_ban'=>(string)$v])->assertRedirect();
            $prices[]=(int)BangGia::findOrFail('BG03')->gia_co_ban;
            printf("BG03 input=%d stored=%d\n",$v,end($prices));
        }
        self::assertSame([135000,135000],$prices,'Invalid prices must leave BG03 unchanged');
    }
    public function test_points_pair(): void {
        $show=SuatChieu::with(['phongChieu.ghes','phongChieu.rapChieu'])->findOrFail('SC-101');
        $customer=KhachHang::with('theHoiVien')->findOrFail('KH01');
        foreach([false,true] as $flag){
            $sum=app(BookingService::class)->calculateSummary($show,['D1','D2'],[],'',$flag,$customer);
            printf("KH01 points=%d redeem=%d discount=%d\n",$customer->theHoiVien->diem_tich_luy,$flag,$sum['discount']);
            self::assertSame($flag?50000:0,$sum['discount']);
        }
    }
}