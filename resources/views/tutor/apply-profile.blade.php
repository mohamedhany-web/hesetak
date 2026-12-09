@php
  $locale = app()->getLocale();
  $isRtl = $locale === 'ar';
  $brand = __('landing.nav.brand');
  $application = $application ?? null;
  $form = $form ?? null;
  $fields = $fields ?? collect();
  $oldAnswers = old('answers', []);
  $saved = is_array($application->answers ?? null) ? $application->answers : [];
  $mcCss = public_path('css/landing/mycourses.css');
  $mcVer = is_file($mcCss) ? (string) filemtime($mcCss) : (string) time();
  $mcActive = 'for-teachers';
  $inGroup = false;
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5, user-scalable=yes">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ $form->title ?? ($isRtl ? 'إكمال بيانات المعلم' : 'Complete teacher profile') }} · {{ $brand }}</title>
  <meta name="robots" content="noindex">
  <meta name="theme-color" content="#1E4E8C">
  @include('partials.favicon-links')
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700;800&family=Lato:wght@400;700;900&family=Rubik:wght@400;500;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="{{ route('assets.landing.css', ['sheet' => 'mycourses']) }}?v={{ $mcVer }}">
</head>
<body class="mc-body mc-body--ta">
@include('partials.landing.mycourses.nav')

