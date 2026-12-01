@extends('layouts.admin')

@section('title', 'قائمة حظر التوظيف - حصتك')
@section('page_title', 'حظر التوظيف')

@section('content')
@php
    $fieldClass = 'w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink transition placeholder:text-muted focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/20';
@endphp

<div class="space-y-5">
    <section class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-medium text-muted">التوظيف · الحظر</p>
            <h2 class="mt-1 text-2xl font-semibold tracking-tight text-ink md:text-[28px]">الحظر النشط للمتقدمين</h2>
            <p class="mt-1 text-sm text-muted">بريد أو جوال محظور من التقديم — يتطلب فك الحظر موافقة أدمن وتوظيف معاً.</p>
        </div>
        <div class="admin-hero-actions flex flex-wrap gap-2">
            <a href="{{ route('admin.tutor-applications.hub') }}" class="btn-press inline-flex h-9 items-center gap-2 rounded-xl border border-line bg-surface px-4 text-sm font-medium text-ink-soft hover:text-accent">لوحة التوظيف</a>
        </div>
    </section>

    @if(session('success'))
        <div class="flex items-center gap-3 rounded-2xl border border-line bg-surface px-4 py-3 text-sm font-medium text-ink shadow-soft" role="status">
            <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-accent-soft text-accent"><i class="fas fa-check text-sm"></i></span>
            <p>{{ session('success') }}</p>
        </div>
    @endif
    @if(session('error'))
        <div class="flex items-center gap-3 rounded-2xl border border-danger/20 bg-surface px-4 py-3 text-sm font-medium text-danger shadow-soft" role="alert">
            <p>{{ session('error') }}</p>
        </div>
    @endif

    <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft">
        @if($bans->isEmpty())
            <p class="text-sm text-muted">لا توجد حالات حظر نشطة حالياً.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-sm">
                    <thead>
                        <tr class="border-b border-line text-xs text-muted">
                            <th class="px-2 py-2 text-start font-medium">البريد / الجوال</th>
                            <th class="px-2 py-2 text-start font-medium">النوع</th>
                            <th class="px-2 py-2 text-start font-medium">حتى</th>
                            <th class="px-2 py-2 text-start font-medium">السبب</th>
                            <th class="px-2 py-2 text-start font-medium">موافقات الفك</th>
                            <th class="px-2 py-2 text-start font-medium">إجراء</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($bans as $ban)
                            <tr class="border-b border-line/60">
                                <td class="px-2 py-3" dir="ltr">
                                    <div>{{ $ban->email ?: '—' }}</div>
                                    <div class="text-xs text-muted">{{ $ban->phone ?: '—' }}</div>
                                </td>
                                <td class="px-2 py-3">{{ $ban->typeLabel() }}</td>
                                <td class="px-2 py-3" dir="ltr">{{ $ban->blocked_until?->format('Y-m-d') ?: '—' }}</td>
                                <td class="px-2 py-3 max-w-xs truncate" title="{{ $ban->reason }}">{{ $ban->reason ?: '—' }}</td>
                                <td class="px-2 py-3 text-xs">
                                    <span class="{{ $ban->unblock_admin_id ? 'text-accent' : 'text-muted' }}">أدمن: {{ $ban->unblockAdminUser->name ?? ($ban->unblock_admin_id ? '#' : '—') }}</span>
                                    <br>
                                    <span class="{{ $ban->unblock_hr_id ? 'text-accent' : 'text-muted' }}">توظيف: {{ $ban->unblockHrUser->name ?? ($ban->unblock_hr_id ? '#' : '—') }}</span>
                                </td>
                                <td class="px-2 py-3 space-y-1">
                                    @if($canAdminUnblock && ! $ban->unblock_admin_id)
                                        <form method="POST" action="{{ route('admin.tutor-hiring-banlist.unblock-admin', $ban) }}">
                                            @csrf
                                            <button class="btn-press w-full rounded-lg border border-line px-2 py-1 text-xs font-semibold">موافقة Admin على فك الحظر</button>
                                        </form>
                                    @endif
                                    @if($canHrUnblock && ! $ban->unblock_hr_id)
                                        <form method="POST" action="{{ route('admin.tutor-hiring-banlist.unblock-hr', $ban) }}">
                                            @csrf
                                            <button class="btn-press w-full rounded-lg border border-line px-2 py-1 text-xs font-semibold">موافقة التوظيف على فك الحظر</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $bans->links() }}</div>
        @endif
    </article>
</div>
@endsection