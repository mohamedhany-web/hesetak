@extends('layouts.admin')

@section('title', 'الحسابات البنكية للمعلمين')
@section('page_title', 'الحسابات البنكية للمعلمين')

@section('content')
<div class="space-y-4">
    <p class="text-sm text-muted">بيانات حساب التحويل التي يملأها المعلمون من صفحة «حساب التحويل» لاستلام المستحقات.</p>

    <form method="get" class="flex flex-wrap gap-2 items-end rounded-2xl border border-line bg-surface p-4 shadow-soft">
        <label class="text-sm">
            <span class="block text-xs text-muted mb-1">بحث</span>
            <input type="search" name="search" value="{{ $search }}" class="rounded-xl border border-line px-3 py-2 text-sm min-w-[14rem]" placeholder="اسم المعلم / بنك / IBAN">
        </label>
        <label class="flex items-center gap-2 text-sm pb-2">
            <input type="checkbox" name="filled" value="1" @checked($onlyFilled)> مكتملة فقط
        </label>
        <button class="rounded-xl bg-accent px-4 py-2 text-sm font-bold text-white">تصفية</button>
    </form>

    <div class="rounded-2xl border border-line bg-surface shadow-soft overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-[#F4F7FC] text-muted text-xs">
                <tr>
                    <th class="px-4 py-3 text-start">المعلم</th>
                    <th class="px-4 py-3 text-start">البنك</th>
                    <th class="px-4 py-3 text-start">صاحب الحساب</th>
                    <th class="px-4 py-3 text-start">رقم الحساب / IBAN</th>
                    <th class="px-4 py-3 text-start">آخر تحديث</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody>
                @forelse($details as $row)
                    <tr class="border-t border-line">
                        <td class="px-4 py-3 font-medium text-ink">
                            {{ $row->user->name ?? '—' }}
                            <div class="text-xs text-muted">{{ $row->user->email ?? '' }}</div>
                        </td>
                        <td class="px-4 py-3">{{ $row->bank_name ?: '—' }}</td>
                        <td class="px-4 py-3">{{ $row->account_holder_name ?: '—' }}</td>
                        <td class="px-4 py-3 font-mono text-xs" dir="ltr">
                            {{ $row->iban ?: ($row->account_number ?: '—') }}
                        </td>
                        <td class="px-4 py-3 text-muted">{{ $row->updated_at?->format('Y-m-d H:i') ?? '—' }}</td>
                        <td class="px-4 py-3 text-end">
                            <a href="{{ route('admin.instructor-payouts.show', $row) }}" class="text-accent font-bold text-xs">عرض</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-muted">لا توجد بيانات تحويل محفوظة بعد.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 py-3">{{ $details->links() }}</div>
    </div>

    @if($instructorsWithout->isNotEmpty())
        <div class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4 text-sm">
            <p class="font-bold text-ink mb-2">معلمون نشطون بلا بيانات تحويل (عينة):</p>
            <ul class="list-disc pe-5 text-muted space-y-1">
                @foreach($instructorsWithout as $u)
                    <li>{{ $u->name }} <span class="text-xs">({{ $u->email }})</span></li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
@endsection