<main class="mc-ta">
  <div class="mc-container mc-ta__layout mc-ta__layout--profile">
    <aside class="mc-ta-aside" aria-labelledby="mc-ta-aside-title">
      <p class="mc-eyebrow">{{ $isRtl ? 'للمعلمين' : 'For teachers' }}</p>
      <h1 id="mc-ta-aside-title">{{ $isRtl ? 'أكمل ملفك للمراجعة' : 'Complete your profile' }}</h1>
      <p class="mc-ta-aside__lead">
        {{ $form->description ?: ($isRtl
          ? 'أدخل بياناتك الشخصية والمستندات بدقة. الإدارة تراجع الطلب قبل تفعيل لوحة المعلم.'
          : 'Enter personal details and documents carefully. Admin reviews before unlocking the instructor dashboard.') }}
      </p>
      <ol class="mc-ta-steps" aria-label="{{ $isRtl ? 'خطوات التقديم' : 'Application steps' }}">
        <li class="is-done"><span>1</span>{{ $isRtl ? 'إنشاء الحساب' : 'Create account' }}</li>
        <li class="is-on"><span>2</span>{{ $isRtl ? 'بياناتك ومستنداتك' : 'Profile & documents' }}</li>
        <li><span>3</span>{{ $isRtl ? 'مراجعة ثم تفعيل' : 'Review then activate' }}</li>
      </ol>
      @if($user ?? null)
        <div class="mc-ta-aside__account">
          <span>{{ $isRtl ? 'مسجّل كـ' : 'Signed in as' }}</span>
          <strong>{{ $user->name }}</strong>
          <em dir="ltr">{{ $user->email }}</em>
        </div>
      @endif
    </aside>

    <section class="mc-ta-main" aria-labelledby="mc-ta-form-title">
      @if(session('success'))
        <div class="mc-ta-alert is-ok" role="status">{{ session('success') }}</div>
      @endif
      @if(session('error'))
        <div class="mc-ta-alert is-err" role="alert">{{ session('error') }}</div>
      @endif
      @error('form')
        <div class="mc-ta-alert is-err" role="alert">{{ $message }}</div>
      @enderror
      @error('intro_video')
        <div class="mc-ta-alert is-err" role="alert">{{ $message }}</div>
      @enderror
      @error('phone')
        <div class="mc-ta-alert is-err" role="alert">{{ $message }}</div>
      @enderror

      <div class="mc-ta-card">
        <header class="mc-ta-card__head">
          <p class="mc-ta-card__step">{{ $isRtl ? 'الخطوة 2 من 2' : 'Step 2 of 2' }}</p>
          <h2 id="mc-ta-form-title">{{ $form->title ?? ($isRtl ? 'بيانات المعلم' : 'Teacher details') }}</h2>
          <p>{{ $isRtl
            ? 'الحقول المطلوبة معلّمة بعلامة *. ارفع المستندات بصيغة واضحة.'
            : 'Required fields are marked *. Upload clear document files.' }}</p>
        </header>

        <p id="tutorApplyAutosaveStatus" class="mc-ta-autosave" role="status" aria-live="polite" hidden></p>

        <form method="POST" action="{{ route('public.tutor.apply.profile.store') }}" enctype="multipart/form-data" class="mc-ta-form" id="tutorApplyProfileForm">
          @csrf

          @forelse($fields as $field)
            @if($field->isSection())
              @if($inGroup)
                  </div>
                </div>
                @php $inGroup = false; @endphp
              @endif
              <div class="mc-ta-section">
                <h3>{{ $field->label }}</h3>
                @if($field->help_text)
                  <p>{{ $field->help_text }}</p>
                @endif
              </div>
            @else
              @unless($inGroup)
                <div class="mc-ta-panel">
                  <div class="mc-ta-grid">
                @php $inGroup = true; @endphp
              @endunless
              @include('partials.landing.mycourses.tutor-apply-field', compact('field', 'saved', 'oldAnswers', 'application', 'isRtl'))
            @endif
          @empty
            <div class="mc-ta-alert is-info">
              {{ $isRtl
                ? 'لا توجد حقول نموذج منشورة حالياً. تواصل مع الإدارة.'
                : 'No published form fields yet. Please contact support.' }}
            </div>
          @endforelse

          @if($inGroup)
              </div>
            </div>
          @endif

          @php
            $selectedYearIds = array_map('strval', old('academic_year_ids', $application->academic_year_ids ?? []));
            $selectedGradeIds = array_map('strval', old('academic_grade_ids', $application->academic_grade_ids ?? []));
            $gradesByYear = $gradesByYear ?? [];
            $yearNames = collect($yearOptions ?? [])->mapWithKeys(fn ($year) => [(string) $year['id'] => $year['name']]);
          @endphp
          <div class="mc-ta-section">
            <h3>{{ $isRtl ? 'التخصص (إلزامي)' : 'Specialty (required)' }}</h3>
            <p>{{ $isRtl
              ? 'اختر المواد، المرحلة، الصفوف، ونوع المنهج الذي ستدرّسه.'
              : 'Select subjects, stages, grades, and curriculum types you will teach.' }}</p>
          </div>
          <div class="mc-ta-panel" x-data="{
            selectedYears: @js($selectedYearIds),
            selectedGrades: @js($selectedGradeIds),
            map: @js($gradesByYear),
            yearNames: @js($yearNames),
            gradesFor(yearId) { return this.map[String(yearId)] || []; },
            yearHasGrades(yearId) { return this.gradesFor(yearId).length > 0; },
            get visibleGradeYears() { return this.selectedYears.filter((id) => this.yearHasGrades(id)); },
            pruneGrades() {
              const allowed = this.visibleGradeYears.flatMap((id) => this.gradesFor(id).map((g) => String(g.id)));
              this.selectedGrades = this.selectedGrades.filter((id) => allowed.includes(String(id)));
            }
          }" x-init="pruneGrades()">
            <div class="mc-ta-grid">
              <div class="mc-ta-field is-wide">
                <label>{{ $isRtl ? 'المواد' : 'Subjects' }} <span class="mc-ta-req">*</span></label>
                @php $subjectCount = count($subjectOptions ?? []); @endphp
                @if($subjectCount > 6)
                  <p class="mc-ta-scroll-hint">
                    <i class="fas fa-arrows-up-down" aria-hidden="true"></i>
                    {{ $isRtl
                        ? 'القائمة فيها '.$subjectCount.' مادة — مرّر داخلها لعرض باقي المواد واختر كل ما تدرّسه.'
                        : $subjectCount.' subjects — scroll inside the list to see them all and tick every one you teach.' }}
                  </p>
                @endif
                <div class="mc-ta-choices mc-ta-choices--scroll">
                  @forelse(($subjectOptions ?? []) as $opt)
                    <label class="mc-ta-choice">
                      <input type="checkbox" name="teaching_subject_ids[]" value="{{ $opt['id'] }}"
                        @checked(in_array($opt['id'], old('teaching_subject_ids', $application->teaching_subject_ids ?? []), false))>
                      <span>{{ $opt['name'] }}@if(!empty($opt['year_name'])) <em>({{ $opt['year_name'] }})</em>@endif</span>
                    </label>
                  @empty
                    <p class="mc-ta-help">{{ $isRtl ? 'لا توجد مواد معرفة بعد.' : 'No subjects configured.' }}</p>
                  @endforelse
                </div>
                @error('specialty')<p class="mc-ta-err">{{ $message }}</p>@enderror
                @error('teaching_subject_ids')<p class="mc-ta-err">{{ $message }}</p>@enderror
              </div>
              <div class="mc-ta-field is-wide">
                <label>{{ $isRtl ? 'المراحل التي تدرّسها' : 'Stages you teach' }} <span class="mc-ta-req">*</span></label>
                <div class="mc-ta-choices">
                  @forelse(($yearOptions ?? []) as $opt)
                    <label class="mc-ta-choice">
                      <input type="checkbox" name="academic_year_ids[]" value="{{ $opt['id'] }}"
                        x-model="selectedYears" @change="pruneGrades()">
                      <span>{{ $opt['name'] }}</span>
                    </label>
                  @empty
                    <p class="mc-ta-help">{{ $isRtl ? 'لا توجد مراحل نشطة بعد.' : 'No active stages yet.' }}</p>
                  @endforelse
                </div>
                @error('academic_year_ids')<p class="mc-ta-err">{{ $message }}</p>@enderror
              </div>
              <div class="mc-ta-field is-wide" x-show="visibleGradeYears.length > 0" x-cloak>
                <label>{{ $isRtl ? 'الصفوف التي تدرّسها' : 'Grades you teach' }} <span class="mc-ta-req">*</span></label>
                <p class="mc-ta-help">{{ $isRtl ? 'تظهر صفوف المرحلة بعد اختيارها.' : 'Grades appear after you pick a stage.' }}</p>
                <template x-for="yearId in visibleGradeYears" :key="yearId">
                  <div class="mc-ta-grade-group">
                    <p class="mc-ta-grade-group__title" x-text="yearNames[yearId] || ''"></p>
                    <div class="mc-ta-choices">
                      <template x-for="grade in gradesFor(yearId)" :key="grade.id">
                        <label class="mc-ta-choice">
                          <input type="checkbox" name="academic_grade_ids[]" :value="String(grade.id)" x-model="selectedGrades">
                          <span x-text="grade.name"></span>
                        </label>
                      </template>
                    </div>
                  </div>
                </template>
                @error('academic_grade_ids')<p class="mc-ta-err">{{ $message }}</p>@enderror
              </div>
              <div class="mc-ta-field is-wide">
                <label>{{ $isRtl ? 'أنواع المناهج' : 'Curriculum types' }} <span class="mc-ta-req">*</span></label>
                <div class="mc-ta-choices">
                  @foreach(($curriculumOptions ?? []) as $key => $meta)
                    <label class="mc-ta-choice">
                      <input type="checkbox" name="curriculum_types[]" value="{{ $key }}"
                        @checked(in_array($key, old('curriculum_types', $application->curriculum_types ?? []), true))>
                      <span>{{ $meta['label'] ?? $key }}</span>
                    </label>
                  @endforeach
                </div>
              </div>
            </div>
          </div>

          @php
            $savedAvailability = old('availability');
            if (! is_array($savedAvailability)) {
                $savedAvailability = data_get($saved, 'weekly_availability', data_get($application->answers ?? [], 'weekly_availability', []));
            }
            if (! is_array($savedAvailability)) {
                $savedAvailability = [];
            }
          @endphp
          <div class="mc-ta-field is-wide mc-ta-availability">
            <label>{{ $isRtl ? 'المواعيد المتاحة: 4 أيام، و3 أوقات مختلفة في كل يوم' : 'Availability: 4 days × 3 different times' }} <span class="mc-ta-req">*</span></label>
            <p class="mc-ta-help">{{ $isRtl ? 'أدخل 3 أوقات مختلفة لكل يوم مختار. على الشاشات الضيقة تظهر الأوقات تحت بعضها.' : 'Enter 3 different times for each selected day. On narrow screens times stack vertically.' }}</p>
            @foreach([1 => 'الأحد', 2 => 'الاثنين', 3 => 'الثلاثاء', 4 => 'الأربعاء', 5 => 'الخميس', 6 => 'الجمعة', 7 => 'السبت'] as $day => $dayName)
              @php $dayTimes = array_values((array) ($savedAvailability[$day] ?? $savedAvailability[(string) $day] ?? [])); @endphp
              <div class="mc-ta-availability__row">
                <span class="mc-ta-availability__day">{{ $dayName }}</span>
                <div class="mc-ta-availability__times">
                  @for($slot = 0; $slot < 3; $slot++)
                    <label class="mc-ta-availability__slot">
                      <span class="mc-ta-availability__slot-label">{{ $isRtl ? ('وقت '.($slot + 1)) : ('Time '.($slot + 1)) }}</span>
                      <input type="time" name="availability[{{ $day }}][]" class="mc-input" value="{{ $dayTimes[$slot] ?? '' }}" step="60">
                    </label>
                  @endfor
                </div>
              </div>
            @endforeach
            @error('availability')<p class="mc-ta-err">{{ $message }}</p>@enderror
          </div>

          <button type="submit" class="mc-btn mc-btn--lg mc-btn--secondary mc-ta-submit">
            <i class="fas fa-paper-plane" aria-hidden="true"></i>
            {{ $isRtl ? 'إرسال للمراجعة' : 'Submit for review' }}
          </button>
          <p class="mc-ta-foot mc-ta-foot--muted">
            {{ $isRtl
              ? 'بعد الإرسال لن تُفتح لوحة المعلم إلا بعد مراجعة الإدارة وتفعيل الحساب.'
              : 'After submit, the instructor dashboard opens only after admin review and activation.' }}
          </p>
        </form>
      </div>
    </section>
  </div>
