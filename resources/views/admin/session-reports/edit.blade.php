@extends('layouts.admin')

@section('title', 'كتابة تقرير حصة')
@section('page_title', 'كتابة تقرير حصة')

@section('content')
@php
    $fieldClass = 'w-full rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink transition placeholder:text-muted focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/20';
    $labelClass = 'mb-1.5 block text-xs font-medium text-muted';
@endphp

<div class="space-y-5">
    @if(session('error'))
        <div class="rounded-2xl border border-rose-100 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-2xl border border-rose-100 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">{{ $errors->first() }}</div>
    @endif

    <section class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-medium text-muted">تقارير الحصص · حصة #{{ $session->id }}</p>
            <h2 class="mt-1 text-2xl font-semibold tracking-tight text-ink md:text-[28px]">
                تقرير {{ $session->student?->name ?? 'الطالب' }}
            </h2>
            <p class="mt-1 text-sm text-muted">
                المعلم: {{ $session->instructor?->name ?? '—' }}
                @if($session->scheduled_at) · {{ $session->scheduled_at->format('Y-m-d H:i') }}@endif
                @if($report) · تم الإرسال سابقاً — يمكنك التعديل@endif
            </p>
        </div>
        <a href="{{ route('admin.session-reports.index', ['tab' => $report ? 'submitted' : 'pending']) }}" class="btn-press inline-flex h-9 items-center gap-2 rounded-xl border border-line bg-surface px-4 text-sm font-medium text-ink-soft">رجوع</a>
    </section>

    <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft">
        <p class="mb-4 rounded-xl border border-amber-100 bg-amber-50 px-3 py-2 text-xs leading-6 text-amber-900">
            التقرير يُحفظ باسم معلم الحصة ويظهر للطالب بنفس شكل تقرير المعلم. بعد الحفظ يُسجَّل مستحق المعلم إن كان معلّقاً على التقرير.
        </p>
        <form method="POST" action="{{ route('admin.session-reports.save', $session) }}" class="mx-auto grid max-w-3xl gap-4">
            @csrf
            <div>
                <label class="{{ $labelClass }}" for="summary">ملخص الحصة *</label>
                <textarea name="summary" id="summary" rows="5" required minlength="20" maxlength="5000" class="{{ $fieldClass }}" placeholder="ماذا تناولت الحصة؟ وكيف كان تفاعل الطالب؟">{{ old('summary', $report?->summary) }}</textarea>
            </div>
            <div>
                <label class="{{ $labelClass }}" for="topics_covered">الموضوعات التي تمت تغطيتها</label>
                <textarea name="topics_covered" id="topics_covered" rows="3" maxlength="3000" class="{{ $fieldClass }}">{{ old('topics_covered', $report?->topics_covered) }}</textarea>
            </div>
            <div>
                <label class="{{ $labelClass }}" for="performance_level">مستوى الطالب في الحصة</label>
                <select name="performance_level" id="performance_level" class="{{ $fieldClass }}">
                    <option value="">— اختر —</option>
                    @foreach($levels as $key => $text)
                        <option value="{{ $key }}" @selected(old('performance_level', $report?->performance_level) === $key)>{{ $text }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="{{ $labelClass }}" for="homework">الواجب / التدريب المطلوب</label>
                <textarea name="homework" id="homework" rows="3" maxlength="3000" class="{{ $fieldClass }}">{{ old('homework', $report?->homework) }}</textarea>
            </div>
            <div>
                <label class="{{ $labelClass }}" for="next_steps">الخطوات القادمة</label>
                <textarea name="next_steps" id="next_steps" rows="3" maxlength="3000" class="{{ $fieldClass }}">{{ old('next_steps', $report?->next_steps) }}</textarea>
            </div>
            <div>
                <button type="submit" class="btn-press inline-flex h-11 items-center gap-2 rounded-xl bg-accent px-6 text-sm font-medium text-white hover:bg-[#0d4f4a]">
                    <i class="fas fa-paper-plane text-xs"></i>
                    حفظ وإظهار للطالب
                </button>
            </div>
        </form>
    </article>
</div>
@endsection
