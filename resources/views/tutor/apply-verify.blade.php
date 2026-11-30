@php
  $locale = app()->getLocale();
  $isRtl = $locale === 'ar';
  $brand = __('landing.nav.brand');
  $mcCss = public_path('css/landing/mycourses.css');
  $mcVer = is_file($mcCss) ? (string) filemtime($mcCss) : (string) time();
  $mcActive = 'for-teachers';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5, user-scalable=yes">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ $isRtl ? 'تحقق البريد والجوال' : 'Verify email & phone' }} · {{ $brand }}</title>
  <meta name="theme-color" content="#1E4E8C">
  <link rel="canonical" href="{{ route('public.tutor.apply.verify') }}">
  @include('partials.favicon-links')
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="{{ route('assets.landing.css', ['sheet' => 'mycourses']) }}?v={{ $mcVer }}">
  @include('partials.figma-capture-head')
</head>
<body class="mc-body mc-body--ta">
@include('partials.landing.mycourses.nav')

<main class="mc-ta">
  <div class="mc-container mc-ta__layout">
    <aside class="mc-ta-aside" aria-labelledby="mc-ta-aside-title">
      <p class="mc-eyebrow">{{ $isRtl ? 'للمعلمين' : 'For teachers' }}</p>
      <h1 id="mc-ta-aside-title">{{ $isRtl ? 'تحقق من بياناتك' : 'Verify your contact details' }}</h1>
      <p class="mc-ta-aside__lead">
        {{ $isRtl
          ? 'قبل إكمال ملفك نحتاج تأكيد البريد الإلكتروني ورقم الجوال اللذين سجّلتهما.'
          : 'Before you complete your profile we need to confirm the email and phone you registered.' }}
      </p>
      <ol class="mc-ta-steps" aria-label="{{ $isRtl ? 'خطوات التقديم' : 'Application steps' }}">
        <li class="is-done"><span>1</span>{{ $isRtl ? 'إنشاء الحساب' : 'Create account' }}</li>
        <li class="is-on"><span>2</span>{{ $isRtl ? 'تحقق البريد والجوال' : 'Verify contacts' }}</li>
        <li><span>3</span>{{ $isRtl ? 'بياناتك ومستنداتك' : 'Profile & documents' }}</li>
      </ol>
    </aside>

    <section class="mc-ta-main" aria-labelledby="mc-ta-form-title">
      @if(session('success'))
        <div class="mc-ta-alert is-ok" role="status">{{ session('success') }}</div>
      @endif
      @if(session('phone_otp_warning'))
        <div class="mc-ta-alert" role="alert">{{ session('phone_otp_warning') }}</div>
      @endif
      @if(session('error'))
        <div class="mc-ta-alert is-err" role="alert">{{ session('error') }}</div>
      @endif

      <div class="mc-ta-card">
        <header class="mc-ta-card__head">
          <p class="mc-ta-card__step">{{ $isRtl ? 'التحقق' : 'Verification' }}</p>
          <h2 id="mc-ta-form-title">{{ $isRtl ? 'أدخل رمزَي التحقق' : 'Enter verification codes' }}</h2>
          <p>{{ $isRtl
            ? 'أرسلنا رمزاً من 6 أرقام إلى بريدك '.e($application->email).' ورقمك '.e($application->phone ?? '').'. الرمز صالح 30 دقيقة.'
            : 'We sent a 6-digit code to '.e($application->email).' and your phone '.e($application->phone ?? '').'. Valid for 30 minutes.' }}</p>
        </header>

        <form method="POST" action="{{ route('public.tutor.apply.verify.store') }}" class="mc-ta-form" id="tutorApplyVerifyForm">
          @csrf
          <div class="mc-ta-grid">
            <div class="mc-ta-field">
              <label for="email_otp">{{ $isRtl ? 'رمز البريد' : 'Email code' }} @if($emailVerified)<span class="mc-ta-ok">✓</span>@endif</label>
              <input class="mc-input" id="email_otp" type="text" name="email_otp" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" placeholder="000000" @if($emailVerified) disabled @endif value="{{ old('email_otp') }}">
              @error('email_otp')<p class="mc-ta-err">{{ $message }}</p>@enderror
            </div>
            <div class="mc-ta-field">
              <label for="phone_otp">{{ $isRtl ? 'رمز الجوال (واتساب)' : 'Phone code (WhatsApp)' }} @if($phoneVerified)<span class="mc-ta-ok">✓</span>@endif</label>
              <input class="mc-input" id="phone_otp" type="text" name="phone_otp" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" placeholder="000000" @if($phoneVerified) disabled @endif value="{{ old('phone_otp') }}">
              @error('phone_otp')<p class="mc-ta-err">{{ $message }}</p>@enderror
            </div>
          </div>
          @if(! $emailVerified || ! $phoneVerified)
            <div class="mc-ta-actions">
              <button type="submit" class="mc-btn mc-btn--md mc-btn--primary">{{ $isRtl ? 'تأكيد الرموز' : 'Confirm codes' }}</button>
            </div>
          @else
            <div class="mc-ta-actions">
              <a href="{{ route('public.tutor.apply.profile') }}" class="mc-btn mc-btn--md mc-btn--primary">{{ $isRtl ? 'متابعة الملف' : 'Continue to profile' }}</a>
            </div>
          @endif
        </form>

        <div class="mc-ta-resend" style="display:flex;flex-wrap:wrap;gap:16px;margin-top:12px">
          @unless($emailVerified)
            <form method="POST" action="{{ route('public.tutor.apply.verify.resend_email') }}">
              @csrf
              <button type="submit" class="mc-link-btn">{{ $isRtl ? 'إعادة إرسال رمز البريد' : 'Resend email code' }}</button>
            </form>
          @endunless
          @unless($phoneVerified)
            <form method="POST" action="{{ route('public.tutor.apply.verify.resend_phone') }}">
              @csrf
              <button type="submit" class="mc-link-btn">{{ $isRtl ? 'إعادة إرسال رمز الجوال' : 'Resend phone code' }}</button>
            </form>
          @endunless
        </div>

        @if(config('app.debug'))
          <p class="mc-ta-card__hint" style="margin-top:16px;font-size:12px;color:#6B7A93">{{ $isRtl ? 'وضع التطوير: رموز الجوال قد تُسجَّل في السجلات.' : 'Debug: phone codes may appear in logs.' }}</p>
        @endif
      </div>
    </section>
  </div>
</main>

@include('partials.landing.mycourses.footer')
</body>
</html>