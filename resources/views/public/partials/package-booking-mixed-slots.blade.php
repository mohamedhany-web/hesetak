@php
  $sid = (int) ($sid ?? 0);
  $index = (int) ($index ?? 0);
  $slotsByDate = $slotsByDate ?? [];
  $instructor = $instructor ?? null;
  $teachersEmpty = (bool) ($teachersEmpty ?? false);
  $isRtl = (bool) ($isRtl ?? (app()->getLocale() === 'ar'));
@endphp
@if($instructor)
  @if(empty($slotsByDate))
    <p class="mc-lead" style="margin:0;font-size:.9rem">{{ $isRtl ? 'لا مواعيد منشورة — اكتب ملاحظات أو مواعيد مقترحة.' : 'No published slots — add notes or suggest times.' }}</p>
  @else
    <div class="pbx-slot-grid">
      <label>{{ $isRtl ? 'اليوم' : 'Day' }}
        <select class="pbx-field" data-pbx-date="{{ $sid }}">
          <option value="">{{ $isRtl ? 'اختر اليوم…' : 'Choose day…' }}</option>
          @foreach($slotsByDate as $dateKey => $day)
            <option value="{{ $dateKey }}">{{ $day['label'] }}</option>
          @endforeach
        </select>
      </label>
      <label>{{ $isRtl ? 'الوقت' : 'Time' }}
        <select class="pbx-field" data-pbx-time="{{ $sid }}" disabled>
          <option value="">{{ $isRtl ? 'اختر اليوم أولاً' : 'Choose day first' }}</option>
        </select>
      </label>
    </div>
    <button type="button" class="mc-btn mc-btn--md mc-btn--outline" data-pbx-add="{{ $sid }}" disabled>
      {{ $isRtl ? 'إضافة الموعد' : 'Add time' }}
    </button>
    <ul class="pbx-chips" data-pbx-chosen="{{ $sid }}" hidden></ul>
    <div data-pbx-hidden="{{ $sid }}"></div>
  @endif

  <label style="display:grid;gap:.3rem;font-weight:600;font-size:.9rem">
    {{ $isRtl ? 'ملاحظات / مواعيد مقترحة' : 'Notes / suggested times' }}
    <textarea name="subjects[{{ $index }}][schedule_notes]" rows="2" maxlength="1000" class="pbx-field"
      placeholder="{{ $isRtl ? 'اذكر تفضيلاتك أو أضف مواعيد من الأعلى' : 'Your preferences or slots added above' }}"></textarea>
  </label>
@elseif($teachersEmpty)
  <p class="mc-lead" style="margin:0;color:#b91c1c;font-size:.9rem">{{ $isRtl ? 'لا معلمون لهذه المادة.' : 'No teachers for this subject.' }}</p>
@else
  <p class="mc-lead" style="margin:0;font-size:.9rem">{{ $isRtl ? 'اختر المعلم أولاً لإظهار المواعيد.' : 'Select a teacher first to load slots.' }}</p>
@endif