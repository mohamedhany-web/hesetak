@extends('layouts.student-timeline')

@section('title', __('student_timeline.courses_learn_question_bank'))

@section('content')
@php
    $locale = app()->getLocale();
@endphp

@include('partials.student-timeline-top', [
    'locale' => $locale,
    'pageTitle' => __('student_timeline.courses_learn_question_bank_title'),
    'crumbs' => [
        ['label' => __('student_timeline.school_gate'), 'url' => route('dashboard')],
        ['label' => __('student.my_courses_link'), 'url' => route('my-courses.index')],
        ['label' => $course->title, 'url' => route('my-courses.learn', $course)],
        ['label' => __('student_timeline.courses_learn_question_bank'), 'url' => null],
    ],
])

<section class="st-msg-intro">
    <div>
        <h2>{{ $course->title }}</h2>
        <p>{{ __('student_timeline.courses_learn_question_bank_hint') }}</p>
    </div>
    <a href="{{ route('my-courses.learn', $course) }}" class="st-pill st-pill--outline">
        <i class="fas fa-arrow-right" aria-hidden="true"></i>
        {{ __('student_timeline.courses_learn') }}
    </a>
</section>

@if($categories->isEmpty())
    <div class="st-course-learn__empty" style="min-height:200px;padding:32px 16px;text-align:center">
        <p>{{ __('student_timeline.courses_learn_question_bank_empty') }}</p>
    </div>
@else
    <section class="st-lesson-list" aria-label="{{ __('student_timeline.courses_learn_question_bank') }}">
        @foreach($categories as $category)
            <article class="st-lesson-card st-lesson-card--blue">
                <div class="st-lesson-card__body">
                    <p class="st-lesson-card__kicker">{{ $category->full_path ?? $category->name }}</p>
                    <h4 class="st-lesson-card__title">{{ $category->name }}</h4>
                    <p class="st-lesson-card__meta">
                        {{ (int) ($category->active_questions_count ?? 0) }} {{ __('student.question_singular') }}
                    </p>
                    @if($category->description)
                        <p class="st-lesson-card__meta" style="margin-top:6px">{{ \Illuminate\Support\Str::limit($category->description, 140) }}</p>
                    @endif
                    <a href="{{ route('my-courses.question-bank.category', [$course, $category]) }}" class="st-pill st-pill--solid" style="margin-top:12px;display:inline-flex">
                        <i class="fas fa-play" aria-hidden="true"></i>
                        {{ __('student_timeline.courses_learn_question_bank_practice') }}
                    </a>
                </div>
            </article>
        @endforeach
    </section>
@endif
@endsection