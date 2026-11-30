@php
    $entitlementsUrl = $entitlementsUrl ?? route('dashboard');
    $catalogUrl = $catalogUrl ?? $entitlementsUrl;
@endphp
<div class="st-top__row st-top__row--secondary">
    <p class="st-top__count">{{ __('student_timeline.suggested_packages_hint') }}</p>
    <div class="st-top__chips">
        <a href="{{ $entitlementsUrl }}" class="st-chip">{{ __('student_timeline.nav_progress') }}</a>
        <a href="{{ $catalogUrl }}" class="st-chip is-active">{{ __('student_timeline.see_all') }}</a>
    </div>
</div>