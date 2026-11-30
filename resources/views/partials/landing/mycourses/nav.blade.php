@php
    use App\Models\AcademicYear;
    use App\Models\ServicePackage;

    $isRtl = $isRtl ?? (app()->getLocale() === 'ar');
    $packageCartCount = (int) \App\Services\PackageCart::count();
    $langSwitch = $langSwitch ?? fn (string $lang) => request()->fullUrlWithQuery(array_merge(request()->query(), ['lang' => $lang]));
    $mcActive = $mcActive ?? ($laslesNavActive ?? '');
    $navInstructors = $mcActive === 'instructors' || request()->routeIs('public.instructors*');
    $navCurricula = $mcActive === 'curricula' || request()->routeIs('public.curricula*');
    $navCourses = $mcActive === 'courses' || request()->routeIs('public.courses*');
    $navPricing = $mcActive === 'pricing' || request()->routeIs('public.pricing');
    $navTeachers = $mcActive === 'for-teachers' || request()->routeIs('public.for-teachers');
    $navPricingYears = AcademicYear::query()->publicCatalog()->ordered()->get(['id', 'name', 'slug']);
    $navDiversePackage = ServicePackage::query()->storefront()->ordered()->first()
        ?? ServicePackage::query()->storefront()->first();
    $navDiverseUrl = $navDiversePackage
        ? route('public.package-booking.teachers', $navDiversePackage)
        : route('public.service-packages.index', ['catalog' => 1]).'#private-builder';
    $navRoutePackage = request()->route('servicePackage');
    $navRoutePackageId = $navRoutePackage instanceof ServicePackage
        ? (int) $navRoutePackage->id
        : (int) $navRoutePackage;
    $navDiverseActive = $navDiversePackage
        && request()->routeIs('public.package-booking.teachers')
        && $navRoutePackageId === (int) $navDiversePackage->id;
