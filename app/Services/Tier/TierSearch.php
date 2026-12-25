<?php

namespace App\Services\Tier;

use App\Models\Tier\QMaker;
use App\Models\Tier\QModel;
use App\Models\Tier\QTier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Tierから車輌を探す。q_tiers の1行（＝グレード×条件）を1件として扱う。
 */
class TierSearch
{
    /** 絞り込みに使うキーワードの対象。区切りを挟んでつなげ、ハイフンを無視して照合する */
    private const KEYWORD_TARGET = "REPLACE(CONCAT_WS(' ', q_makers.name, q_makers.name_en, q_models.name, q_models.name_en, "
        ."q_grades.name, q_grades.model_system_name, q_grades.model_type_name), '-', '')";

    public function __construct(private TierResolver $resolver) {}

    /** @param  array{tier: ?int, maker: ?int, model: ?int, q: string}  $filters */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)
            ->orderBy('q_tiers.tier')
            ->orderBy('q_makers.id')
            ->orderBy('q_models.id')
            ->orderBy('q_grades.id')
            ->orderBy('q_tiers.id')
            ->select([
                'q_tiers.*',
                'q_makers.name as maker_name',
                'q_models.name as model_name',
                'q_grades.name as grade_name',
                'q_grades.model_system_name as gen',
                'q_grades.model_type_name as type',
            ])
            ->paginate(config('tier.list.per_page'))
            ->withQueryString()
            ->through(function (object $row) {
                $candidate = $this->resolver->resolve([(array) $row])['candidates'][0];
                $row->label = $candidate['label'];
                $row->conditions = $candidate['conditions'];

                return $row;
            });
    }

    /** Tierごとの件数 [tier => 件数]。Tier以外の絞り込みを反映する */
    public function countsByTier(array $filters): Collection
    {
        return $this->query(['tier' => null] + $filters)
            ->groupBy('q_tiers.tier')
            ->selectRaw('q_tiers.tier, COUNT(*) as total')
            ->pluck('total', 'tier');
    }

    /** 絞り込みで選べるメーカー（id, name, total） */
    public function makers(array $filters): Collection
    {
        $makers = $this->query(['maker' => null, 'model' => null] + $filters)
            ->groupBy('q_makers.id', 'q_makers.name')
            ->orderBy('q_makers.id')
            ->selectRaw('q_makers.id, q_makers.name, COUNT(*) as total')
            ->get();

        return $this->keepSelected($makers, QMaker::class, $filters['maker']);
    }

    /** 絞り込みで選べる車種（id, name, total）。メーカーを選ぶまでは空 */
    public function models(array $filters): Collection
    {
        if ($filters['maker'] === null) {
            return collect();
        }

        $models = $this->query(['model' => null] + $filters)
            ->groupBy('q_models.id', 'q_models.name')
            ->orderBy('q_models.id')
            ->selectRaw('q_models.id, q_models.name, COUNT(*) as total')
            ->get();

        return $this->keepSelected($models, QModel::class, $filters['model']);
    }

    /** 選択中のものが0件になっても、選択肢から消さない（選んでいないように見えるのを防ぐ） */
    private function keepSelected(Collection $options, string $modelClass, ?int $selectedId): Collection
    {
        if ($selectedId === null || $options->contains('id', $selectedId)) {
            return $options;
        }
        $selected = $modelClass::find($selectedId);

        return $selected
            ? $options->prepend((object) ['id' => $selected->id, 'name' => $selected->name, 'total' => 0])
            : $options;
    }

    private function query(array $filters): Builder
    {
        $query = QTier::query()->toBase()
            ->join('q_grades', 'q_grades.id', '=', 'q_tiers.q_grade_id')
            ->join('q_models', 'q_models.id', '=', 'q_grades.q_model_id')
            ->join('q_makers', 'q_makers.id', '=', 'q_models.q_maker_id')
            ->when($filters['tier'], fn (Builder $q, int $tier) => $q->where('q_tiers.tier', $tier))
            ->when($filters['maker'], fn (Builder $q, int $id) => $q->where('q_makers.id', $id))
            ->when($filters['model'], fn (Builder $q, int $id) => $q->where('q_models.id', $id));

        // 空白で区切った語をすべて含むもの（AND検索）
        $keyword = strtr(mb_convert_kana($filters['q'], 'asKV'), config('tier.list.keyword_aliases'));
        foreach (preg_split('/\s+/u', $keyword, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(function (Builder $q) use ($word) {
                $q->whereRaw(self::KEYWORD_TARGET.' LIKE ?', ['%'.addcslashes(str_replace('-', '', $word), '%_\\').'%']);

                // 車検証の型式（E-BNR32 / ABA-ZN6 など）は接頭辞を外した型式でも照合する
                if (preg_match('/^[A-Z]{1,3}-(.+)$/i', $word, $m)) {
                    $q->orWhereRaw("REPLACE(q_grades.model_type_name, '-', '') = ?", [str_replace('-', '', $m[1])]);
                }
            });
        }

        return $query;
    }
}
