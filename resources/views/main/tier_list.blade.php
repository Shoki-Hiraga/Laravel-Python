<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('components.noindex')
    <title>Tierから車輌を探す</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+JP:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/tier_form.css') }}?v={{ filemtime(public_path('css/tier_form.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/tier_list.css') }}?v={{ filemtime(public_path('css/tier_list.css')) }}">
</head>
<body>
    @include('components.tier_header')

    <main class="tier-list">
        <h2 class="form-title">Tierから車輌を探す</h2>

        @if ($rows === null)
            <p class="form-alert">車種マスタを読み込めませんでした。DB「{{ config('database.connections.'.config('database.default').'.database') }}」に q_countries / q_makers / q_models / q_grades / q_tiers があるか、DBが起動しているかを確認してください。</p>
        @else
            @php($link = fn (array $change) => route('tier_form.list', array_filter(array_merge($filters, $change))))

            <div class="tier-filter">
                <div class="tier-filter__tiers">
                    <a href="{{ $link(['tier' => null]) }}" class="tier-chip @if (! $filters['tier']) active @endif">すべて<small>{{ number_format($counts->sum()) }}</small></a>
                    @foreach (config('tier.labels') as $tier => $label)
                        <a href="{{ $link(['tier' => $tier]) }}" data-tier="{{ $tier }}" class="tier-chip @if ($filters['tier'] === $tier) active @endif">{{ $label }}<small>{{ number_format($counts[$tier] ?? 0) }}</small></a>
                    @endforeach
                </div>

                <form method="get" action="{{ route('tier_form.list') }}" id="filterForm" class="tier-filter__form">
                    <input type="hidden" name="tier" value="{{ $filters['tier'] }}">
                    <select name="maker" id="filterMaker" aria-label="メーカー">
                        <option value="">メーカー：すべて</option>
                        @foreach ($makers as $maker)
                            <option value="{{ $maker->id }}" @selected($filters['maker'] === $maker->id)>{{ $maker->name }}（{{ number_format($maker->total) }}）</option>
                        @endforeach
                    </select>
                    <select name="model" id="filterModel" aria-label="車種" @disabled(! $filters['maker'])>
                        <option value="">{{ $filters['maker'] ? '車種：すべて' : '車種：メーカーを先に選択' }}</option>
                        @foreach ($models as $model)
                            <option value="{{ $model->id }}" @selected($filters['model'] === $model->id)>{{ $model->name }}（{{ number_format($model->total) }}）</option>
                        @endforeach
                    </select>
                    <input type="text" name="q" value="{{ $filters['q'] }}" maxlength="50" autocomplete="off" aria-label="キーワード" placeholder="車種・グレード・型式　例）GT-R　BNR32">
                    <button type="submit">検索</button>
                    @if ($filters['maker'] || $filters['q'] !== '')
                        <a href="{{ route('tier_form.list', array_filter(['tier' => $filters['tier']])) }}" class="tier-filter__clear">条件をクリア</a>
                    @endif
                </form>
            </div>

            <div class="tier-result">
                <p>{{ number_format($rows->total()) }}件@if ($rows->total() > 0)中 {{ number_format($rows->firstItem()) }}〜{{ number_format($rows->lastItem()) }}件を表示@endif</p>
                @include('main.tier_list_pager')
            </div>

            @if ($rows->isEmpty())
                <p class="tier-empty">条件に合う車輌がありません。Tierの設定がない車輌（Tier対象外）は、この一覧には出ません。</p>
            @else
                <div class="tier-table-wrap">
                    <table class="tier-table">
                        <thead>
                            <tr><th>Tier</th><th>メーカー</th><th>車種</th><th>グレード</th><th>世代</th><th>型式</th><th>このTierになる条件</th><th></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td><span class="tier-badge" data-tier="{{ $row->tier }}">{{ $row->label }}</span></td>
                                    <td>{{ $row->maker_name }}</td>
                                    <td>{{ $row->model_name }}</td>
                                    <td class="tier-table__grade">{{ $row->grade_name }}</td>
                                    <td>{{ $row->gen }}</td>
                                    <td>{{ $row->type }}</td>
                                    <td>
                                        @forelse ($row->conditions as $condition)
                                            <span class="tier-cond">{{ $condition }}</span>
                                        @empty
                                            <span class="tier-cond--none">条件なし</span>
                                        @endforelse
                                    </td>
                                    <td><a href="{{ route('tier_form', ['grade' => $row->q_grade_id]) }}" class="tier-table__link">判定する</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="tier-result tier-result--bottom">@include('main.tier_list_pager')</div>
            @endif
        @endif
    </main>

    <script>
        // メーカー・車種は選んだ時点で検索する。空の条件はURLに残さない
        (function () {
            const form = document.getElementById('filterForm');
            if (!form) return;
            const maker = document.getElementById('filterMaker'), model = document.getElementById('filterModel');
            form.addEventListener('submit', () => {
                form.querySelectorAll('input[name], select[name]').forEach(el => { if (!el.value.trim()) el.disabled = true; });
            });
            maker.addEventListener('change', () => { model.value = ''; form.requestSubmit(); });
            model.addEventListener('change', () => form.requestSubmit());
            // ブラウザの「戻る」で戻ったときに、無効化した入力欄を元に戻す
            window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
        })();
    </script>
</body>
</html>
