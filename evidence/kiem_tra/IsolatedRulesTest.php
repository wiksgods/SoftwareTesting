<?php
namespace Tests\Unit;
use App\Services\CinemaAdminService;
use App\Support\CgvFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IsolatedRulesTest extends TestCase {
    public static function tiers(): array {
        $cases=[];
        foreach([[400,1000],[500,1500]] as [$g,$v]){
            foreach([[0,'Member'],[$g-1,'Member'],[$g,'Gold Member'],[$g+1,'Gold Member'],[$v-1,'Gold Member'],[$v,'VIP'],[$v+1,'VIP']] as [$points,$expected]){
                $cases["Gold=$g VIP=$v pts=$points"]=[$g,$v,$points,$expected];
            }
        }
        return $cases;
    }
    #[DataProvider('tiers')]
    public function test_tier(int $gold,int $vip,int $points,string $expected): void {
        $s=$this->getMockBuilder(CinemaAdminService::class)->disableOriginalConstructor()->onlyMethods(['pointTierThresholds'])->getMock();
        $s->method('pointTierThresholds')->willReturn(['goldPoints'=>$gold,'vipPoints'=>$vip,'vndPerPoint'=>10000]);
        self::assertSame($expected,$s->resolveTierByPoints($points));
    }
    public static function ages(): array {
        return [['P',0],['T13',13],['C13',13],['T16',16],['C16',16],['T18',18],['C18',18],[' t13 ',13],['t16',16],[' t18',18],['p ',0]];
    }
    #[DataProvider('ages')]
    public function test_label(string $label,int $min): void {
        self::assertSame($min,CgvFormat::requiredMinAge($label));
    }
}