</main>

@include('partials.landing.mycourses.footer')
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.13.3/dist/cdn.min.js"></script>
<script>
(function () {
  var appId = @json($application->id ?? 0);
  if (!appId) return;
  var storageKey = 'hesetak_tutor_apply_draft_' + appId;
  var form = document.getElementById('tutorApplyProfileForm');
  if (!form) return;

  function restoreDraft() {
    try {
      var raw = localStorage.getItem(storageKey);
      if (!raw) return;
      var data = JSON.parse(raw);
      if (!data || typeof data !== 'object') return;
      Object.keys(data).forEach(function (name) {
        var el = form.elements.namedItem(name);
        if (!el || el.type === 'file' || el.type === 'password') return;
        if (el.type === 'checkbox' || el.type === 'radio') return;
        if (String(el.value || '').trim() !== '') return;
        el.value = data[name];
      });
    } catch (e) { /* ignore */ }
  }

  var saveTimer;
  function scheduleSave() {
    clearTimeout(saveTimer);
    saveTimer = setTimeout(function () {
      var payload = {};
      Array.prototype.forEach.call(form.querySelectorAll('input[type="text"], input[type="email"], input[type="tel"], input[type="url"], input[type="number"], input[type="date"], textarea'), function (el) {
        if (!el.name || el.type === 'file' || el.type === 'password') return;
        if (el.type === 'checkbox' || el.type === 'radio') return;
        payload[el.name] = el.value;
      });
      try { localStorage.setItem(storageKey, JSON.stringify(payload)); } catch (e) { /* ignore */ }
    }, 800);
  }

  restoreDraft();
  form.addEventListener('input', scheduleSave);
  form.addEventListener('change', scheduleSave);
  form.addEventListener('submit', function () {
    try { localStorage.removeItem(storageKey); } catch (e) { /* ignore */ }
  });

  var autosaveUrl = @json(route('public.tutor.apply.profile.autosave'));
  var csrf = document.querySelector('meta[name="csrf-token"]');
  var csrfToken = csrf ? csrf.getAttribute('content') : '';
  var autosaveStatus = document.getElementById('tutorApplyAutosaveStatus');
  var autosaveBusy = false;

  function buildAutosaveBody() {
    var body = new FormData();
    body.append('_token', csrfToken);
    Array.prototype.forEach.call(form.elements, function (el) {
      if (!el.name || el.disabled) return;
      if (el.type === 'file' || el.type === 'password' || el.type === 'submit' || el.type === 'button') return;
      if (el.type === 'checkbox') {
        if (el.checked) body.append(el.name, el.value);
        return;
      }
      if (el.type === 'radio') {
        if (el.checked) body.append(el.name, el.value);
        return;
      }
      body.append(el.name, el.value);
    });
    return body;
  }

  function flashAutosaveSaved() {
    if (!autosaveStatus) return;
    autosaveStatus.hidden = false;
    autosaveStatus.textContent = @json($isRtl ? 'تم الحفظ' : 'Saved');
    setTimeout(function () {
      autosaveStatus.hidden = true;
    }, 2500);
  }

  setInterval(function () {
    if (autosaveBusy || document.hidden) return;
    autosaveBusy = true;
    fetch(autosaveUrl, {
      method: 'POST',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      body: buildAutosaveBody(),
      credentials: 'same-origin'
    }).then(function (res) {
      if (res.ok) flashAutosaveSaved();
    }).catch(function () { /* ignore */ }).finally(function () {
      autosaveBusy = false;
    });
  }, 30000);
})();
</script>
<style>
  .mc-ta-autosave {
    margin: 0 0 .75rem;
    font-size: .8rem;
    font-weight: 600;
    color: #1E4E8C;
    text-align: end;
  }
  .mc-ta__layout--profile {
    width: 100%;
    max-width: 78rem;
  }
  .mc-ta__layout--profile .mc-ta-card,
  .mc-ta__layout--profile .mc-ta-form {
    overflow: visible;
  }
  @media (min-width: 960px) {
    .mc-ta__layout--profile {
      grid-template-columns: minmax(200px, 0.55fr) minmax(0, 1.45fr);
    }
  }
  @media (min-width: 1100px) {
    .mc-ta__layout--profile {
      grid-template-columns: minmax(220px, 0.55fr) minmax(0, 1.6fr);
    }
  }
  .mc-ta-availability { overflow: visible; }
  .mc-ta-availability__row {
    display: grid;
    grid-template-columns: minmax(5.5rem, 7rem) minmax(0, 1fr);
    gap: .65rem .75rem;
    margin-top: .7rem;
    align-items: start;
  }
  .mc-ta-availability__day {
    font-size: .95rem;
    font-weight: 800;
    color: #152A4A;
    padding-top: .65rem;
  }
  .mc-ta-availability__times {
    display: grid;
    grid-template-columns: repeat(3, minmax(7.5rem, 1fr));
    gap: .55rem .65rem;
    min-width: 0;
  }
  .mc-ta-availability__slot {
    display: grid;
    gap: .25rem;
    min-width: 0;
  }
  .mc-ta-availability__slot-label {
    font-size: .72rem;
    font-weight: 700;
    color: #5b6b82;
  }
  .mc-ta-availability__times .mc-input,
  .mc-ta-availability__times input[type="time"] {
    min-width: 7.25rem;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
    font-size: 1.05rem;
    font-weight: 700;
    letter-spacing: .02em;
    line-height: 1.2;
    min-height: 2.75rem;
    padding: .55rem .65rem;
    color: #0b1b33;
    background: #fff;
    border: 1.5px solid #c9d4e4;
    border-radius: .65rem;
  }
  .mc-ta-availability__times input[type="time"]::-webkit-calendar-picker-indicator {
    opacity: .75;
    cursor: pointer;
    scale: 1.15;
  }
  @media (max-width: 1100px) {
    .mc-ta-availability__times {
      grid-template-columns: 1fr;
    }
    .mc-ta-availability__times .mc-input,
    .mc-ta-availability__times input[type="time"] {
      min-width: 0;
      font-size: 1.12rem;
      min-height: 3rem;
    }
  }
  @media (max-width: 720px) {
    .mc-ta-availability__row {
      grid-template-columns: 1fr;
      align-items: stretch;
    }
    .mc-ta-availability__day {
      padding-top: 0;
    }
  }
</style>
</body>
</html>
