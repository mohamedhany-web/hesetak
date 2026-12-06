@extends('layouts.admin')

@section('title', 'محتوى الصفحة الرئيسية - حصتك')
@section('page_title', 'محتوى الصفحة الرئيسية')

@section('content')
@php
    $fieldClass = 'h-11 w-full rounded-xl border border-line bg-surface px-4 text-sm text-ink transition placeholder:text-muted focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/20';
    $areaClass = 'w-full rounded-xl border border-line bg-surface px-4 py-3 text-sm text-ink transition placeholder:text-muted focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/20';
    $labelClass = 'mb-1.5 block text-sm font-medium text-ink';
    $v = $values ?? [];
@endphp
<div class="space-y-5">
    <section class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-medium text-muted">محتوى الموقع · CMS الصفحة الرئيسية</p>
            <h2 class="mt-1 text-2xl font-semibold text-ink">تعديل الهيرو والخطوط</h2>
            <p class="mt-1 max-w-2xl text-sm text-muted">تحكّم بالنص فوق صورة الهيرو، إخفائه بالكامل، وأحجام الخطوط على الرئيسية دون تعديل ملفات الكود.</p>
        </div>
        <div class="admin-hero-actions flex flex-wrap gap-2">
            <a href="{{ url('/') }}" target="_blank" rel="noopener" class="btn-press inline-flex h-9 items-center gap-2 rounded-xl border border-line bg-surface px-4 text-sm font-medium text-ink-soft transition hover:border-accent/30 hover:text-accent">
                <i class="fas fa-external-link-alt text-xs"></i>
                معاينة الرئيسية
            </a>
        </div>
    </section>

    @if(session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
    @endif

    <form action="{{ route('admin.homepage-cms.update') }}" method="POST" class="space-y-5" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft sm:p-6 space-y-4">
            <h3 class="text-base font-semibold text-ink">صورة الهيرو</h3>
            @if(!empty($heroPreviewUrl))
                <img src="{{ $heroPreviewUrl }}" alt="" class="max-h-48 w-auto rounded-xl border border-line object-cover">
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="{{ $labelClass }}">رفع صورة جديدة</label>
                    <input type="file" name="home_hero_image" accept="image/*" class="{{ $fieldClass }}">
                </div>
                <div class="flex items-end pb-1">
                    <label class="inline-flex items-center gap-2 text-sm text-ink">
                        <input type="checkbox" name="remove_home_hero_image" value="1" class="rounded border-line">
                        إزالة الصورة والعودة للافتراضي
                    </label>
                </div>
            </div>
        </article>

        <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft sm:p-6 space-y-4">
            <h3 class="text-base font-semibold text-ink">النص فوق الصورة</h3>
            <label class="inline-flex items-center gap-2 text-sm font-medium text-ink">
                <input type="checkbox" name="home_hero_hide_text" value="1" class="rounded border-line"
                       @checked(old('home_hero_hide_text', ($v['home_hero_hide_text'] ?? '') === '1'))>
                إخفاء كل النص فوق صورة الهيرو (صورة فقط)
            </label>
            <label class="inline-flex items-center gap-2 text-sm font-medium text-ink">
                <input type="checkbox" name="home_hero_show_search" value="1" class="rounded border-line"
                       @checked(old('home_hero_show_search', ($v['home_hero_show_search'] ?? '1') !== '0'))>
                إظهار صندوق البحث ومسار المنهج
            </label>
            <p class="text-xs text-muted">اترك الحقل فارغاً لاستخدام النص الافتراضي من الترجمة.</p>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="space-y-3">
                    <p class="text-xs font-semibold text-accent">عربي</p>
                    <div>
                        <label class="{{ $labelClass }}">سطر علوي (eyebrow)</label>
                        <input type="text" name="home_hero_eyebrow_ar" value="{{ old('home_hero_eyebrow_ar', $v['home_hero_eyebrow_ar'] ?? '') }}" class="{{ $fieldClass }}">
                    </div>
                    <div>
                        <label class="{{ $labelClass }}">العنوان الرئيسي (يُسمح بـ &lt;br&gt; و &lt;em&gt;)</label>
                        <textarea name="home_hero_title_ar" rows="3" class="{{ $areaClass }}">{{ old('home_hero_title_ar', $v['home_hero_title_ar'] ?? '') }}</textarea>
                    </div>
                    <div>
                        <label class="{{ $labelClass }}">الوصف</label>
                        <textarea name="home_hero_lead_ar" rows="3" class="{{ $areaClass }}">{{ old('home_hero_lead_ar', $v['home_hero_lead_ar'] ?? '') }}</textarea>
                    </div>
                    <div>
                        <label class="{{ $labelClass }}">زر أساسي</label>
                        <input type="text" name="home_hero_cta_primary_ar" value="{{ old('home_hero_cta_primary_ar', $v['home_hero_cta_primary_ar'] ?? '') }}" class="{{ $fieldClass }}">
                    </div>
                    <div>
                        <label class="{{ $labelClass }}">زر ثانوي</label>
                        <input type="text" name="home_hero_cta_secondary_ar" value="{{ old('home_hero_cta_secondary_ar', $v['home_hero_cta_secondary_ar'] ?? '') }}" class="{{ $fieldClass }}">
                    </div>
                </div>
                <div class="space-y-3">
                    <p class="text-xs font-semibold text-accent">English</p>
                    <div>
                        <label class="{{ $labelClass }}">Eyebrow</label>
                        <input type="text" name="home_hero_eyebrow_en" value="{{ old('home_hero_eyebrow_en', $v['home_hero_eyebrow_en'] ?? '') }}" class="{{ $fieldClass }}" dir="ltr">
                    </div>
                    <div>
                        <label class="{{ $labelClass }}">Title HTML</label>
                        <textarea name="home_hero_title_en" rows="3" class="{{ $areaClass }}" dir="ltr">{{ old('home_hero_title_en', $v['home_hero_title_en'] ?? '') }}</textarea>
                    </div>
                    <div>
                        <label class="{{ $labelClass }}">Lead</label>
                        <textarea name="home_hero_lead_en" rows="3" class="{{ $areaClass }}" dir="ltr">{{ old('home_hero_lead_en', $v['home_hero_lead_en'] ?? '') }}</textarea>
                    </div>
                    <div>
                        <label class="{{ $labelClass }}">Primary CTA</label>
                        <input type="text" name="home_hero_cta_primary_en" value="{{ old('home_hero_cta_primary_en', $v['home_hero_cta_primary_en'] ?? '') }}" class="{{ $fieldClass }}" dir="ltr">
                    </div>
                    <div>
                        <label class="{{ $labelClass }}">Secondary CTA</label>
                        <input type="text" name="home_hero_cta_secondary_en" value="{{ old('home_hero_cta_secondary_en', $v['home_hero_cta_secondary_en'] ?? '') }}" class="{{ $fieldClass }}" dir="ltr">
                    </div>
                </div>
            </div>
        </article>

        <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft sm:p-6 space-y-4">
            <h3 class="text-base font-semibold text-ink">الخطوط والأحجام</h3>
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="{{ $labelClass }}">مقياس خط الصفحة (0.85 – 1.35)</label>
                    <input type="number" step="0.05" min="0.85" max="1.35" name="home_font_scale"
                           value="{{ old('home_font_scale', $v['home_font_scale'] !== '' ? $v['home_font_scale'] : '1') }}"
                           class="{{ $fieldClass }}" dir="ltr">
                    <p class="mt-1 text-xs text-muted">1 = الحجم الافتراضي. 1.1 أكبر قليلاً.</p>
                </div>
                <div>
                    <label class="{{ $labelClass }}">حجم عنوان الهيرو (اختياري)</label>
                    <input type="text" name="home_hero_title_size" placeholder="مثل 2.2rem"
                           value="{{ old('home_hero_title_size', $v['home_hero_title_size'] ?? '') }}"
                           class="{{ $fieldClass }}" dir="ltr">
                </div>
                <div>
                    <label class="{{ $labelClass }}">حجم وصف الهيرو (اختياري)</label>
                    <input type="text" name="home_hero_lead_size" placeholder="مثل 1.05rem"
                           value="{{ old('home_hero_lead_size', $v['home_hero_lead_size'] ?? '') }}"
                           class="{{ $fieldClass }}" dir="ltr">
                </div>
            </div>
            <p class="text-xs text-muted">عائلة الخط الأساسية ثابتة حالياً (IBM Plex Sans Arabic). تغيير العائلة يحتاج تحديث تصميم المنصة.</p>
        </article>

        <div class="flex flex-wrap justify-end gap-3">
            <button type="submit" class="btn-press inline-flex h-11 items-center gap-2 rounded-xl bg-accent px-6 text-sm font-semibold text-white hover:bg-[#0d4f4a]">
                <i class="fas fa-save text-xs"></i>
                حفظ محتوى الرئيسية
            </button>
        </div>
    </form>
</div>
@endsection
