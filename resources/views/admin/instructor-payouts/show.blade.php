@extends('layouts.admin')

@section('title', 'حساب تحويل معلم')
@section('page_title', 'حساب تحويل معلم')

@section('content')
@php $user = $detail->user; @endphp
<div class="max-w-2xl space-y-4">
    <a href="{{ route('admin.instructor-payouts.index') }}" class="text-sm font-bold text-accent">← كل الحسابات</a>

    <div class="rounded-2xl border border-line bg-surface p-4 shadow-soft space-y-1">
        <p class="text-lg font-bold text-ink">{{ $user->name ?? '—' }}</p>
        <p class="text-sm text-muted">{{ $user->email ?? '' }} @if($user?->phone) · {{ $user->phone }} @endif</p>
    </div>

    <div class="rounded-2xl border border-line bg-surface p-4 shadow-soft">
        <dl class="grid gap-3 text-sm">
            <div><dt class="text-xs text-muted">البنك</dt><dd class="font-semibold">{{ $detail->bank_name ?: '—' }}</dd></div>
            <div><dt class="text-xs text-muted">صاحب الحساب</dt><dd class="font-semibold">{{ $detail->account_holder_name ?: '—' }}</dd></div>
            <div><dt class="text-xs text-muted">رقم الحساب</dt><dd class="font-mono" dir="ltr">{{ $detail->account_number ?: '—' }}</dd></div>
            <div><dt class="text-xs text-muted">IBAN</dt><dd class="font-mono" dir="ltr">{{ $detail->iban ?: '—' }}</dd></div>
            <div><dt class="text-xs text-muted">الفرع</dt><dd>{{ $detail->branch_name ?: '—' }}</dd></div>
            <div><dt class="text-xs text-muted">SWIFT</dt><dd class="font-mono" dir="ltr">{{ $detail->swift_code ?: '—' }}</dd></div>
            <div><dt class="text-xs text-muted">ملاحظات</dt><dd class="whitespace-pre-wrap">{{ $detail->notes ?: '—' }}</dd></div>
            <div><dt class="text-xs text-muted">آخر تحديث</dt><dd>{{ $detail->updated_at?->format('Y-m-d H:i') ?? '—' }}</dd></div>
        </dl>
    </div>
</div>
@endsection