@endphp
@include('partials.landing.mycourses.topbar')
<header class="mc-nav" id="mc-nav">
  <div class="mc-container mc-nav__inner">
    @include('partials.landing.mycourses.brand')

    <nav class="mc-nav__links" aria-label="{{ __('landing.nav.main_nav') }}">
      <a href="{{ route('public.instructors.index') }}" class="{{ $navInstructors ? 'is-active' : '' }}">{{ __('landing.mc.nav.instructors') }}</a>
      <a href="{{ route('public.curricula') }}" class="{{ $navCurricula ? 'is-active' : '' }}">{{ __('landing.mc.nav.curricula') }}</a>
      <a href="{{ route('public.courses') }}" class="{{ $navCourses ? 'is-active' : '' }}">{{ __('landing.mc.nav.courses') }}</a>
      <div class="mc-nav__dropdown {{ $navPricing ? 'is-active' : '' }}">
        <button
          type="button"
          class="mc-nav__drop-btn {{ $navPricing ? 'is-active' : '' }}"
          aria-expanded="false"
          aria-haspopup="true"
          aria-controls="mc-nav-pricing-menu"
          id="mc-nav-pricing-trigger"
        >
          {{ __('landing.mc.nav.pricing') }}
          <i class="fas fa-chevron-down mc-nav__drop-chevron" aria-hidden="true"></i>
        </button>
        <div class="mc-nav__drop-menu" id="mc-nav-pricing-menu" role="menu" aria-labelledby="mc-nav-pricing-trigger">
          <a href="{{ route('public.pricing') }}#mc-pricing-storefront" role="menuitem" class="{{ $navPricing && ! request()->query('year') ? 'is-on' : '' }}">{{ __('public.pricing_filter_all_stages') }}</a>
          @foreach($navPricingYears as $navYear)
            <a
              href="{{ route('public.pricing', ['year' => $navYear->id]) }}#mc-pricing-storefront"
              role="menuitem"
              class="{{ $navPricing && (int) request()->query('year') === (int) $navYear->id ? 'is-on' : '' }}"
            >{{ \App\Support\LocalizedCatalogLabel::text($navYear->name) }}</a>
          @endforeach
        </div>
      </div>
      <a href="{{ $navDiverseUrl }}" class="{{ $navDiverseActive ? 'is-active' : '' }}">{{ __('public.pricing_diverse_cta') }}</a>
      <a href="{{ route('public.search') }}" class="{{ request()->routeIs('public.search') ? 'is-active' : '' }}" aria-label="{{ __('landing.nav.search') }}"><i class="fas fa-search" aria-hidden="true"></i> {{ __('landing.nav.search') }}</a>
      @if(! auth()->check() || (! auth()->user()?->isStudent() && ! auth()->user()?->isParent()))
        <a href="{{ route('public.for-teachers') }}" class="{{ $navTeachers ? 'is-active' : '' }}">{{ __('landing.mc.nav.for_teachers') }}</a>
      @endif
    </nav>

    <div class="mc-nav__actions">
      <a href="{{ route('public.package-cart.index') }}" class="mc-nav__cart" aria-label="{{ __('landing.nav.package_cart') }}" title="{{ __('landing.nav.cart') }}" style="position:relative;display:inline-flex;align-items:center;justify-content:center;width:2.35rem;height:2.35rem;border-radius:999px;color:inherit;text-decoration:none">
        <i class="fas fa-shopping-cart" aria-hidden="true"></i>
        @if($packageCartCount > 0)
          <span class="mc-nav__cart-badge" style="position:absolute;top:-2px;inset-inline-end:-2px;min-width:1.1rem;height:1.1rem;padding:0 .25rem;border-radius:999px;background:var(--mc-gold,#C9952A);color:#fff;font-size:.65rem;font-weight:700;line-height:1.1rem;text-align:center">{{ $packageCartCount > 99 ? '99+' : $packageCartCount }}</span>
        @endif
      </a>
      @auth
        @include('partials.landing.mycourses.user-menu')
      @else
        <a href="{{ route('login') }}" class="mc-btn mc-btn--md mc-btn--ghost mc-nav__cta-desktop">{{ __('landing.nav.login') }}</a>
        <a href="{{ route('register') }}" class="mc-btn mc-btn--md mc-btn--primary mc-nav__cta-desktop">{{ __('landing.nav.register') }}</a>
      @endauth
      <div class="mc-lang" role="group" aria-label="{{ __('landing.nav.language') }}">
        <a href="{{ $langSwitch('ar') }}" class="{{ $isRtl ? 'is-on' : '' }}" hreflang="ar">{{ __('landing.nav.lang_ar') }}</a>
        <a href="{{ $langSwitch('en') }}" class="{{ ! $isRtl ? 'is-on' : '' }}" hreflang="en">EN</a>
      </div>
      <button type="button" class="mc-nav__toggle" id="mc-nav-toggle" aria-expanded="false" aria-controls="mc-nav-drawer" aria-label="{{ __('landing.nav.mobile_menu') }}">
        <span class="mc-nav__burger" aria-hidden="true"><i></i><i></i><i></i></span>
      </button>
    </div>
  </div>
</header>

