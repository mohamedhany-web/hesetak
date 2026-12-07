@extends('layouts.admin')

@section('title', 'بيانات طلب معلم - حصتك')
@section('page_title', 'مراجعة طلب التوظيف')

@section('content')
@php
    $videoUrl = $application->introVideoDisplayUrl();
    $embed = $videoUrl ? \App\Helpers\VideoHelper::getEmbedUrl($videoUrl) : null;
    $direct = $videoUrl ? \App\Helpers\VideoHelper::getDirectVideoUrl($videoUrl) : null;
    if (! $direct && $application->introVideoFileUrl()) {
        $direct = $application->introVideoFileUrl();
    }
    $photoInline = $photoInline ?? null;
    $idInline = $idInline ?? null;
    $certificateInline = $certificateInline ?? null;
    $photoFileUrl = $application->photo_path
        ? route('admin.tutor-applications.file', [$application, 'photo'])
        : null;
    $idFileUrl = $application->id_document_path
        ? route('admin.tutor-applications.file', [$application, 'id'])
        : null;
    $certificateFileUrl = $application->certificate_path
        ? route('admin.tutor-applications.file', [$application, 'certificate'])
        : null;
    $genderLabel = match ($application->gender) {
        'male' => 'ذكر',
        'female' => 'أنثى',
        default => '—',
    };
    $badgeClass = match ($application->status) {
        'activated' => 'bg-accent-soft text-accent',
        'approved' => 'bg-metal/15 text-metal',
        'rejected' => 'bg-danger/10 text-danger',
        default => 'bg-canvas-muted text-muted',
    };
    $fieldClass = 'w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink transition placeholder:text-muted focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/20';
@endphp

