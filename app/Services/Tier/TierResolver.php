<?php

namespace App\Services\Tier;

/**
 * q_tiers の条件（年式・走行距離・ミッション・ハンドル位置）と、画面の入力からTierを判定する。
 *
 * - 入力と条件が違えばその行は除外。未入力なら「条件付き」で残し、確認が必要な条件文を返す。
 * - 年式は西暦の年だけで判定する（画面に月の入力がないため）。
 * - 複数行が残ったときは最上位（tierの数字が小さい方）を採用する。
 */
class TierResolver
{
    /**
     * @param  iterable<object|array>  $rules  q_tiers の行
     * @param  string|null  $transmission  AT / MT / null（未入力）
     * @param  string|null  $handle  右 / 左 / null（未入力）
     * @param  int|null  $year  年式（西暦）/ null（未入力・不明）
     * @param  int|null  $mileage  走行距離（km）/ null（未入力）
     */
    public function resolve(iterable $rules, ?string $transmission = null, ?string $handle = null, ?int $year = null, ?int $mileage = null): array
    {
        $transmission = $this->normalizeTransmission($transmission);
        $handle = $this->blankToNull($handle);

        $matched = [];
        $excluded = [];

        foreach ($rules as $rule) {
            $rule = (object) (is_array($rule) ? $rule : $rule->getAttributes());
            $ruleTransmission = $this->normalizeTransmission($rule->transmission ?? null);
            $ruleHandle = $this->blankToNull($rule->handle ?? null);

            $mileageMax = isset($rule->mileage_max) ? (int) $rule->mileage_max : null;

            $isExcluded = ($year !== null && ! $this->isYearInRange($rule, $year))
                || ($mileage !== null && $mileageMax !== null && $mileage > $mileageMax)
                || ($ruleTransmission !== null && $transmission !== null && $ruleTransmission !== $transmission)
                || ($ruleHandle !== null && $handle !== null && $ruleHandle !== $handle);

            if ($isExcluded) {
                $excluded[] = $this->candidate($rule, $this->conditions($this->yearText($rule), $mileageMax, $ruleTransmission, $ruleHandle));

                continue;
            }

            // 入力済みで合致した条件は表示しない。残った条件＝まだ確認が必要な条件
            $matched[] = $this->candidate($rule, $this->conditions(
                $year === null ? $this->yearText($rule) : null,
                $mileage === null ? $mileageMax : null,
                $transmission === null ? $ruleTransmission : null,
                $handle === null ? $ruleHandle : null,
            ));
        }

        $matched = $this->sortAndTrim($matched);
        $best = $matched[0] ?? null;

        return [
            'tier' => $best['tier'] ?? null,
            'label' => $best['label'] ?? config('tier.none_label'),
            'status' => match (true) {
                $best === null && $excluded === [] => 'no_rule',      // Tier設定のないグレード
                $best === null => 'excluded',                         // 入力値が条件に合わない
                $best['conditions'] === [] => 'fixed',                // 確定
                default => 'conditional',                             // 条件付き
            },
            'candidates' => $matched,
            'excluded' => $this->sortAndTrim($excluded),
        ];
    }

    private function candidate(object $rule, array $conditions): array
    {
        $tier = (int) $rule->tier;

        return [
            'tier' => $tier,
            'label' => config('tier.labels')[$tier] ?? 'Tier'.$tier,
            'conditions' => $conditions,
        ];
    }

    /** 上位Tier順に並べ、無条件で確定する行より後ろ（下位・同位の条件付き）は落とす */
    private function sortAndTrim(array $candidates): array
    {
        usort($candidates, fn ($a, $b) => [$a['tier'], count($a['conditions'])] <=> [$b['tier'], count($b['conditions'])]);

        $result = [];
        foreach ($candidates as $candidate) {
            if (! in_array($candidate, $result, true)) {
                $result[] = $candidate;
            }
            if ($candidate['conditions'] === []) {
                break;
            }
        }

        return $result;
    }

    private function conditions(?string $yearText, ?int $mileageMax, ?string $transmission, ?string $handle): array
    {
        return array_values(array_filter([
            $yearText,
            $mileageMax !== null ? '走行距離'.$this->mileageText($mileageMax).'以下' : null,
            $transmission,
            $handle !== null ? $handle.'ハンドル' : null,
        ]));
    }

    private function isYearInRange(object $rule, int $year): bool
    {
        $start = $this->yearMonth($rule->sale_start_year ?? null, null);
        $end = $this->yearMonth($rule->sale_end_year ?? null, null);

        return ($start === null || $year >= (int) $start) && ($end === null || $year <= (int) $end);
    }

    private function yearText(object $rule): ?string
    {
        $start = $this->yearMonth($rule->sale_start_year ?? null, $rule->sale_start_month ?? null);
        $end = $this->yearMonth($rule->sale_end_year ?? null, $rule->sale_end_month ?? null);

        return match (true) {
            $start === null && $end === null => null,
            $start === $end => '年式'.$start,
            $end === null => '年式'.$start.'以降',
            $start === null => '年式'.$end.'以前',
            default => '年式'.$start.'〜'.$end,
        };
    }

    private function yearMonth(?string $year, ?string $month): ?string
    {
        // 9999 は「不明・終了未定」なので上限なしとして扱う
        if ($this->blankToNull($year) === null || $year === '9999') {
            return null;
        }

        return $year.'年'.($this->blankToNull($month) !== null ? (int) $month.'月' : '');
    }

    private function mileageText(int $km): string
    {
        return $km >= 10000 && $km % 1000 === 0
            ? rtrim(rtrim(number_format($km / 10000, 1, '.', ''), '0'), '.').'万km'
            : number_format($km).'km';
    }

    /** q_tiers は「AT/CVT」、画面は「AT」。どちらもATとして扱う */
    private function normalizeTransmission(?string $value): ?string
    {
        $value = $this->blankToNull($value);

        return in_array($value, ['AT', 'CVT', 'AT/CVT'], true) ? 'AT' : $value;
    }

    private function blankToNull(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
