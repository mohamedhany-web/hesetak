@extends('layouts.student-timeline')

@section('title', $category->name)

@section('content')
@php
    $locale = app()->getLocale();
@endphp

@include('partials.student-timeline-top', [
    'locale' => $locale,
    'pageTitle' => $category->name,
    'crumbs' => [
        ['label' => __('student_timeline.school_gate'), 'url' => route('dashboard')],
        ['label' => __('student_timeline.courses_learn_question_bank'), 'url' => route('my-courses.question-bank', $course)],
        ['label' => $category->name, 'url' => null],
    ],
])

<section class="st-msg-intro">
    <div>
        <h2>{{ $category->name }}</h2>
        <p>{{ $course->title }}</p>
    </div>
    <a href="{{ route('my-courses.question-bank', $course) }}" class="st-pill st-pill--outline">{{ __('student.back') }}</a>
</section>

<section class="st-lesson-list" id="qb-practice-list">
    @foreach($questions as $index => $q)
        <article class="st-lesson-card st-lesson-card--purple" data-question-id="{{ $q['id'] }}">
            <div class="st-lesson-card__body">
                <p class="st-lesson-card__kicker">#{{ $index + 1 }} · {{ $q['type_label'] ?? $q['type'] }}</p>
                <div class="st-lesson-card__title" style="white-space:pre-wrap;font-size:1rem;line-height:1.6">{!! nl2br(e($q['question'])) !!}</div>
                @if(!empty($q['image_url']))
                    <img src="{{ $q['image_url'] }}" alt="" class="mt-3 max-w-full rounded-lg border border-gray-200">
                @endif
                @if(!empty($q['options']))
                    <div class="mt-4 space-y-2 qb-options">
                        @foreach($q['options'] as $optIndex => $option)
                            <label class="flex items-start gap-2 cursor-pointer">
                                <input type="radio" name="answer_{{ $q['id'] }}" value="{{ is_scalar($option) ? $option : $optIndex }}" class="mt-1">
                                <span>{{ is_scalar($option) ? $option : json_encode($option, JSON_UNESCAPED_UNICODE) }}</span>
                            </label>
                        @endforeach
                    </div>
                @else
                    <textarea class="w-full mt-3 rounded-lg border border-gray-200 p-3 text-sm qb-free-text" rows="3" placeholder="{{ __('student_timeline.asg_your_answer') ?? 'إجابتك' }}"></textarea>
                @endif
                <div class="mt-4 flex flex-wrap gap-2 items-center">
                    <button type="button" class="st-pill st-pill--solid qb-check-btn" data-url="{{ route('my-courses.question-bank.check', [$course, $q['id']]) }}">
                        {{ __('student_timeline.courses_learn_question_bank_practice') }}
                    </button>
                    <span class="qb-result text-sm font-semibold hidden"></span>
                </div>
                <p class="qb-explanation hidden mt-2 text-sm text-gray-600"></p>
            </div>
        </article>
    @endforeach
</section>
@endsection

@push('scripts')
<script>
(function() {
    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    document.querySelectorAll('.qb-check-btn').forEach(function(btn) {
        btn.addEventListener('click', async function() {
            var card = btn.closest('article');
            if (!card) return;
            var url = btn.getAttribute('data-url');
            var qid = card.getAttribute('data-question-id');
            var answer = null;
            var radio = card.querySelector('input[name="answer_' + qid + '"]:checked');
            if (radio) {
                answer = radio.value;
            } else {
                var ta = card.querySelector('.qb-free-text');
                answer = ta ? ta.value : '';
            }
            btn.disabled = true;
            try {
                var res = await fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ answer: answer })
                });
                var data = await res.json();
                var resultEl = card.querySelector('.qb-result');
                var explEl = card.querySelector('.qb-explanation');
                if (resultEl) {
                    resultEl.classList.remove('hidden');
                    if (data.needs_review) {
                        resultEl.textContent = @json($locale === 'ar' ? 'سيتم مراجعة إجابتك' : 'Your answer will be reviewed');
                        resultEl.style.color = '#b45309';
                    } else if (data.correct) {
                        resultEl.textContent = @json($locale === 'ar' ? 'إجابة صحيحة' : 'Correct');
                        resultEl.style.color = '#15803d';
                    } else {
                        resultEl.textContent = @json($locale === 'ar' ? 'إجابة غير صحيحة' : 'Incorrect');
                        resultEl.style.color = '#b91c1c';
                    }
                }
                if (explEl && data.explanation) {
                    explEl.textContent = data.explanation;
                    explEl.classList.remove('hidden');
                }
            } catch (e) {
                btn.disabled = false;
            }
        });
    });
})();
</script>
@endpush