@php
  $googleLabel = $googleLabel ?? __('auth.continue_with_google');
@endphp
@if(config('services.google.client_id') && config('services.google.client_secret'))
  <div class="lasles-auth-or" aria-hidden="true"><span>{{ __('auth.or') }}</span></div>
  <a href="{{ route('auth.google.redirect') }}" class="lasles-auth-google" aria-label="{{ __('auth.login_google_aria') }}">
    <i class="fab fa-google" aria-hidden="true"></i>
    <span>{{ $googleLabel }}</span>
  </a>
@endif