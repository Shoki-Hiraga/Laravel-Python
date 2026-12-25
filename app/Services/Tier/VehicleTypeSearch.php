<?php

namespace App\Services\Tier;

use App\Models\Tier\QGrade;
use Normalizer;

/**
 * 型式から「メーカー・車種・世代」の候補を探す。
 *
 * 照合は 完全一致 → 前方一致 → 部分一致 の順で、最初に見つかった段階の結果を返す。
 * 全角・小文字・空白・ハイフン、末尾の「改」、車検証の接頭辞（E- / ABA- など）は無視する。
 */
class VehicleTypeSearch
{
    private const HYPHENS = '/[-\x{2010}-\x{2015}\x{2212}\x{FF0D}]/u';

    public function search(string $input): array
    {
        $normalized = $this->normalize($input);
        $whole = $this->key($normalized);
        $body = preg_match('/^[A-Z]{1,3}-(.+)$/u', $normalized, $m) ? $this->key($m[1]) : $whole;

        if (mb_strlen($body) < config('tier.type_search.min_length')) {
            return ['mode' => 'short', 'capped' => false, 'items' => []];
        }

        [$mode, $types] = $this->matchTypes(array_unique([$body, $whole]));

        if ($types === []) {
            return ['mode' => 'none', 'capped' => false, 'items' => []];
        }

        $items = $this->vehicles($types);
        $max = config('tier.type_search.max_results');

        return [
            'mode' => $mode,
            'capped' => count($items) > $max,
            'items' => array_slice($items, 0, $max),
        ];
    }

    /** 照合用のキー。画面側（tier_form.js の typeKey）と同じ規則 */
    public function key(string $type): string
    {
        return preg_replace(self::HYPHENS, '', $this->normalize($type));
    }

    private function normalize(string $type): string
    {
        $type = mb_strtoupper(Normalizer::normalize($type, Normalizer::FORM_KC) ?: $type);

        return preg_replace(['/\s+/u', '/(カイ|改)$/u'], '', $type);
    }

    /**
     * @param  string[]  $queries
     * @return array{0: string, 1: array<string, string>} [一致の種類, [型式名 => キー]]
     */
    private function matchTypes(array $queries): array
    {
        $found = ['exact' => [], 'prefix' => [], 'partial' => []];

        foreach (QGrade::query()->distinct()->pluck('model_type_name') as $name) {
            $key = $this->key($name);
            if ($key === '' || $key === 'フメイ') {   // 型式なし（「-」）・不明は検索対象外
                continue;
            }
            foreach ($queries as $query) {
                $position = strpos($key, $query);
                if ($position === false) {
                    continue;
                }
                $mode = $key === $query ? 'exact' : ($position === 0 ? 'prefix' : 'partial');
                $found[$mode][$name] = $key;
            }
        }

        foreach ($found as $mode => $types) {
            if ($types !== []) {
                return [$mode, $types];
            }
        }

        return ['none', []];
    }

    /** @param  array<string, string>  $types */
    private function vehicles(array $types): array
    {
        $rows = QGrade::query()
            ->join('q_models', 'q_models.id', '=', 'q_grades.q_model_id')
            ->join('q_makers', 'q_makers.id', '=', 'q_models.q_maker_id')
            ->whereIn('q_grades.model_type_name', array_map('strval', array_keys($types)))
            ->groupBy('q_makers.id', 'q_makers.name', 'q_models.id', 'q_models.name', 'q_grades.model_system_name', 'q_grades.model_type_name')
            ->orderBy('q_makers.id')
            ->orderBy('q_models.id')
            ->orderByRaw('MIN(q_grades.id)')
            ->selectRaw('q_makers.id as maker_id, q_makers.name as maker_name, q_models.id as model_id, q_models.name as model_name, '
                .'q_grades.model_system_name as gen, q_grades.model_type_name as type, COUNT(*) as grade_count')
            ->toBase()
            ->get();

        $items = [];
        foreach ($rows as $row) {
            if (! isset($types[$row->type])) {   // DBの照合順序による余分な一致を除く
                continue;
            }
            $id = $row->maker_id.'|'.$row->model_id.'|'.$row->gen;
            $items[$id] ??= [
                'maker' => ['id' => $row->maker_id, 'name' => $row->maker_name],
                'model' => ['id' => $row->model_id, 'name' => $row->model_name],
                'gen' => $row->gen,
                'types' => [],
                'keys' => [],
                'grade_count' => 0,
            ];
            $items[$id]['types'][] = $row->type;
            $items[$id]['keys'][] = $types[$row->type];
            $items[$id]['grade_count'] += $row->grade_count;
        }

        return array_values(array_map(
            fn ($item) => ['keys' => array_values(array_unique($item['keys']))] + $item,
            $items
        ));
    }
}
