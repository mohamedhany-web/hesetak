@extends('layouts.mycourses-public')

@php
  $isRtl = app()->getLocale() === 'ar';
  $subjectCards = $subjectCards ?? collect();
@endphp

@push('head')
<style>
  .pbx-card{padding:1.15rem;border:1px solid color-mix(in srgb,var(--mc-ink,#0b1b33) 14%,transparent);border-radius:.9rem;display:grid;gap:.85rem}
  .pbx-card__head{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;justify-content:space-between}
  .pbx-slot-grid{display:grid;gap:.65rem;grid-template-columns:repeat(auto-fit,minmax(150px,1fr))}
  .pbx-field{width:100%;min-height:44px;padding:.5rem .7rem;border-radius:.65rem;border:1px solid color-mix(in srgb,var(--mc-ink,#0b1b33) 22%,transparent);background:#fff;color:inherit;font:inherit}
  .pbx-chips{display:flex;flex-wrap:wrap;gap:.45rem;margin:0;padding:0;list-style:none}
  .pbx-chip{display:inline-flex;align-items:center;gap:.45rem;padding:.35rem .75rem;border-radius:999px;background:color-mix(in srgb,var(--mc-primary,#c9a227) 18%,transparent);font-size:.88rem}
</style>
@endpush

@section('content')
<section class="mc-page-hero">
  <div class="mc-container">
    <p class="mc-eyebrow">{{ $isRtl ? 'المسار: الباقة → المعلمون → المواعيد' : 'Flow: package → teachers → schedule' }}</p>
    <h1>{{ $package->name }}</h1>
    <p class="mc-lead">{{ $isRtl ? 'حدّد معلماً ومواعيد لكل مادة ضمن الباقة المتنوعة.' : 'Pick a teacher and times for each subject in your mixed package.' }}</p>
    <p class="mc-lead"><strong>{{ (int)$sessions }} {{ $isRtl ? 'حصة' : 'sessions' }}</strong> · {{ format_money($totalPrice, 2) }}</p>
  </div>
</section>

<section class="mc-section">
  <div class="mc-container" style="display:grid;gap:1.25rem;max-width:860px">
    @if(session('error'))
      <p class="mc-lead" style="color:#b91c1c">{{ session('error') }}</p>
    @endif

    <form method="post" action="{{ route('public.package-booking.mixed-add-cart', $package) }}" id="pbx-form" style="display:grid;gap:1rem">
      @csrf
      @if($yearId)<input type="hidden" name="year_id" value="{{ (int) $yearId }}">@endif
      <input type="hidden" name="curriculum_type" value="{{ $curriculum ?? '' }}">
      <input type="hidden" name="sessions" value="{{ (int) $sessions }}">

      @foreach($subjectCards as $index => $card)
        @php
          $subject = $card['subject'];
          $teachers = $card['teachers'] ?? collect();
          $instructor = $card['instructor'] ?? null;
          $slotsByDate = $card['slotsByDate'] ?? [];
          $sid = (int) $subject->id;
        @endphp
        <article class="mc-card pbx-card" data-pbx-subject="{{ $sid }}" data-pbx-index="{{ $index }}" @if($instructor && !empty($slotsByDate)) data-pbx-slots-json="{{ json_encode($slotsByDate, JSON_UNESCAPED_UNICODE) }}" @endif>
          <header class="pbx-card__head">
            <h2 class="mc-title" style="font-size:1.05rem;margin:0">{{ $index + 1 }}. {{ $subject->name }}</h2>
            <span data-pbx-instructor-label style="font-size:.85rem;font-weight:700;color:var(--mc-muted)">{{ $instructor?->name }}</span>
          </header>

          <input type="hidden" name="subjects[{{ $index }}][subject_id]" value="{{ $sid }}">

          <label style="display:grid;gap:.35rem;font-weight:600;font-size:.9rem">
            {{ $isRtl ? 'المعلم' : 'Teacher' }}
            <select name="subjects[{{ $index }}][instructor_id]" class="pbx-field" required data-pbx-instructor-select>
              <option value="">{{ $isRtl ? 'اختر المعلم…' : 'Choose teacher…' }}</option>
              @foreach($teachers as $profile)
                @php $u = $profile->user; @endphp
                @if($u)
                  <option value="{{ $u->id }}" @selected($instructor && (int)$instructor->id === (int)$u->id)>{{ $u->name }}</option>
                @endif
              @endforeach
            </select>
          </label>
          <div data-pbx-dynamic="{{ $sid }}">
            @include('public.partials.package-booking-mixed-slots', [
              'sid' => $sid,
              'index' => $index,
              'instructor' => $instructor,
              'slotsByDate' => $slotsByDate,
              'teachersEmpty' => $teachers->isEmpty(),
              'isRtl' => $isRtl,
            ])
          </div>
        </article>
      @endforeach

      <div style="display:flex;flex-wrap:wrap;gap:.65rem;justify-content:space-between;align-items:center;padding-top:.5rem">
        <a href="{{ route('public.package-booking.teachers', array_filter(['servicePackage' => $package->id, 'year' => $yearId, 'curriculum' => $curriculum !== '' ? $curriculum : null, 'subjects' => $selectedSubjectIds ?? []])) }}" class="mc-btn mc-btn--md mc-btn--soft">{{ $isRtl ? 'رجوع للمعلمين' : 'Back to teachers' }}</a>
        <button type="submit" class="mc-btn mc-btn--lg mc-btn--primary">{{ $isRtl ? 'أضف الباقة كاملة للسلة' : 'Add full package to cart' }}</button>
      </div>
    </form>
  </div>
</section>

<script>
(function () {
  var isRtl = @json($isRtl);
  var slotsApi = @json(route('public.package-booking.mixed-schedule-slots', $package));

  function syncShareUrl(sid, instructorId) {
    var url = new URL(window.location.href);
    if (instructorId) {
      url.searchParams.set('instructors[' + sid + ']', instructorId);
    } else {
      url.searchParams.delete('instructors[' + sid + ']');
    }
    history.replaceState(null, '', url.toString());
  }

  function initSlotPicker(card) {
    var sid = card.getAttribute('data-pbx-subject');
    var subjectIndex = card.getAttribute('data-pbx-index');
    var btn = card.querySelector('[data-pbx-add="' + sid + '"]');
    if (!btn) return;
    var dateSel = card.querySelector('[data-pbx-date="' + sid + '"]');
    var timeSel = card.querySelector('[data-pbx-time="' + sid + '"]');
    var chosenList = card.querySelector('[data-pbx-chosen="' + sid + '"]');
    var hiddenBox = card.querySelector('[data-pbx-hidden="' + sid + '"]');
    var slotsByDate = {};
    try { slotsByDate = JSON.parse(card.getAttribute('data-pbx-slots-json') || '{}'); } catch (e) {}
    var chosen = {};

    function renderChosen() {
      if (!chosenList || !hiddenBox) return;
      chosenList.innerHTML = '';
      hiddenBox.innerHTML = '';
      var keys = Object.keys(chosen).sort();
      chosenList.hidden = keys.length === 0;
      keys.forEach(function (iso) {
        var li = document.createElement('li');
        li.className = 'pbx-chip';
        li.textContent = chosen[iso];
        chosenList.appendChild(li);
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'subjects[' + subjectIndex + '][suggested_slots][]';
        input.value = iso;
        hiddenBox.appendChild(input);
      });
    }

    if (!dateSel || !timeSel) return;
    dateSel.addEventListener('change', function () {
      var day = slotsByDate[dateSel.value];
      timeSel.innerHTML = '';
      btn.disabled = true;
      if (!day) {
        timeSel.disabled = true;
        return;
      }
      var first = document.createElement('option');
      first.value = '';
      first.textContent = isRtl ? 'اختر الوقت…' : 'Choose time…';
      timeSel.appendChild(first);
      day.slots.forEach(function (s) {
        var o = document.createElement('option');
        o.value = s.iso;
        o.textContent = s.time;
        timeSel.appendChild(o);
      });
      timeSel.disabled = false;
    });
    timeSel.addEventListener('change', function () { btn.disabled = !timeSel.value; });
    btn.addEventListener('click', function () {
      if (!timeSel.value) return;
      var day = slotsByDate[dateSel.value];
      var label = (day ? day.label : '') + ' — ' + timeSel.options[timeSel.selectedIndex].textContent;
      chosen[timeSel.value] = label;
      renderChosen();
      timeSel.value = '';
      btn.disabled = true;
    });
  }

  function buildSlotsHtml(sid, index, slotsByDate, hasInstructor) {
    var emptyMsg = isRtl
      ? 'لا مواعيد منشورة — اكتب ملاحظات أو مواعيد مقترحة.'
      : 'No published slots — add notes or suggest times.';
    var notesLbl = isRtl ? 'ملاحظات / مواعيد مقترحة' : 'Notes / suggested times';
    var notesPh = isRtl ? 'اذكر تفضيلاتك أو أضف مواعيد من الأعلى' : 'Your preferences or slots added above';
    var dayLbl = isRtl ? 'اليوم' : 'Day';
    var timeLbl = isRtl ? 'الوقت' : 'Time';
    var addLbl = isRtl ? 'إضافة الموعد' : 'Add time';
    var body = '';
    if (!hasInstructor) {
      body = '<p class="mc-lead" style="margin:0;font-size:.9rem">' + (isRtl ? 'اختر المعلم أولاً لإظهار المواعيد.' : 'Select a teacher first to load slots.') + '</p>';
    } else if (!slotsByDate || !Object.keys(slotsByDate).length) {
      body = '<p class="mc-lead" style="margin:0;font-size:.9rem">' + emptyMsg + '</p>';
    } else {
      var dayOpts = Object.keys(slotsByDate).map(function (key) {
        return '<option value="' + key + '">' + slotsByDate[key].label + '</option>';
      }).join('');
      body =
        '<div class="pbx-slot-grid">' +
        '<label>' + dayLbl +
        '<select class="pbx-field" data-pbx-date="' + sid + '">' +
        '<option value="">' + (isRtl ? 'اختر اليوم…' : 'Choose day…') + '</option>' + dayOpts +
        '</select></label>' +
        '<label>' + timeLbl +
        '<select class="pbx-field" data-pbx-time="' + sid + '" disabled>' +
        '<option value="">' + (isRtl ? 'اختر اليوم أولاً' : 'Choose day first') + '</option>' +
        '</select></label></div>' +
        '<button type="button" class="mc-btn mc-btn--md mc-btn--outline" data-pbx-add="' + sid + '" disabled>' + addLbl + '</button>' +
        '<ul class="pbx-chips" data-pbx-chosen="' + sid + '" hidden></ul>' +
        '<div data-pbx-hidden="' + sid + '"></div>';
    }
    body +=
      '<label style="display:grid;gap:.3rem;font-weight:600;font-size:.9rem">' + notesLbl +
      '<textarea name="subjects[' + index + '][schedule_notes]" rows="2" maxlength="1000" class="pbx-field" placeholder="' + notesPh + '"></textarea></label>';
    return body;
  }

  document.querySelectorAll('[data-pbx-subject]').forEach(initSlotPicker);

  document.querySelectorAll('[data-pbx-instructor-select]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      var val = this.value;
      var card = this.closest('[data-pbx-subject]');
      if (!card) return;
      var sid = card.getAttribute('data-pbx-subject');
      var index = card.getAttribute('data-pbx-index');
      var dynamic = card.querySelector('[data-pbx-dynamic="' + sid + '"]');
      var nameEl = card.querySelector('[data-pbx-instructor-label]');
      if (!val) {
        if (nameEl) nameEl.textContent = '';
        if (dynamic) dynamic.innerHTML = buildSlotsHtml(sid, index, {}, false);
        card.removeAttribute('data-pbx-slots-json');
        syncShareUrl(sid, '');
        return;
      }
      var url = slotsApi + '?subject_id=' + encodeURIComponent(sid) + '&instructor_id=' + encodeURIComponent(val);
      fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          var slotsByDate = data.slotsByDate || {};
          card.setAttribute('data-pbx-slots-json', JSON.stringify(slotsByDate));
          if (nameEl) nameEl.textContent = data.instructor_name || '';
          if (dynamic) dynamic.innerHTML = buildSlotsHtml(sid, index, slotsByDate, true);
          initSlotPicker(card);
          syncShareUrl(sid, val);
        })
        .catch(function () {
          syncShareUrl(sid, val);
          window.location.href = window.location.pathname + window.location.search;
        });
    });
  });
})();
</script>
@endsection