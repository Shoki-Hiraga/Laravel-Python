<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('components.noindex')
    <title>Tier判定フォーム</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+JP:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/tier_form.css') }}?v={{ filemtime(public_path('css/tier_form.css')) }}">
</head>
<body>
    <header class="site-header">
        <div class="logo"><img src="{{ asset('images/tier_form/logo.png') }}" alt="CURRENT" width="97" height="38"></div>
        <div class="header-right">
            <div class="operator">運営：カレント<br>自動車株式会社</div>
            <div class="tel">
                <div class="tel-num">0120-389-777</div>
                <div class="tel-time">受付時間9:00〜22:00(年中無休)</div>
            </div>
        </div>
    </header>

    <main class="main-form">
        <h2 class="form-title">Tier判定フォーム</h2>

        @if ($dbError)
            <p class="form-alert">車種マスタを読み込めませんでした。DB「{{ config('database.connections.'.config('database.default').'.database') }}」に q_countries / q_makers / q_models / q_grades / q_tiers があるか、DBが起動しているかを確認してください。</p>
        @endif

        <form class="form-list" onsubmit="return false;" novalidate>
            <div class="f-block">
                <div class="f-label"><span class="badge badge-required">必須</span><label id="label-maker">メーカー名</label></div>
                <div class="pick" id="pick-maker" data-pick="maker" role="button" tabindex="0" aria-labelledby="label-maker"><span class="pick__text">選択してください</span><span class="pick__clear" title="クリア">×</span></div>
            </div>
            <div class="f-block">
                <div class="f-label"><span class="badge badge-required">必須</span><label id="label-model">車種名</label></div>
                <div class="pick" id="pick-model" data-pick="model" role="button" tabindex="0" aria-labelledby="label-model"><span class="pick__text">選択してください</span><span class="pick__clear" title="クリア">×</span></div>
            </div>
            <div class="f-block">
                <div class="f-label"><span class="badge badge-required">必須</span><label id="label-grade">グレード</label></div>
                <div class="pick" id="pick-grade" data-pick="grade" role="button" tabindex="0" aria-labelledby="label-grade"><span class="pick__text">選択してください</span><span class="pick__clear" title="クリア">×</span></div>
            </div>
            <div class="f-block">
                <div class="f-label"><span class="badge badge-optional">任意</span><label for="type">型式</label></div>
                <input type="text" id="type" autocomplete="off" maxlength="50" placeholder="例）BNR32">
                <button type="button" class="type-search-btn" id="typeSearchBtn">型式から車輌を探す</button>
                <p class="f-help" id="typeHint" style="display:none">グレードの型式を自動入力しました（変更できます）</p>
            </div>
            <div class="f-row">
                <div class="f-block">
                    <div class="f-label"><span class="badge badge-required">必須</span><label id="label-year">年式</label></div>
                    <div class="pick" id="pick-year" data-pick="year" role="button" tabindex="0" aria-labelledby="label-year"><span class="pick__text">選択してください</span><span class="pick__clear" title="クリア">×</span></div>
                </div>
                <div class="f-block">
                    <div class="f-label"><span class="badge badge-required">必須</span><label for="mileage">走行距離(km)</label></div>
                    <input type="text" id="mileage" inputmode="numeric" pattern="[0-9]*" maxlength="8" autocomplete="off" placeholder="例）50000">
                </div>
            </div>
            <div class="f-row">
                <div class="f-block">
                    <div class="f-label"><span class="badge badge-optional">任意</span><label for="transmission">AT /MT</label></div>
                    <select id="transmission">
                        <option value="">選択してください</option>
                        <option value="AT">AT</option>
                        <option value="MT">MT</option>
                    </select>
                </div>
                <div class="f-block">
                    <div class="f-label"><span class="badge badge-optional">任意</span><label for="handle">ハンドル位置（輸入車のみ）</label></div>
                    <select id="handle">
                        <option value="">選択してください</option>
                        <option value="右">右</option>
                        <option value="左">左</option>
                    </select>
                </div>
            </div>
        </form>
    </main>

    {{-- Tier表示（画面下部固定）。グレードまで選択されたら表示し、年式などの入力で絞り込む --}}
    <aside class="tier-cta" id="tierCta" aria-live="polite" role="status">
        <div class="tier-cta__inner">
            <div class="tier-cta__flag">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 21V4M5 4h12l-2.5 4.5L17 13H5"/></svg>
                <span class="tier-cta__name"><span id="tierName"></span><span class="tier-cta__cond" id="tierCond">条件付き</span></span>
            </div>
            <div class="tier-cta__text">
                <span class="tier-cta__label">選択中の車両</span>
                <span class="tier-cta__vehicle" id="tierVehicle"></span>
                <span class="tier-cta__note" id="tierNote"></span>
            </div>
        </div>
    </aside>

    {{-- 選択モーダル（メーカー→車種→グレード／型式検索／年式） --}}
    <div class="cm" id="cm" aria-hidden="true">
        <div class="cm__overlay" id="cmOverlay"></div>
        <div class="cm__content" role="dialog" aria-modal="true" aria-labelledby="cmTitle">
            <div class="cm__close" id="cmClose" role="button" aria-label="閉じる"><svg viewBox="0 0 24 24"><path d="M13.46,12L19,17.54V19H17.54L12,13.46L6.46,19H5V17.54L10.54,12L5,6.46V5H6.46L12,10.54L17.54,5H19V6.46L13.46,12Z"/></svg></div>
            <div class="cm__head">
                <div class="cm__back" id="cmBack" role="button" aria-label="戻る"><svg viewBox="8 6 7 12"><path d="M15.41,16.58L10.83,12L15.41,7.41L14,6L8,12L14,18L15.41,16.58Z"/></svg></div>
                <h3 class="cm__title" id="cmTitle"></h3>
            </div>
            <div class="cm__scroll" id="cmScroll">
                <div class="cm__search"><svg viewBox="0 0 24 24"><path d="M15.5 14h-.79l-.28-.27A6.471 6.471 0 0016 9.5 6.5 6.5 0 109.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/></svg><input type="text" id="cmSearch" autocomplete="off" maxlength="50" aria-labelledby="cmTitle"></div>
                <div class="cm__chips" id="cmChips"></div>
                <div id="cmList"></div>
            </div>
            <div class="cm__foot" id="cmFoot"><div class="cm__unknown" id="cmUnknown" role="button" tabindex="0">年式がわからない場合はこちら</div></div>
        </div>
    </div>

    <script>
        window.TIER_FORM = {
            baseUrl: @json(route('tier_form')),
            makers: @json($makers),
        };
    </script>
    <script src="{{ asset('js/tier_form.js') }}?v={{ filemtime(public_path('js/tier_form.js')) }}"></script>
</body>
</html>
