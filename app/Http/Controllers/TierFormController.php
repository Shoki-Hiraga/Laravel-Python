<?php

namespace App\Http\Controllers;

use App\Models\Tier\QGrade;
use App\Models\Tier\QMaker;
use App\Models\Tier\QModel;
use App\Services\Tier\TierResolver;
use App\Services\Tier\VehicleTypeSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TierFormController extends Controller
{
    /** 画面。メーカー一覧は最初に渡し、車種とグレードは選択のたびに取得する */
    public function index(): View
    {
        $makers = [];
        $dbError = false;

        try {
            $makers = QMaker::with('country')->orderBy('id')->get()->map(fn (QMaker $maker) => [
                'id' => $maker->id,
                'name' => $maker->name,
                'country' => $maker->country?->name ?? 'その他',
                'country_id' => $maker->q_country_id,
            ])->all();
        } catch (QueryException $e) {
            report($e);
            $dbError = true;
        }

        return view('main.tier_form', compact('makers', 'dbError'));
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
