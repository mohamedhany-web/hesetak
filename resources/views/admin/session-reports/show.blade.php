@extends('layouts.admin')

@section('title', 'عرض تقرير حصة')
@section('page_title', 'عرض تقرير حصة')

@section('content')
@php
    $blocks = [
        'الموضوعات التي تمت تغطيتها' => $report->topics_covered,
        'الواجب / التدريب المطلوب' => $report->homework,
        'الخطوات القادمة' => $report->next_steps,
    ];
@endphp

<div class="space-y-5">
    @if(session('success'))
        <div class="rounded-2xl border border-emerald-100 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('success') }}</div>
    @endif

    <section class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-medium text-muted">تقارير الحصص</p>
            <h2 class="mt-1 text-2xl font-semibold tracking-tight text-ink md:text-[28px]">تقرير #{{ $report->id }}</h2>
            <p class="mt-1 text-sm text-muted">
                الطالب: <strong class="text-ink">{{ $report->student->name ?? '—' }}</strong>
                · المعلم: <strong class="text-ink">{{ $report->instructor->name ?? '—' }}</strong>
                @if($report->performanceLabel()) · المستوى: {{ $report->performanceLabel() }}@endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.session-reports.index') }}" class="btn-press inline-flex h-9 items-center gap-2 rounded-xl border border-line bg-surface px-4 text-sm font-medium text-ink-soft">رجوع</a>
            @if($report->one_to_one_session_id)
                <a href="{{ route('admin.session-reports.edit', $report->one_to_one_session_id) }}" class="btn-press inline-flex h-9 items-center gap-2 rounded-xl bg-accent px-4 text-sm font-medium text-white">تعديل</a>
            @endif
        </div>
    </section>

    <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft space-y-4">
        <div>
            <p class="text-xs font-medium text-muted">موعد الحصة</p>
            <p class="mt-1 text-sm text-ink">{{ $report->session?->scheduled_at?->format('Y-m-d H:i') ?? '—' }}</p>
        </div>
        <div>
            <h3 class="text-sm font-semibold text-ink">ملخص الحصة</h3>
            <p class="mt-2 whitespace-pre-line text-sm leading-7 text-ink-soft">{{ $report->summary }}</p>
        </div>
        @foreach($blocks as $title => $text)
            @if(filled($text))
                <div>
                    <h3 class="text-sm font-semibold text-ink">{{ $title }}</h3>
                    <p class="mt-2 whitespace-pre-line text-sm leading-7 text-ink-soft">{{ $text }}</p>
                </div>
            @endif
        @endforeach
        <dl class="grid gap-3 border-t border-line pt-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-xs text-muted">أُرسل</dt>
                <dd class="mt-0.5 font-medium text-ink">{{ $report->submitted_at?->format('Y-m-d H:i') ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-muted">قراءة الطالب</dt>
                <dd class="mt-0.5 font-medium text-ink">{{ $report->student_read_at?->format('Y-m-d H:i') ?? 'لم يُقرأ بعد' }}</dd>
            </div>
        </dl>
    </article>
</div>
@endsection
