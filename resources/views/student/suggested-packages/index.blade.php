@extends('layouts.student-timeline')

@section('title', __('student_timeline.suggested_packages'))

@section('content')
@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
    $packages = $packages ?? collect();
    $entitlementsUrl = Route::has('student.service-entitlements.index')
        ? route('student.service-entitlements.index')
        : route('dashboard');
    $catalogUrl = Route::has('public.service-packages.index')
        ? route('public.service-packages.index')
        : $entitlementsUrl;
    $bookUrl = Route::has('student.learn.index')
        ? route('student.learn.index')
        : route('dashboard');
@endphp

@include('partials.student-timeline-top', [
    'locale' => $locale,
    'pageTitle' => __('student_timeline.suggested_packages'),
    'crumbs' => [
        ['label' => __('student_timeline.school_gate'), 'url' => route('dashboard')],
        ['label' => __('student_timeline.suggested_packages'), 'url' => null],
    ],
    'toolbarView' => 'student.suggested-packages._toolbar',
    'toolbarData' => [
        'entitlementsUrl' => $entitlementsUrl,
        'catalogUrl' => $catalogUrl,
    ],
])

<section class="st-join-hero" aria-label="{{ __('student_timeline.suggested_packages') }}">
    <div class="st-join-hero__copy">
        <p class="st-join-hero__kicker">{{ __('student_timeline.recharge_package') }}</p>
        <h2 class="st-join-hero__title">{{ __('student_timeline.suggested_packages') }}</h2>
        <p class="st-join-hero__meta">{{ __('student_timeline.suggested_packages_hint') }}</p>
    </div>
    <div class="st-join-hero__actions">
        <a href="{{ $entitlementsUrl }}" class="st-pill st-pill--outline">{{ __('student_timeline.nav_progress') }}</a>
        <a href="{{ $bookUrl }}" class="st-pill st-pill--solid st-pill--lg">{{ __('student_timeline.book_with_credits') }}</a>
    </div>
</section>

@if($packages->isNotEmpty())
    <section class="st-pkg-section" aria-label="{{ __('student_timeline.suggested_packages') }}">
        <div class="st-msg-intro">
            <div>
                <h2>{{ __('student_timeline.suggested_packages') }}</h2>
                <p>{{ __('student_timeline.suggested_packages_hint') }}</p>
            </div>
            <a href="{{ $catalogUrl }}" class="st-see">{{ __('student_timeline.see_all') }}</a>
        </div>
        <div class="st-pkg-grid">
            @foreach($packages as $package)
                @php
                    $perks = is_array($package->features) ? $package->features : [];
                    $hoursLabel = $package->units_count
                        ? ($isRtl ? $package->units_count.' حصة' : $package->units_count.' sessions')
                        : null;
                @endphp
                <a href="{{ route('public.service-packages.checkout', $package) }}" class="st-pkg-card {{ $package->is_featured ? 'is-featured' : '' }}">
                    @if(!empty($package->badge))
                        <span class="st-pkg-card__badge">{{ $package->badge }}</span>
                    @endif
                    <h3>{{ $package->name }}</h3>
                    @if($hoursLabel)
                        <p class="st-pkg-card__meta">{{ $hoursLabel }} · {{ $package->sessionMinutes() }} {{ __('student_timeline.minutes') }}</p>
                    @else
                        <p class="st-pkg-card__meta">{{ $package->sessionMinutes() }} {{ __('student_timeline.minutes') }}</p>
                    @endif
                    @if(!empty($package->tagline))
                        <p class="st-pkg-card__valid">{{ $package->tagline }}</p>
                    @else
                        <p class="st-pkg-card__valid">{{ __('student_timeline.valid_for') }} {{ $package->validityLabel() }}</p>
                    @endif
                    <p class="st-pkg-card__price">{{ $package->formattedPrice() }}</p>
                    @if($package->formattedOriginalPrice())
                        <p class="st-pkg-card__old">{{ $package->formattedOriginalPrice() }}</p>
                    @endif
                    <p class="st-pkg-card__unit">{{ $package->formattedPricePerUnit() }} / {{ __('student_timeline.session_unit') }}</p>
                    @if(count($perks) > 0)
                        <ul class="st-pkg-card__perks">
                            @foreach(array_slice($perks, 0, 4) as $perk)
                                <li>{{ is_string($perk) ? $perk : (string) $perk }}</li>
                            @endforeach
                        </ul>
                    @endif
                </a>
            @endforeach
        </div>
    </section>
@else
    <div class="st-empty-panel">
        <h3>{{ __('student_timeline.no_packages_title') }}</h3>
        <p>{{ __('student_timeline.no_packages_hint') }}</p>
        <div class="st-biz-banner__actions">
            <a href="{{ $catalogUrl }}" class="st-pill st-pill--solid">{{ __('student_timeline.see_all') }}</a>
            <a href="{{ $entitlementsUrl }}" class="st-pill st-pill--outline">{{ __('student_timeline.nav_progress') }}</a>
        </div>
    </div>
@endif
@endsection

@section('events')
<div class="st-events__top">
    <h2>{{ __('student_timeline.quick_links') }}</h2>
</div>

<a href="{{ $entitlementsUrl }}" class="st-event-card st-event-card--pink">
    <h3>{{ __('student_timeline.nav_progress') }}</h3>
    <p class="st-event-card__sub">{{ __('student_timeline.credits_use_hint') }}</p>
</a>

<a href="{{ $bookUrl }}" class="st-event-card st-event-card--blue">
    <h3>{{ __('student_timeline.book_with_credits') }}</h3>
    <p class="st-event-card__sub">{{ __('student_timeline.book_hint') }}</p>
</a>

<div class="st-events__see">
    <a href="{{ route('dashboard') }}">{{ __('student_timeline.school_gate') }}</a>
</div>
@endsection