@extends('layouts.mycourses-public')

@section('content')
@php
  $brand = __('landing.nav.brand');
  $isRtl = app()->getLocale() === 'ar';
  $legal = $legal ?? \App\Services\PublicLegalPageSettings::payload('refund');
  $icons = ['list-check', 'ban', 'headset', 'rotate-left', 'wallet', 'file-signature'];
@endphp

<section class="mc-page-hero">
  <div class="mc-container">
    <p class="mc-eyebrow">{{ __('public.refund_page_title') }}</p>
    <h1>
      {{ $isRtl ? 'سياسة الإلغاء والاسترداد في' : 'Cancellation and refunds at' }}
      <span class="mc-contact-hero__accent">{{ $brand }}</span>
    </h1>
    <p class="mc-lead">{{ $legal['hero_sub'] }}</p>
    <div class="mc-hero__actions">
      <a href="{{ route('public.contact') }}" class="mc-btn mc-btn--lg mc-btn--primary">{{ __('public.contact_page_title') }}</a>
      <a href="{{ route('public.pricing') }}" class="mc-btn mc-btn--lg mc-btn--outline">{{ $isRtl ? 'تصفّح الباقات' : 'See packages' }}</a>
    </div>
  </div>
</section>

<section class="mc-section">
  <div class="mc-container">
    <div class="mc-legal-intro">
      <span class="mc-legal-intro__icon" aria-hidden="true"><i class="fas fa-rotate-left"></i></span>
      <p>{!! nl2br(e($legal['intro'])) !!}</p>
    </div>

    <div class="mc-legal-grid" style="margin-top:1.5rem">
      @foreach($legal['sections'] as $i => $section)
        <article class="mc-legal-card {{ $i === count($legal['sections']) - 1 ? 'mc-legal-card--wide' : '' }}">
          <div class="mc-legal-card__head">
            <span class="mc-legal-card__icon" aria-hidden="true"><i class="fas fa-{{ $icons[$i % count($icons)] }}"></i></span>
            <h2>{{ $section['title'] }}</h2>
          </div>
          <p>{!! nl2br(e($section['body'])) !!}</p>
        </article>
      @endforeach
    </div>
  </div>
</section>

<section class="mc-section">
  <div class="mc-container">
    <div class="mc-cta">
      <div>
        <h2>{{ $isRtl ? 'تحتاج مساعدة؟' : 'Need help?' }}</h2>
        <p>{{ $isRtl ? 'فريق حصتك جاهز يوضح لك وضع طلبك خطوة بخطوة.' : 'The Hesetak team can walk you through your request step by step.' }}</p>
      </div>
      <div class="mc-cta__actions">
        <a href="{{ route('public.contact') }}" class="mc-btn mc-btn--lg mc-btn--secondary">{{ __('public.contact_page_title') }}</a>
        <a href="{{ route('public.faq') }}" class="mc-btn mc-btn--lg mc-btn--ghost-on-dark">{{ __('public.faq_page_title') }}</a>
      </div>
    </div>
  </div>
</section>
@endsection
