@extends('layouts.admin')

@section('title', 'تقارير الحصص')
@section('page_title', 'تقارير الحصص')

@section('content')
@php
    $fieldClass = 'h-11 w-full rounded-xl border border-line bg-surface px-4 text-sm text-ink transition placeholder:text-muted focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/20';
    $labelClass = 'mb-1.5 block text-xs font-medium text-muted';
@endphp

<div class="space-y-5">
    @if(session('success'))
        <div class="rounded-2xl border border-emerald-100 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="rounded-2xl border border-rose-100 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800">{{ session('error') }}</div>
    @endif

    <section class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-medium text-muted">الطلاب · تشغيل 1:1</p>
            <h2 class="mt-1 text-2xl font-semibold tracking-tight text-ink md:text-[28px]">تقارير الحصص</h2>
            <p class="mt-1 max-w-2xl text-sm text-muted">نفس تقارير المعلم الظاهرة للطالب — عرض وكتابة من الأدمن عند الحاجة.</p>
        </div>
        @if(Route::has('admin.one-to-one-report-queue.index'))
            <a href="{{ route('admin.one-to-one-report-queue.index') }}" class="btn-press inline-flex h-9 items-center gap-2 rounded-xl border border-line bg-surface px-4 text-sm font-medium text-ink-soft transition hover:border-accent/30 hover:text-accent">
                <i class="fas fa-hourglass-half text-xs"></i>
                طابور قبل الصرف
            </a>
        @endif
    </section>

    <section class="admin-kpi-grid grid gap-3 sm:grid-cols-2">
        <article class="rounded-2xl border border-line bg-surface p-4 shadow-soft">
            <p class="text-xs text-muted">تقارير مرسلة</p>
            <p class="mt-1 text-xl font-semibold tabular-nums text-ink">{{ number_format($kpis['submitted']) }}</p>
        </article>
        <article class="rounded-2xl border border-line bg-surface p-4 shadow-soft">
            <p class="text-xs text-muted">مكتملة بلا تقرير</p>
            <p class="mt-1 text-xl font-semibold tabular-nums text-ink">{{ number_format($kpis['pending']) }}</p>
        </article>
    </section>

    <form method="GET" class="rounded-2xl border border-line bg-surface p-4 shadow-soft">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-[220px] flex-1">
                <label class="{{ $labelClass }}">المعلم</label>
                <select name="instructor_id" class="{{ $fieldClass }}">
                    <option value="0">كل المعلمين</option>
                    @foreach($instructors as $ins)
                        <option value="{{ $ins->id }}" @selected((int) $instructorId === (int) $ins->id)>{{ $ins->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-[160px]">
                <label class="{{ $labelClass }}">رقم الطالب (اختياري)</label>
                <input type="number" name="student_id" min="1" value="{{ $studentId ?: '' }}" class="{{ $fieldClass }}" placeholder="ID">
            </div>
            <button type="submit" class="btn-press inline-flex h-11 items-center gap-2 rounded-xl bg-accent px-5 text-sm font-medium text-white hover:bg-[#0d4f4a]">
                <i class="fas fa-filter text-xs"></i> تطبيق
            </button>
        </div>
    </form>

    <div class="flex flex-wrap gap-2">
        <a href="{{ route('admin.session-reports.index', array_filter(['tab' => 'submitted', 'instructor_id' => $instructorId ?: null, 'student_id' => $studentId ?: null])) }}"
           class="inline-flex h-9 items-center rounded-xl px-4 text-sm font-semibold {{ $tab === 'submitted' ? 'bg-accent text-white' : 'border border-line text-ink-soft hover:bg-canvas' }}">
            التقارير المرسلة
        </a>
        <a href="{{ route('admin.session-reports.index', array_filter(['tab' => 'pending', 'instructor_id' => $instructorId ?: null, 'student_id' => $studentId ?: null])) }}"
           class="inline-flex h-9 items-center rounded-xl px-4 text-sm font-semibold {{ $tab === 'pending' ? 'bg-accent text-white' : 'border border-line text-ink-soft hover:bg-canvas' }}">
            بانتظار كتابة
        </a>
    </div>

    <article class="overflow-hidden rounded-2xl border border-line bg-surface shadow-soft">
        <div class="overflow-x-auto">
            @if($tab === 'submitted')
                <table class="min-w-full text-sm">
                    <thead class="border-b border-line bg-canvas text-xs text-muted">
                        <tr>
                            <th class="px-4 py-3 text-start font-medium">#</th>
                            <th class="px-4 py-3 text-start font-medium">الطالب</th>
                            <th class="px-4 py-3 text-start font-medium">المعلم</th>
                            <th class="px-4 py-3 text-start font-medium">موعد الحصة</th>
                            <th class="px-4 py-3 text-start font-medium">أُرسل</th>
                            <th class="px-4 py-3 text-start font-medium">قراءة الطالب</th>
                            <th class="px-4 py-3 text-end font-medium">إجراء</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse($reports as $report)
                            <tr class="hover:bg-canvas/60">
                                <td class="px-4 py-3 font-mono text-xs tabular-nums">{{ $report->id }}</td>
                                <td class="px-4 py-3 font-medium text-ink">{{ $report->student->name ?? '—' }}</td>
                                <td class="px-4 py-3 text-ink">{{ $report->instructor->name ?? '—' }}</td>
                                <td class="px-4 py-3 tabular-nums text-muted">{{ $report->session?->scheduled_at?->format('Y-m-d H:i') ?? '—' }}</td>
                                <td class="px-4 py-3 tabular-nums text-muted">{{ $report->submitted_at?->format('Y-m-d H:i') ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    @if($report->student_read_at)
                                        <span class="inline-flex rounded-lg border border-emerald-100 bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-800">مقروء</span>
                                    @else
                                        <span class="inline-flex rounded-lg border border-amber-100 bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-800">لم يُقرأ</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-end">
                                    <div class="inline-flex flex-wrap justify-end gap-2">
                                        <a href="{{ route('admin.session-reports.show', $report) }}" class="inline-flex h-9 items-center gap-2 rounded-xl border border-line px-3 text-xs font-semibold text-accent hover:bg-accent-soft">عرض</a>
                                        @if($report->one_to_one_session_id)
                                            <a href="{{ route('admin.session-reports.edit', $report->one_to_one_session_id) }}" class="inline-flex h-9 items-center gap-2 rounded-xl border border-line px-3 text-xs font-semibold text-ink-soft hover:bg-canvas">تعديل</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-10 text-center text-sm text-muted">لا توجد تقارير مرسلة بعد.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                @if($reports && $reports->hasPages())
                    <div class="border-t border-line px-4 py-3">{{ $reports->links() }}</div>
                @endif
            @else
                <table class="min-w-full text-sm">
                    <thead class="border-b border-line bg-canvas text-xs text-muted">
                        <tr>
                            <th class="px-4 py-3 text-start font-medium">حصة</th>
                            <th class="px-4 py-3 text-start font-medium">الطالب</th>
                            <th class="px-4 py-3 text-start font-medium">المعلم</th>
                            <th class="px-4 py-3 text-start font-medium">الموعد</th>
                            <th class="px-4 py-3 text-end font-medium">إجراء</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse($pending as $session)
                            <tr class="hover:bg-canvas/60">
                                <td class="px-4 py-3 font-mono text-xs tabular-nums">#{{ $session->id }}</td>
                                <td class="px-4 py-3 font-medium text-ink">{{ $session->student->name ?? '—' }}</td>
                                <td class="px-4 py-3 text-ink">{{ $session->instructor->name ?? '—' }}</td>
                                <td class="px-4 py-3 tabular-nums text-muted">{{ $session->scheduled_at?->format('Y-m-d H:i') ?? '—' }}</td>
                                <td class="px-4 py-3 text-end">
                                    <a href="{{ route('admin.session-reports.edit', $session) }}"
                                       class="inline-flex h-9 items-center gap-2 rounded-xl bg-accent px-3 text-xs font-semibold text-white hover:bg-[#0d4f4a]">
                                        كتابة التقرير
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-10 text-center text-sm text-muted">لا توجد حصص مكتملة بانتظار تقرير.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                @if($pending && $pending->hasPages())
                    <div class="border-t border-line px-4 py-3">{{ $pending->links() }}</div>
                @endif
            @endif
        </div>
    </article>
</div>
@endsection
