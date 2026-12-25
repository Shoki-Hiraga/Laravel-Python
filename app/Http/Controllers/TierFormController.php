<?php

namespace App\Http\Controllers;

use App\Models\Tier\QGrade;
use App\Models\Tier\QMaker;
use App\Models\Tier\QModel;
use App\Services\Tier\TierResolver;
use App\Services\Tier\TierSearch;
use App\Services\Tier\VehicleTypeSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TierFormController extends Controller
{
    /**
     * 画面。メーカー一覧は最初に渡し、車種とグレードは選択のたびに取得する。
     * ?grade=ID があれば、その車輌を選んだ状態で開く（一覧ページの「判定する」から使う）
     */
    public function index(Request $request): View
    {
        $makers = [];
        $selected = null;
        $dbError = false;

        try {
            $makers = QMaker::with('country')->orderBy('id')->get()->map(fn (QMaker $maker) => [
                'id' => $maker->id,
                'name' => $maker->name,
                'country' => $maker->country?->name ?? 'その他',
                'country_id' => $maker->q_country_id,
            ])->all();

            $selected = $this->selectedVehicle($request->integer('grade'));
        } catch (QueryException $e) {
            report($e);
            $dbError = true;
        }

        return view('main.tier_form', compact('makers', 'selected', 'dbError'));
    }

    private function selectedVehicle(int $gradeId): ?array
    {
        $grade = $gradeId > 0 ? QGrade::find($gradeId) : null;
        $model = $grade ? QModel::find($grade->q_model_id) : null;

        return $model ? [
            'maker_id' => $model->q_maker_id,
            'model' => ['id' => $model->id, 'name' => $model->name],
            'grade' => ['id' => $grade->id, 'name' => $grade->name, 'gen' => $grade->model_system_name, 'type' => $grade->model_type_name],
        ] : null;
    }

    /** Tierから車輌を探す（一覧ページ） */
    public function list(Request $request, TierSearch $search): View|RedirectResponse
    {
        $keyword = $request->query('q');
        $filters = [
            'tier' => $request->integer('tier') ?: null,
            'maker' => $request->integer('maker') ?: null,
            'model' => $request->integer('maker') ? ($request->integer('model') ?: null) : null,
            'q' => is_string($keyword) ? mb_substr(trim($keyword), 0, 50) : '',
        ];

        try {
            $rows = $search->paginate($filters);

            if ($rows->isEmpty() && $rows->total() > 0) {   // 存在しないページ番号は先頭ページへ
                return redirect()->route('tier_form.list', array_filter($filters));
            }

            return view('main.tier_list', [
                'filters' => $filters,
                'rows' => $rows,
                'counts' => $search->countsByTier($filters),
                'makers' => $search->makers($filters),
                'models' => $search->models($filters),
            ]);
        } catch (QueryException $e) {
            report($e);

            return view('main.tier_list', ['filters' => $filters, 'rows' => null]);
        }
    }

    public function models(int $maker): JsonResponse
    {
        return response()->json(
            QModel::where('q_maker_id', $maker)->orderBy('id')->get(['id', 'name'])
        );
    }

    public function grades(int $model): JsonResponse
    {
        return response()->json(
            QGrade::where('q_model_id', $model)->orderBy('id')
                ->get(['id', 'name', 'model_system_name as gen', 'model_type_name as type'])
        );
    }

    /** 型式から車輌を探す */
    public function types(Request $request, VehicleTypeSearch $search): JsonResponse
    {
        $input = $request->validate(['q' => ['nullable', 'string', 'max:50']]);

        return response()->json($search->search($input['q'] ?? ''));
    }

    /** Tier判定 */
    public function judge(Request $request, TierResolver $resolver): JsonResponse
    {
        $input = $request->validate([
            'grade_id' => ['required', 'integer'],
            'transmission' => ['nullable', 'in:AT,MT'],
            'handle' => ['nullable', 'in:右,左'],
            'year' => ['nullable', 'integer', 'between:1900,2100'],
            'mileage' => ['nullable', 'integer', 'between:0,99999999'],
        ]);

        $grade = QGrade::with('tiers')->findOrFail($input['grade_id']);

        return response()->json(
            $resolver->resolve(
                $grade->tiers,
                $input['transmission'] ?? null,
                $input['handle'] ?? null,
                isset($input['year']) ? (int) $input['year'] : null,
                isset($input['mileage']) ? (int) $input['mileage'] : null,
            )
        );
    }
}
