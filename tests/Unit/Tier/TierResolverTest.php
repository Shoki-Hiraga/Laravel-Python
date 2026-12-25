<?php

namespace Tests\Unit\Tier;

use App\Services\Tier\TierResolver;
use Tests\TestCase;

class TierResolverTest extends TestCase
{
    private function resolve(array $rules, ?string $transmission = null, ?string $handle = null, ?int $year = null, ?int $mileage = null): array
    {
        return (new TierResolver)->resolve($rules, $transmission, $handle, $year, $mileage);
    }

    public function test_条件のない行はそのまま確定する(): void
    {
        $result = $this->resolve([['tier' => 1]]);

        $this->assertSame(['Tier1', 'fixed'], [$result['label'], $result['status']]);
    }

    public function test_行がなければTier対象外(): void
    {
        $result = $this->resolve([]);

        $this->assertSame([null, 'Tier対象外', 'no_rule'], [$result['tier'], $result['label'], $result['status']]);
    }

    public function test_ミッションの条件は入力前は条件付き_一致で確定_不一致で対象外(): void
    {
        $rules = [['tier' => 2, 'transmission' => 'MT']];

        $this->assertSame('conditional', $this->resolve($rules)['status']);
        $this->assertSame(['MT'], $this->resolve($rules)['candidates'][0]['conditions']);
        $this->assertSame('fixed', $this->resolve($rules, 'MT')['status']);
        $this->assertSame(['Tier対象外', 'excluded'], [$this->resolve($rules, 'AT')['label'], $this->resolve($rules, 'AT')['status']]);
    }

    public function test_マスタのAT_CVTは画面のATと一致する(): void
    {
        $this->assertSame('fixed', $this->resolve([['tier' => 4, 'transmission' => 'AT/CVT']], 'AT')['status']);
        $this->assertSame('excluded', $this->resolve([['tier' => 4, 'transmission' => 'AT/CVT']], 'MT')['status']);
    }

    public function test_ミッションとハンドルの両方の条件(): void
    {
        $rules = [['tier' => 1, 'transmission' => 'MT', 'handle' => '左']];

        $this->assertSame(['左ハンドル'], $this->resolve($rules, 'MT')['candidates'][0]['conditions']);
        $this->assertSame('fixed', $this->resolve($rules, 'MT', '左')['status']);
        $this->assertSame('excluded', $this->resolve($rules, 'MT', '右')['status']);
    }

    public function test_年式は範囲の両端を含めて判定する(): void
    {
        $rules = [['tier' => 1, 'sale_start_year' => '1989', 'sale_end_year' => '1993']];

        foreach ([1988 => 'excluded', 1989 => 'fixed', 1993 => 'fixed', 1994 => 'excluded'] as $year => $status) {
            $this->assertSame($status, $this->resolve($rules, null, null, $year)['status'], "{$year}年");
        }
    }

    public function test_走行距離は上限ちょうどまで合致する(): void
    {
        $rules = [['tier' => 4, 'mileage_max' => 50000]];

        $this->assertSame('fixed', $this->resolve($rules, null, null, null, 0)['status']);
        $this->assertSame('fixed', $this->resolve($rules, null, null, null, 50000)['status']);
        $this->assertSame('excluded', $this->resolve($rules, null, null, null, 50001)['status']);
    }

    public function test_入力済みの条件は残りの条件文から外れる(): void
    {
        $rules = [['tier' => 2, 'sale_start_year' => '1996', 'sale_end_year' => '1996', 'transmission' => 'MT']];

        $this->assertSame(['MT'], $this->resolve($rules, null, null, 1996)['candidates'][0]['conditions']);
        $this->assertSame('fixed', $this->resolve($rules, 'MT', null, 1996)['status']);
    }

    public function test_年式と走行距離が未入力なら条件付きとして文章で返す(): void
    {
        $result = $this->resolve([[
            'tier' => 3, 'sale_start_year' => '1983', 'sale_end_year' => '1987', 'mileage_max' => 50000,
        ]]);

        $this->assertSame(['Tier3-A', 'conditional'], [$result['label'], $result['status']]);
        $this->assertSame(['年式1983年〜1987年', '走行距離5万km以下'], $result['candidates'][0]['conditions']);
    }

    public function test_複数行は最上位を採用し_確定行より下位は出さない(): void
    {
        $rules = [
            ['tier' => 4, 'mileage_max' => 30000],
            ['tier' => 3],
            ['tier' => 2, 'transmission' => 'MT'],
        ];

        $result = $this->resolve($rules);
        $this->assertSame(['Tier2', 'Tier3-A'], array_column($result['candidates'], 'label'));
        $this->assertSame('Tier2', $this->resolve($rules, 'MT')['label']);
        $this->assertSame('Tier3-A', $this->resolve($rules, 'AT')['label']);
    }
}
