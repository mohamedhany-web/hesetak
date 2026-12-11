@extends('layouts.admin')

@section('title', 'رسائل الطالب والمعلم')
@section('page_title', 'رسائل الطالب والمعلم')

@section('content')
<div class="space-y-4">
    <p class="text-sm text-muted">محادثات الدروس الخاصة بين الطالب والمعلم — للقراءة والمتابعة من الإدارة.</p>
    <form method="get" class="flex flex-wrap gap-2 items-end rounded-2xl border border-line bg-surface p-4 shadow-soft">
        <label class="text-sm grow">
            <span class="block text-xs text-muted mb-1">بحث بالطالب أو المعلم</span>
            <input type="search" name="search" value="{{ $search ?? '' }}" class="w-full rounded-xl border border-line px-3 py-2 text-sm" placeholder="اسم…">
        </label>
        <button class="rounded-xl bg-accent px-4 py-2 text-sm font-bold text-white">بحث</button>
    </form>
    <div class="rounded-2xl border border-line bg-surface shadow-soft overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-[#F4F7FC] text-muted text-xs">
                <tr>
                    <th class="px-4 py-3 text-start">الطالب</th>
                    <th class="px-4 py-3 text-start">المعلم</th>
                    <th class="px-4 py-3 text-start">الحالة</th>
                    <th class="px-4 py-3 text-start">آخر رسالة</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @forelse($threads as $thread)
                    <tr class="border-t border-line">
                        <td class="px-4 py-3 font-medium text-ink">{{ $thread->student->name ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $thread->instructor->name ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $thread->status }}</td>
                        <td class="px-4 py-3 text-muted">{{ $thread->last_message_at?->format('Y-m-d H:i') ?? '—' }}</td>
                        <td class="px-4 py-3 text-end">
                            <a href="{{ route('admin.private-courses.threads.show', $thread) }}" class="text-accent font-bold text-xs">عرض</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-muted">لا محادثات بعد.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 py-3">{{ $threads->links() }}</div>
    </div>
</div>
@endsection
