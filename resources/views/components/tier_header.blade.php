{{-- Tier判定フォーム／Tierから探す の共通ヘッダー --}}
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
<nav class="tier-tabs">
    <a href="{{ route('tier_form') }}" @if (request()->routeIs('tier_form')) class="active" aria-current="page" @endif>車輌からTierを判定</a>
    <a href="{{ route('tier_form.list') }}" @if (request()->routeIs('tier_form.list')) class="active" aria-current="page" @endif>Tierから車輌を探す</a>
</nav>