<div class="mc-drawer" id="mc-nav-drawer" hidden aria-hidden="true">
  <button type="button" class="mc-drawer__backdrop" data-mc-drawer-close tabindex="-1" aria-label="{{ __('landing.nav.close_menu') }}"></button>
  <aside class="mc-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="mc-drawer-title">
    <div class="mc-drawer__head">
      @include('partials.landing.mycourses.brand', ['brandId' => 'mc-drawer-title'])
      <button type="button" class="mc-drawer__close" data-mc-drawer-close aria-label="{{ __('landing.nav.close_menu') }}">
        <span aria-hidden="true">×</span>
      </button>
    </div>

    <nav class="mc-drawer__nav" aria-label="{{ __('landing.nav.mobile_menu') }}">
      <a href="{{ route('public.instructors.index') }}" class="{{ $navInstructors ? 'is-active' : '' }}">{{ __('landing.mc.nav.instructors') }}</a>
      <a href="{{ route('public.curricula') }}" class="{{ $navCurricula ? 'is-active' : '' }}">{{ __('landing.mc.nav.curricula') }}</a>
      <a href="{{ route('public.courses') }}" class="{{ $navCourses ? 'is-active' : '' }}">{{ __('landing.mc.nav.courses') }}</a>
      <details class="mc-drawer__group" {{ $navPricing ? 'open' : '' }}>
        <summary class="{{ $navPricing ? 'is-active' : '' }}">{{ __('landing.mc.nav.pricing') }}</summary>
        <a href="{{ route('public.pricing') }}#mc-pricing-storefront" class="{{ $navPricing && ! request()->query('year') ? 'is-active' : '' }}">{{ __('public.pricing_filter_all_stages') }}</a>
        @foreach($navPricingYears as $navYear)
          <a
            href="{{ route('public.pricing', ['year' => $navYear->id]) }}#mc-pricing-storefront"
            class="mc-drawer__sublink {{ $navPricing && (int) request()->query('year') === (int) $navYear->id ? 'is-active' : '' }}"
          >{{ \App\Support\LocalizedCatalogLabel::text($navYear->name) }}</a>
        @endforeach
      </details>
      <a href="{{ $navDiverseUrl }}" class="{{ $navDiverseActive ? 'is-active' : '' }}">{{ __('public.pricing_diverse_cta') }}</a>
      <a href="{{ route('public.search') }}" class="{{ request()->routeIs('public.search') ? 'is-active' : '' }}">{{ __('landing.nav.search') }}</a>
      <a href="{{ route('public.package-cart.index') }}" class="{{ request()->routeIs('public.package-cart.*') ? 'is-active' : '' }}">
        <i class="fas fa-shopping-cart" aria-hidden="true"></i>
        {{ __('landing.nav.cart') }}
        @if($packageCartCount > 0) ({{ $packageCartCount > 99 ? '99+' : $packageCartCount }}) @endif
      </a>
      @if(! auth()->check() || (! auth()->user()?->isStudent() && ! auth()->user()?->isParent()))
        <a href="{{ route('public.for-teachers') }}" class="{{ $navTeachers ? 'is-active' : '' }}">{{ __('landing.mc.nav.for_teachers') }}</a>
      @endif
      <a href="{{ route('public.for-students') }}">{{ __('landing.mc.nav.for_students') }}</a>
      <a href="{{ route('public.how') }}">{{ __('landing.mc.nav.how') }}</a>
      <a href="{{ route('public.faq') }}">{{ __('landing.mc.nav.faq') }}</a>
      <a href="{{ route('public.contact') }}">{{ __('landing.mc.nav.contact') }}</a>
    </nav>

    <div class="mc-drawer__foot">
      <div class="mc-drawer__actions">
        @auth
          @php
            $drawerUser = auth()->user();
            $drawerAvatar = $drawerUser?->profile_image_url;
            $drawerName = trim((string) ($drawerUser?->name ?? ''));
            $drawerInitials = collect(preg_split('/\s+/u', $drawerName) ?: [])
                ->filter()
                ->take(2)
                ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
                ->implode('') ?: __('landing.nav.user_initial_fallback');
          @endphp
          <div class="mc-drawer__user">
            <span class="mc-user-menu__avatar mc-user-menu__avatar--lg" aria-hidden="true">
              @if($drawerAvatar)
                <img src="{{ $drawerAvatar }}" alt="" width="48" height="48" decoding="async">
              @else
                <span class="mc-user-menu__initials">{{ $drawerInitials }}</span>
              @endif
            </span>
            <div>
              <p class="mc-drawer__user-name">{{ $drawerName !== '' ? $drawerName : __('landing.nav.brand') }}</p>
              @if(!empty($drawerUser->email))
                <p class="mc-drawer__user-email" dir="ltr">{{ $drawerUser->email }}</p>
              @endif
            </div>
          </div>
          <a href="{{ route('dashboard') }}" class="mc-btn mc-btn--md mc-btn--primary">{{ __('landing.nav.dashboard') }}</a>
          <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit" class="mc-btn mc-btn--md mc-btn--soft" style="width:100%;justify-content:center">{{ __('landing.nav.logout') }}</button>
          </form>
        @else
          <a href="{{ route('login') }}" class="mc-btn mc-btn--md mc-btn--soft">{{ __('landing.nav.login') }}</a>
          <a href="{{ route('register') }}" class="mc-btn mc-btn--md mc-btn--secondary">{{ __('landing.nav.register') }}</a>
        @endauth
      </div>
    </div>
  </aside>
</div>
