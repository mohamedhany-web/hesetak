@extends('layouts.admin')

@section('title', 'الشروط والسياسات')
@section('page_title', 'الشروط والسياسات')

@section('content')
@php
    $fieldClass = 'h-11 w-full rounded-xl border border-line bg-surface px-4 text-sm text-ink transition placeholder:text-muted focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/20';
    $areaClass = 'w-full rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink transition placeholder:text-muted focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/20';
    $labelClass = 'mb-1.5 block text-sm font-medium text-ink';
    $tabs = [
        'terms' => ['label' => 'الشروط والأحكام', 'route' => 'public.terms'],
        'privacy' => ['label' => 'سياسة الخصوصية', 'route' => 'public.privacy'],
        'refund' => ['label' => 'سياسة الاسترداد', 'route' => 'public.refund'],
    ];
    $current = $pages[$tab] ?? ['hero_sub' => '', 'intro' => '', 'sections' => []];
    $sections = $current['sections'] ?? [];
    while (count($sections) < 3) {
        $sections[] = ['title' => '', 'body' => ''];
    }
@endphp
<div class="space-y-5">
    <section class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-medium text-muted">محتوى الموقع · صفحات قانونية</p>
            <h2 class="mt-1 text-2xl font-semibold text-ink">الشروط والسياسات</h2>
            <p class="mt-1 text-sm text-muted">عدّل نصوص /terms و /privacy و /refund الظاهرة للجمهور.</p>
        </div>
        <a href="{{ route($tabs[$tab]['route']) }}" target="_blank" rel="noopener" class="inline-flex h-9 items-center gap-2 rounded-xl border border-line bg-surface px-4 text-sm font-medium text-ink-soft hover:text-accent">
            <i class="fas fa-external-link-alt text-xs"></i> معاينة الصفحة
        </a>
    </section>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
    @endif

    <div class="flex flex-wrap gap-2">
        @foreach($tabs as $key => $meta)
            <a href="{{ route('admin.legal-pages.index', ['tab' => $key]) }}"
               class="rounded-xl px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-accent text-white' : 'border border-line bg-surface text-ink-soft' }}">
                {{ $meta['label'] }}
            </a>
        @endforeach
    </div>

    <form method="POST" action="{{ route('admin.legal-pages.update') }}" class="space-y-5">
        @csrf
        @method('PUT')
        <input type="hidden" name="page" value="{{ $tab }}">

        <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft space-y-4">
            <div>
                <label class="{{ $labelClass }}" for="hero_sub">سطر الهيرو</label>
                <input id="hero_sub" name="hero_sub" class="{{ $fieldClass }}" value="{{ old('hero_sub', $current['hero_sub'] ?? '') }}">
            </div>
            <div>
                <label class="{{ $labelClass }}" for="intro">المقدمة</label>
                <textarea id="intro" name="intro" rows="4" class="{{ $areaClass }}">{{ old('intro', $current['intro'] ?? '') }}</textarea>
            </div>
        </article>

        <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft space-y-5">
            <h3 class="text-base font-semibold text-ink">الأقسام</h3>
            @foreach($sections as $i => $section)
                <div class="rounded-xl border border-line p-4 space-y-3">
                    <p class="text-xs font-bold text-muted">قسم {{ $i + 1 }}</p>
                    <div>
                        <label class="{{ $labelClass }}">العنوان</label>
                        <input name="sections[{{ $i }}][title]" class="{{ $fieldClass }}" value="{{ old('sections.'.$i.'.title', $section['title'] ?? '') }}">
                    </div>
                    <div>
                        <label class="{{ $labelClass }}">النص</label>
                        <textarea name="sections[{{ $i }}][body]" rows="5" class="{{ $areaClass }}">{{ old('sections.'.$i.'.body', $section['body'] ?? '') }}</textarea>
                    </div>
                </div>
            @endforeach
            <p class="text-xs text-muted">اترك عنواناً ونصاً فارغين لحذف القسم. يمكنك إضافة أقسام إضافية بإعادة الحفظ بعد ملء آخر صف فارغ — أو أضف صفوفاً يدوياً عبر تحديث الصفحة بعد الحفظ إن لزم.</p>
        </article>

        <div class="flex justify-end">
            <button type="submit" class="inline-flex h-11 items-center rounded-xl bg-accent px-5 text-sm font-bold text-white">حفظ المحتوى</button>
        </div>
    </form>
</div>
@endsection