<div class="space-y-5">
    <section class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs font-medium text-muted">التوظيف · <span dir="ltr">{{ $application->uuid }}</span></p>
            <h2 class="mt-1 text-2xl font-semibold tracking-tight text-ink md:text-[28px]">{{ $application->full_name }}</h2>
            <p class="mt-1 text-sm text-muted">{{ $application->headline ?: 'مراجعة طلب التوظيف' }}</p>
        </div>
        <div class="admin-hero-actions flex flex-wrap items-center gap-2">
            <span class="rounded-lg px-2.5 py-1 text-xs font-medium {{ $badgeClass }}">{{ $application->statusLabel() }}</span>
            <a href="{{ route('admin.tutor-applications.index') }}" class="btn-press inline-flex h-9 items-center gap-2 rounded-xl border border-line bg-surface px-4 text-sm font-medium text-ink-soft hover:text-accent">كل الطلبات</a>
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
            <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-danger/10"><i class="fas fa-exclamation text-sm"></i></span>
            <p>{{ session('error') }}</p>
        </div>
    @endif

    @if(session('activated_email'))
        <div class="rounded-2xl border border-line bg-surface p-5 shadow-soft">
            <div class="flex items-start gap-3">
                <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-accent-soft text-accent"><i class="fas fa-user-check text-sm"></i></span>
                <div>
                    <p class="text-sm font-semibold text-ink">تم تفعيل الحساب — المعلم يسجّل بنفس الإيميل وكلمة المرور وتُفتح له لوحة المعلم:</p>
                    <p class="mt-2 font-mono text-sm font-bold text-accent" dir="ltr">{{ session('activated_email') }}</p>
                    @if(session('activated_user_uuid'))
                        <a href="{{ route('admin.users.edit', session('activated_user_uuid')) }}" class="mt-2 inline-flex text-sm font-semibold text-accent underline">فتح صفحة المستخدم</a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <div class="grid gap-5 lg:grid-cols-[1.25fr_0.75fr]">
        <div class="space-y-5">
            <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft">
                <div class="flex items-start gap-4">
                    @if($photoInline)
                        <img src="{{ $photoInline }}" alt="" class="size-20 rounded-2xl border border-line object-cover">
                    @else
                        <span class="inline-flex size-20 items-center justify-center rounded-2xl bg-canvas-muted text-xl font-bold text-muted">{{ mb_substr($application->full_name, 0, 1) }}</span>
                    @endif
                    <div>
                        <h3 class="text-lg font-semibold text-ink">{{ $application->full_name }}</h3>
                        <p class="mt-0.5 font-medium text-accent">{{ $application->headline }}</p>
                        <p class="mt-1 text-xs text-muted">مرجع الطلب <span dir="ltr">{{ $application->uuid }}</span> · {{ $application->created_at?->format('Y-m-d H:i') }}</p>
                    </div>
                </div>

                @php
                    $utmPresent = collect([
                        'utm_source' => 'المصدر (source)',
                        'utm_medium' => 'الوسيط (medium)',
                        'utm_campaign' => 'الحملة (campaign)',
                        'utm_term' => 'المصطلح (term)',
                        'utm_content' => 'المحتوى (content)',
                    ])->filter(fn ($label, $key) => filled($application->{$key}));
                @endphp
                @if($utmPresent->isNotEmpty())
                    <h4 class="mt-5 border-t border-line pt-4 text-sm font-semibold text-ink">تتبع UTM (التسويق)</h4>
                    <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                        @foreach($utmPresent as $key => $label)
                            <div>
                                <dt class="text-xs text-muted">{{ $label }}</dt>
                                <dd class="font-medium text-ink" dir="ltr">{{ $application->{$key} }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif

                <h4 class="mt-5 border-t border-line pt-4 text-sm font-semibold text-ink">البيانات الشخصية</h4>
                <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                    @foreach([
                        ['البريد', $application->email, true],
                        ['الجوال / واتساب', $application->phone ?: '—', true],
                        ['النوع', $genderLabel, false],
                        ['الجنسية', $application->nationality ?: '—', false],
                        ['الدولة / المدينة', $application->city ?: '—', false],
                        ['المؤهل', $application->education ?: '—', false],
                        ['سنوات الخبرة', $application->years_experience ?? '—', false],
                        ['الراتب المتوقع', $application->expected_salary !== null
                            ? number_format((float) $application->expected_salary, 2).' '.($application->expected_salary_currency ?: '')
                            : '—', false],
                        ['راجع بواسطة', $application->reviewedByUser->name ?? '—', false],
                    ] as [$label, $value, $ltr])
                        <div class="rounded-xl border border-line bg-canvas px-3 py-2">
                            <dt class="text-xs text-muted">{{ $label }}</dt>
                            <dd class="mt-0.5 font-semibold text-ink" @if($ltr) dir="ltr" @endif>{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </article>

            @php
                $answersBag = (array) ($application->answers ?? []);
                $weeklyAvailability = data_get($answersBag, 'weekly_availability');
                if (! is_array($weeklyAvailability) || $weeklyAvailability === []) {
                    $weeklyAvailability = data_get($answersBag, 'availability');
                }
                $availabilityDayLabels = [
                    1 => 'الأحد', 2 => 'الاثنين', 3 => 'الثلاثاء', 4 => 'الأربعاء',
                    5 => 'الخميس', 6 => 'الجمعة', 7 => 'السبت',
                ];
                $hasWeeklySlots = false;
                if (is_array($weeklyAvailability)) {
                    foreach ($weeklyAvailability as $slotTimes) {
                        $cleanTimes = array_filter(array_map(fn ($t) => trim((string) $t), (array) $slotTimes));
                        if (count($cleanTimes)) {
                            $hasWeeklySlots = true;
                            break;
                        }
                    }
                }
            @endphp
            @if($hasWeeklySlots)
                <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft">
                    <h3 class="text-base font-semibold text-ink">المواعيد المتاحة أسبوعياً</h3>
                    <p class="mt-1 text-xs text-muted">كما أدخلها المتقدّم في ملف التقديم (٤ أيام × ٣ أوقات).</p>
                    <dl class="mt-3 space-y-2 text-sm">
                        @foreach($availabilityDayLabels as $dayKey => $dayLabel)
                            @php
                                $times = array_values(array_filter(array_map(
                                    fn ($time) => trim((string) $time),
                                    (array) ($weeklyAvailability[$dayKey] ?? $weeklyAvailability[(string) $dayKey] ?? [])
                                )));
                            @endphp
                            @if(count($times))
                                <div class="rounded-xl border border-line bg-canvas px-3 py-2">
                                    <dt class="text-xs font-medium text-muted">{{ $dayLabel }}</dt>
                                    <dd class="mt-1 flex flex-wrap gap-2 font-semibold text-ink" dir="ltr">
                                        @foreach($times as $time)
                                            <span class="rounded-lg bg-surface px-2 py-1 text-xs">{{ $time }}</span>
                                        @endforeach
                                    </dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
                </article>
            @endif

            @if(is_array($application->answers) && count($application->answers))
                <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft">
                    <h3 class="text-base font-semibold text-ink">إجابات نموذج التقديم</h3>
                    <dl class="mt-3 grid gap-3 text-sm">
                        @foreach($application->answers as $answerKey => $answer)
                            @if(in_array($answerKey, ['weekly_availability', 'availability'], true)) @continue @endif
                            @if(! is_array($answer)) @continue @endif
                            @php
                                $label = $answer['label'] ?? 'حقل';
                                $isFile = ($answer['type'] ?? '') === 'file';
                                $val = $isFile
                                    ? ($answer['name'] ?? basename($answer['path'] ?? ''))
                                    : (is_array($answer['value'] ?? null) ? implode('، ', $answer['value']) : ($answer['value'] ?? '—'));
                                $fileUrl = $isFile && !empty($answer['path'])
                                    ? \App\Services\TutorApplicationStorage::publicUrl($answer['path'])
                                    : null;
                            @endphp
                            <div class="rounded-xl border border-line bg-canvas px-3 py-2">
                                <dt class="text-xs text-muted">{{ $label }}</dt>
                                <dd class="mt-0.5 font-semibold text-ink">
                                    @if($fileUrl)
                                        <a href="{{ $fileUrl }}" target="_blank" class="text-accent underline">{{ $val ?: 'فتح الملف' }}</a>
                                    @else
                                        <span class="whitespace-pre-line">{{ $val !== '' && $val !== null ? $val : '—' }}</span>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </article>
            @endif

            <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft">
                <h3 class="text-base font-semibold text-ink">تعديل النبذة والمواد</h3>
                <form method="POST" action="{{ route('admin.tutor-applications.profile', $application) }}" class="mt-3 space-y-3">
                    @csrf
                    @method('PUT')
                    <label class="block text-xs text-muted">العنوان
                        <input name="headline" value="{{ old('headline', $application->headline) }}" class="mt-1 h-11 w-full rounded-xl border border-line px-3 text-sm">
                    </label>
                    <label class="block text-xs text-muted">النبذة
                        <textarea name="bio" rows="4" class="mt-1 w-full rounded-xl border border-line px-3 py-2 text-sm">{{ old('bio', $application->bio) }}</textarea>
                    </label>
                    <label class="block text-xs text-muted">الخبرات
                        <textarea name="experience" rows="3" class="mt-1 w-full rounded-xl border border-line px-3 py-2 text-sm">{{ old('experience', $application->experience) }}</textarea>
                    </label>
                    <button type="submit" class="inline-flex h-10 items-center rounded-xl bg-accent px-4 text-sm font-medium text-white">حفظ النبذة</button>
                </form>
            </article>

            <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft">
                <h3 class="text-base font-semibold text-ink">الخبرات</h3>
                <p class="mt-2 whitespace-pre-line text-sm leading-7 text-muted">{{ $application->experience }}</p>
            </article>

            <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft">
                <h3 class="text-base font-semibold text-ink">الفيديو التعريفي</h3>
                <div class="mt-3">
                    @if($embed)
                        <div class="aspect-video overflow-hidden rounded-xl bg-ink">
                            <iframe src="{{ $embed }}" class="h-full w-full" allowfullscreen></iframe>
                        </div>
                    @elseif($direct)
                        <video controls class="w-full rounded-xl bg-ink" src="{{ $direct }}"></video>
                    @elseif($videoUrl)
                        <a href="{{ $videoUrl }}" target="_blank" class="font-semibold text-accent underline" dir="ltr">{{ $videoUrl }}</a>
                    @else
                        <p class="text-sm text-muted">لا يوجد فيديو.</p>
                    @endif
                </div>
            </article>

            @if($application->user)
                @php
                    $publicListed = $application->isActivated()
                        && \App\Services\PublicInstructorDirectory::isPubliclyListed($application->user);
                @endphp
                <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft">
                    <div class="flex items-start gap-3">
                        <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-accent-soft text-accent"><i class="fas fa-user-check text-sm"></i></span>
                        <div class="min-w-0 flex-1">
                            <h3 class="text-base font-semibold text-ink">{{ $application->isActivated() ? 'الحساب المفعّل' : 'حساب المتقدّم' }}</h3>
                            <p class="mt-1 text-sm text-muted">المستخدم: <span class="font-semibold text-ink">{{ $application->user->name }}</span></p>
                            <p class="mt-0.5 text-sm text-muted" dir="ltr">{{ $application->user->email }} · {{ $application->user->phone }}</p>
                            @if($application->isActivated())
                                <p class="mt-1 text-xs text-muted">تفعيل: {{ $application->activated_at?->format('Y-m-d H:i') }} بواسطة {{ $application->activatedByUser->name ?? '—' }}</p>
                            @else
                                <p class="mt-1 text-xs text-muted">الحساب مُنشأ عند التسجيل — الملف العام يظهر بعد التفعيل واكتمال المطابقة.</p>
                            @endif
                            <div class="mt-3 flex flex-wrap gap-2">
                                <a href="{{ route('admin.users.edit', $application->user) }}" class="btn-press inline-flex h-9 items-center gap-2 rounded-xl border border-line px-3 text-xs font-semibold text-ink hover:text-accent">إدارة المستخدم</a>
                                @if($publicListed)
                                    <a href="{{ route('public.instructors.show', $application->user) }}" target="_blank" class="btn-press inline-flex h-9 items-center gap-2 rounded-xl bg-accent px-3 text-xs font-semibold text-white">الملف العام</a>
                                @elseif($application->user->instructorProfile && Route::has('admin.personal-branding.show'))
                                    <a href="{{ route('admin.personal-branding.show', $application->user->instructorProfile) }}" class="btn-press inline-flex h-9 items-center gap-2 rounded-xl border border-line px-3 text-xs font-semibold text-ink hover:text-accent">ملف المطابقة</a>
                                @elseif($application->user && ! $application->user->instructorProfile)
                                    <span class="inline-flex h-9 items-center rounded-xl border border-dashed border-line px-3 text-xs text-muted" title="لم يُنشأ ملف مطابقة بعد">لا يوجد ملف مطابقة بعد</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </article>
            @endif
        </div>

        <div class="space-y-5">
            <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft space-y-4">
                <h3 class="text-base font-semibold text-ink">المستندات المرفوعة</h3>
                @foreach([
                    ['label' => 'الصورة الشخصية', 'url' => $photoFileUrl, 'inline' => $photoInline, 'pdf' => false],
                    ['label' => 'البطاقة / الجواز', 'url' => $idFileUrl, 'inline' => $idInline, 'pdf' => $application->idDocumentIsPdf()],
                    ['label' => 'الشهادة / الإجازة', 'url' => $certificateFileUrl, 'inline' => $certificateInline, 'pdf' => $application->certificateIsPdf()],
                ] as $doc)
                    <div>
                        <p class="mb-1.5 text-xs font-medium text-muted">{{ $doc['label'] }}</p>
                        @if($doc['inline'] && ! $doc['pdf'])
                            <div class="overflow-hidden rounded-xl border border-line bg-canvas">
                                <img src="{{ $doc['inline'] }}" alt="{{ $doc['label'] }}" class="max-h-48 w-full object-contain">
                            </div>
                        @elseif($doc['url'])
                            @if($doc['pdf'])
                                <a href="{{ $doc['url'] }}" target="_blank" rel="noopener" class="btn-press inline-flex items-center gap-2 rounded-xl border border-line bg-canvas px-4 py-3 text-sm font-semibold text-accent">
                                    <i class="fas fa-file-pdf text-danger"></i> فتح ملف PDF
                                </a>
                            @else
                                <p class="text-sm text-danger">الملف مسجّل لكن تعذر قراءته من التخزين. اطلب إعادة الرفع.</p>
                            @endif
                        @else
                            <p class="text-sm text-muted">غير مرفوع</p>
                        @endif
                    </div>
                @endforeach
            </article>

            <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft space-y-3">
                <h3 class="text-base font-semibold text-ink">المطابقة / التخصص</h3>
                @php
                    $specialty = $specialty ?? ['complete' => false, 'missing' => [], 'subject_ids' => [], 'curriculum_types' => []];
                    $previewSkills = \App\Services\TutorApplicationActivationService::previewSkillsList($application);
                @endphp
                @if($specialty['complete'])
                    <p class="text-sm text-accent font-semibold">مكتمل ✓</p>
                @else
                    <p class="text-sm text-danger">ناقص: {{ implode(' + ', $specialty['missing'] ?: ['—']) }}</p>
                @endif
                <p class="text-xs text-muted">مواد: {{ count($specialty['subject_ids'] ?? []) }} · مناهج: {{ implode(', ', $specialty['curriculum_types'] ?? []) ?: '—' }}</p>
                <p class="text-sm text-ink">المراحل: {{ implode('، ', $specialty['year_names'] ?? []) ?: '—' }}</p>
                <p class="text-sm text-ink">الصفوف: {{ implode('، ', $specialty['grade_names'] ?? []) ?: '—' }}</p>
                <div class="rounded-xl border border-line bg-canvas px-3 py-2">
                    <p class="text-xs font-medium text-muted">مهارات النشر (٣ على الأقل للتفعيل)</p>
                    @if(count($previewSkills) > 0)
                        <ul class="mt-1.5 flex flex-wrap gap-1.5">
                            @foreach(array_slice($previewSkills, 0, 12) as $skill)
                                <li class="rounded-lg bg-surface px-2 py-1 text-xs text-ink">{{ $skill }}</li>
                            @endforeach
                        </ul>
                        @if(count($previewSkills) < 3)
                            <p class="mt-1.5 text-xs text-danger">حالياً {{ count($previewSkills) }} — أكمل الخبرات/التعليم/العنوان أو المواد لتصل لثلاث مهارات.</p>
                        @endif
                    @else
                        <p class="mt-1 text-xs text-danger">لا تظهر مهارات بعد — الخبرات والعنوان والمواد تُستخدم عند التفعيل.</p>
                    @endif
                </div>
            </article>

            @if(in_array($application->status, ['pending', 'rejected'], true))
                <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft space-y-3">
                    <h3 class="text-base font-semibold text-ink">دعوة مقابلة تقنية</h3>
                    <form method="POST" action="{{ route('admin.tutor-applications.invite-interview', $application) }}">
                        @csrf
                        <button class="btn-press w-full rounded-xl bg-accent py-2.5 text-sm font-semibold text-white">دعوة لاختيار موعد</button>
                    </form>
                    <form method="POST" action="{{ route('admin.tutor-applications.reject', $application) }}" class="space-y-2">
                        @csrf
                        <textarea name="admin_notes" rows="3" class="{{ $fieldClass }}" placeholder="سبب الرفض (اختياري)">{{ old('admin_notes', $application->admin_notes) }}</textarea>
                        <button class="btn-press w-full rounded-xl bg-danger py-2.5 text-sm font-semibold text-white">رفض الطلب</button>
                    </form>
                </article>
            @endif

            @if(in_array($application->status, ['interview_pending', 'interview_scheduled'], true))
                <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft space-y-3">
                    <h3 class="text-base font-semibold text-ink">المقابلة</h3>
                    @if($application->latestInterview)
                        <p class="text-sm" dir="ltr">{{ $application->latestInterview->scheduled_at?->format('Y-m-d H:i') }} · {{ $application->latestInterview->statusLabel() }}</p>
                        <a href="{{ $application->latestInterview->effectiveJoinUrl() }}" class="text-sm font-semibold text-accent" target="_blank" rel="noopener">رابط المقابلة</a>
                    @else
                        <p class="text-sm text-muted">بانتظار اختيار المرشح لموعد.</p>
                    @endif
                    <form method="POST" action="{{ route('admin.tutor-applications.interview-passed', $application) }}">
                        @csrf
                        <button class="btn-press w-full rounded-xl bg-accent py-2.5 text-sm font-semibold text-white">تسجيل نجاح المقابلة</button>
                    </form>
                </article>
            @endif

            @if($application->status === 'blocked_no_show')
                <article class="rounded-2xl border border-danger/30 bg-surface p-5 shadow-soft space-y-3">
                    <h3 class="text-base font-semibold text-ink">محجوب — تغيب</h3>
                    <form method="POST" action="{{ route('admin.tutor-applications.unblock', $application) }}">
                        @csrf
                        <button class="btn-press w-full rounded-xl border border-line py-2.5 text-sm font-semibold">فك الحجب وإعادة الدعوة</button>
                    </form>
                </article>
            @endif

            @if(\Illuminate\Support\Facades\Schema::hasTable('tutor_hiring_banlist'))
            <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft space-y-3">
                <h3 class="text-base font-semibold text-ink">حظر التقديم (بريد / جوال)</h3>
                <p class="text-xs text-muted">يمنع إنشاء حساب جديد أو إكمال الطلب بنفس البريد أو الجوال. فك الحظر يتطلب موافقة أدمن وتوظيف.</p>
                <a href="{{ route('admin.tutor-hiring-banlist.index') }}" class="text-xs font-semibold text-accent">عرض كل الحظر النشط</a>

                @foreach(($activeBans ?? collect()) as $ban)
                    <div class="rounded-xl border border-danger/20 bg-canvas px-3 py-2 text-sm">
                        <p class="font-semibold text-danger">حظر نشط · {{ $ban->typeLabel() }}
                            @if($ban->blocked_until)
                                <span class="text-muted font-normal" dir="ltr">حتى {{ $ban->blocked_until->format('Y-m-d') }}</span>
                            @endif
                        </p>
                        @if($ban->reason)
                            <p class="mt-1 text-xs text-muted">{{ $ban->reason }}</p>
                        @endif
                        <p class="mt-2 text-xs">موافقة أدمن: {{ $ban->unblock_admin_id ? ($ban->unblockAdminUser->name ?? '✓') : 'معلّقة' }}
                            · موافقة توظيف: {{ $ban->unblock_hr_id ? ($ban->unblockHrUser->name ?? '✓') : 'معلّقة' }}</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @if(($canAdminUnblock ?? false) && ! $ban->unblock_admin_id)
                                <form method="POST" action="{{ route('admin.tutor-hiring-banlist.unblock-admin', $ban) }}">
                                    @csrf
                                    <button class="btn-press rounded-lg border border-line px-3 py-1 text-xs font-semibold">موافقة Admin على فك الحظر</button>
                                </form>
                            @endif
                            @if(($canHrUnblock ?? false) && ! $ban->unblock_hr_id)
                                <form method="POST" action="{{ route('admin.tutor-hiring-banlist.unblock-hr', $ban) }}">
                                    @csrf
                                    <button class="btn-press rounded-lg border border-line px-3 py-1 text-xs font-semibold">موافقة التوظيف على فك الحظر</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach

                <form method="POST" action="{{ route('admin.tutor-applications.hiring-ban', $application) }}" class="space-y-2 border-t border-line pt-3">
                    @csrf
                    <input type="hidden" name="email" value="{{ $application->email }}">
                    <input type="hidden" name="phone" value="{{ $application->phone }}">
                    <select name="type" class="{{ $fieldClass }}" required>
                        <option value="temporary">حظر مؤقت</option>
                        <option value="permanent">حظر دائم</option>
                    </select>
                    <input type="number" name="temporary_days" min="1" max="3650" value="30" class="{{ $fieldClass }}" placeholder="أيام الحظر (للمؤقت)">
                    <textarea name="reason" rows="2" class="{{ $fieldClass }}" placeholder="سبب الحظر (اختياري)"></textarea>
                    <button class="btn-press w-full rounded-xl bg-danger py-2.5 text-sm font-semibold text-white">تسجيل حظر على هذا المتقدم</button>
                </form>
            </article>
            @endif

            @if(in_array($application->status, ['interview_passed', 'contract_pending'], true)
                || ((!($settings['require_interview'] ?? true)) && $application->status === 'pending'))
                <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft space-y-3">
                    <h3 class="text-base font-semibold text-ink">عرض عقد وأجر</h3>
                    <form method="POST" action="{{ route('admin.tutor-applications.offer-contract', $application) }}" class="space-y-2">
                        @csrf
                        <select name="billing_type" class="{{ $fieldClass }}">
                            @foreach(($billingLabels ?? []) as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <input type="number" step="0.01" name="salary_per_session" class="{{ $fieldClass }}" placeholder="أجر الجلسة">
                        <input type="number" step="0.01" name="monthly_amount" class="{{ $fieldClass }}" placeholder="راتب شهري (إن وُجد)">
                        <textarea name="terms" rows="5" required class="{{ $fieldClass }}" placeholder="نص الشروط والعقد *">{{ old('terms', 'يلتزم المعلم بمعايير الجودة والتقارير الإلزامية وسياسات المنصة.') }}</textarea>
                        <button class="btn-press w-full rounded-xl bg-accent py-2.5 text-sm font-semibold text-white">إرسال للتوقيع</button>
                    </form>
                    @if($application->latestAgreement?->offer_token)
                        <a class="text-xs font-semibold text-accent" href="{{ route('tutor.contract.sign', $application->latestAgreement->offer_token) }}" target="_blank">رابط التوقيع</a>
                    @endif
                </article>
            @endif

            @if(in_array($application->status, ['contract_signed', 'interview_passed', 'approved'], true)
                || ((!($settings['require_contract'] ?? true)) && in_array($application->status, ['interview_passed', 'pending'], true)))
                <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft space-y-3">
                    <h3 class="text-base font-semibold text-ink">قبول نهائي للتفعيل</h3>
                    <form method="POST" action="{{ route('admin.tutor-applications.approve', $application) }}">
                        @csrf
                        <button class="btn-press w-full rounded-xl bg-accent py-2.5 text-sm font-semibold text-white">اعتماد نهائي (Approved)</button>
                    </form>
                </article>
            @endif

            @if($application->canActivateAccount())
                <article class="rounded-2xl border border-accent/30 bg-surface p-5 shadow-soft space-y-3">
                    <h3 class="text-base font-semibold text-ink">تفعيل الحساب ولوحة المعلم</h3>
                    @if($application->user)
                        <p class="text-xs font-medium text-accent" dir="ltr">{{ $application->user->email }}</p>
                    @endif
                    <form method="POST" action="{{ route('admin.tutor-applications.activate', $application) }}" onsubmit="return confirm('تأكيد تفعيل الحساب ولوحة المعلم؟')">
                        @csrf
                        <button class="btn-press w-full rounded-xl bg-accent py-3 text-sm font-semibold text-white">
                            <i class="fas fa-user-check ml-1"></i> تفعيل الحساب الآن
                        </button>
                    </form>
                </article>
            @endif

            @if($application->admin_notes && $application->status === 'rejected')
                <article class="rounded-2xl border border-line bg-surface p-5 shadow-soft">
                    <h3 class="text-base font-semibold text-ink">ملاحظات الرفض</h3>
                    <p class="mt-2 whitespace-pre-line text-sm text-muted">{{ $application->admin_notes }}</p>
                </article>
            @endif

            @unless($application->isActivated())
                <form method="POST" action="{{ route('admin.tutor-applications.destroy', $application) }}" onsubmit="return confirm('أرشفة هذا الطلب؟ (للحذف النهائي استخدم force=1 من مسؤول النظام)')">
                    @csrf
                    @method('DELETE')
                    <button class="btn-press w-full rounded-xl border border-danger/30 py-2.5 text-sm font-semibold text-danger hover:bg-danger hover:text-white">حذف الطلب</button>
                </form>
            @endunless
        </div>
    </div>
</div>
@endsection
