<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\AcademicSubject;
use App\Models\AcademicYear;
use App\Models\ServicePackage;
use App\Models\User;
use App\Services\CustomServicePackagePricingService;
use App\Services\OneToOneAvailabilityService;
use App\Services\PackageCart;
use App\Services\PackageBookingUpsellSettings;
use App\Services\PackageSlotProposalService;
use App\Services\PricingStorefrontCatalog;
use App\Services\PublicInstructorDirectory;
use App\Support\AcademicSubjectMatcher;
use App\Support\AppTimezone;
use App\Support\HesetakMatchCatalog;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * مسار: الباقة → المعلمون → المواعيد → تفاصيل/سلة → الدفع
 */
class PackageBookingController extends Controller
{
    public function teachers(Request $request, ServicePackage $servicePackage): View
    {
        abort_unless($servicePackage->is_active && ! $servicePackage->tutoring_group_id, 404);

        $servicePackage->load(['academicSubject:id,name,slug,academic_year_id,curriculum_type']);
        if (Schema::hasTable('service_package_subjects')) {
            $servicePackage->load(['subjects' => function ($q) {
                $q->select(
                    'academic_subjects.id',
                    'academic_subjects.name',
                    'academic_subjects.slug',
                    'academic_subjects.academic_year_id',
                    'academic_subjects.curriculum_type',
                    'academic_subjects.order'
                );
                if (method_exists(AcademicSubject::class, 'years')) {
                    $q->with(['years:id']);
                }
            }]);
        }

        $isMixed = $servicePackage->isMixedPackage();
        $maxSubjects = $servicePackage->maxSelectableSubjects();

        // بعد أول تغيير فلتر يصل year/curriculum في الطلب → المواد من كتالوج المنهج والمرحلة المختارين.
        $userFiltered = $request->has('year') || $request->has('curriculum');
        $curriculum = trim((string) $request->query('curriculum', $servicePackage->curriculum_type ?? ''));
        $yearId = $request->filled('year')
            ? $request->integer('year')
            : (! $userFiltered && $servicePackage->academic_year_id ? (int) $servicePackage->academic_year_id : null);

        $years = Schema::hasTable('academic_years')
            ? AcademicYear::query()
                ->publicCatalog()
                ->when($curriculum !== '', fn ($q) => $q->forCurriculumType($curriculum))
                ->ordered()
                ->get(['id', 'name', 'slug', 'curriculum_type'])
            : collect();

        $subjects = $this->subjectsForSelection($servicePackage, $yearId, $curriculum, $userFiltered);

        $subjectId = $request->filled('subject')
            ? $request->integer('subject')
            : (! $userFiltered && $servicePackage->academic_subject_id ? (int) $servicePackage->academic_subject_id : null);
        if ($subjectId && ! $subjects->contains('id', $subjectId)) {
            $subjectId = null;
        }

        $selectedSubjectIds = collect($request->input('subjects', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0 && $subjects->contains('id', $id))
            ->unique()
            ->values()
            ->all();
        if ($selectedSubjectIds === [] && $subjectId) {
            $selectedSubjectIds = [$subjectId];
        }
        if ($isMixed && $maxSubjects !== null && $maxSubjects > 0 && count($selectedSubjectIds) > $maxSubjects) {
            $selectedSubjectIds = array_slice($selectedSubjectIds, 0, $maxSubjects);
        }

        $visibleSubjects = $selectedSubjectIds !== []
            ? $subjects->whereIn('id', $selectedSubjectIds)->values()
            : ($isMixed
                ? collect()
                : ($userFiltered ? collect() : $subjects->take(24)->values()));

        $teachersBySubject = $isMixed
            ? $this->buildTeachersBySubject($visibleSubjects, $yearId, $curriculum)
            : [];

        $profiles = collect();
        if (! $isMixed) {
            $profiles = $this->teacherProfilesForBooking($yearId, $subjectId, $curriculum);
            if ($profiles->isEmpty() && $yearId) {
                $profiles = $this->teacherProfilesForBooking(null, $subjectId, $curriculum);
            }
        }

        $isUrgent = $request->boolean('urgent') || $request->query('urgent') === '1';

        $weeklyOptions = CustomServicePackagePricingService::PRIVATE_WEEKLY_OPTIONS;
        $weekly = $request->integer('weekly') ?: ($isUrgent ? 1 : 2);
        $weeks = $request->integer('weeks') ?: ($isUrgent ? 1 : 4);
        if ($isMixed) {
            $sessions = max(1, (int) $servicePackage->units_count);
            $weekly = max(1, min(6, $weekly));
            $weeks = max(1, min(16, $weeks));
            ['unit' => $unit, 'total' => $total] = $this->selectionPricing(
                $servicePackage,
                $sessions,
                $yearId,
                $subjectId,
                $curriculum,
                false,
            );
        } else {
            if (! in_array($weekly, $weeklyOptions, true)) {
                $weekly = 2;
            }
            $weeks = max(1, min(16, $weeks));
            $sessions = $this->resolveSessionsCount($request, $weekly, $weeks, $isUrgent);
            ['unit' => $unit, 'total' => $total] = $this->selectionPricing($servicePackage, $sessions, $yearId, $subjectId, $curriculum, $isUrgent);
        }

        $subjectName = $subjectId
            ? (string) (AcademicSubject::query()->whereKey($subjectId)->value('name') ?? '')
            : '';
        $displayName = $isMixed
            ? $servicePackage->name
            : ($subjectName !== ''
                ? ((app()->getLocale() === 'ar' ? 'باقة ' : '').$subjectName.(app()->getLocale() === 'ar' ? '' : ' package'))
                : $servicePackage->name);
        $scheduleCopy = $isMixed
            ? (app()->getLocale() === 'ar'
                ? sprintf('باقة متنوعة · %d حصة · سعر ثابت', $sessions)
                : sprintf('Mixed package · %d sessions · fixed price', $sessions))
            : (app()->getLocale() === 'ar'
                ? ($sessions > 8
                    ? sprintf('%d حصص أسبوعياً لمدة %d أسابيع (إجمالي %d حصة)', $weekly, $weeks, $sessions)
                    : sprintf('%d حصة · %d أسبوعياً × %d أسابيع', $sessions, $weekly, $weeks))
                : sprintf('%d sessions · %d / week × %d weeks', $sessions, $weekly, $weeks));

        $isRtl = app()->getLocale() === 'ar';

        return view('public.package-booking-teachers', [
            'package' => $servicePackage,
            'pbtUpsellCtaUrl' => PackageBookingUpsellSettings::resolveCtaUrl(),
            'pbtUpsellCtaLabel' => PackageBookingUpsellSettings::resolveCtaLabel($isRtl),
            'displayName' => $displayName,
            'scheduleCopy' => $scheduleCopy,
            'lockSubject' => false,
            'visibleSubjects' => $visibleSubjects,
            'isMixed' => $isMixed,
            'maxSubjects' => $maxSubjects,
            'teachersBySubject' => $teachersBySubject,
            'selectedSubjectIds' => $selectedSubjectIds,
            'years' => $years,
            'subjects' => $subjects,
            'yearId' => $yearId,
            'subjectId' => $subjectId,
            'curriculum' => $curriculum,
            'curriculumTypes' => HesetakMatchCatalog::curriculumTypes(),
            'profiles' => $profiles,
            'weekly' => $weekly,
            'weeks' => $weeks,
            'sessions' => $sessions,
            'isUrgent' => $isUrgent,
            'unitPrice' => $unit,
            'totalPrice' => $total,
            'weeklyOptions' => $weeklyOptions,
            'cartCount' => PackageCart::count(),
            'mcActive' => 'pricing',
            'bodyClass' => 'mc-body--dir',
            'pageTitle' => $displayName.' — '.__('landing.nav.brand'),
            'activePopupAd' => \App\Services\PopupAdResolver::forPage($request, \App\Models\PopupAd::PAGE_PACKAGE_TEACHERS),
        ]);
    }

    public function mixedSchedule(Request $request, ServicePackage $servicePackage): View|RedirectResponse
    {
        abort_unless($servicePackage->is_active && $servicePackage->isMixedPackage(), 404);

        $yearId = $request->filled('year') ? $request->integer('year') : null;
        $curriculum = trim((string) $request->query('curriculum', $servicePackage->curriculum_type ?? ''));
        $sessions = max(1, (int) $servicePackage->units_count);
        ['unit' => $unit, 'total' => $total] = $this->selectionPricing(
            $servicePackage,
            $sessions,
            $yearId,
            null,
            $curriculum !== '' ? $curriculum : null,
            false,
        );

        $subjectIds = collect($request->input('subjects', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();
        if ($subjectIds === [] && $request->filled('subject')) {
            $subjectIds = [(int) $request->integer('subject')];
        }
        $mixedCap = $servicePackage->maxSelectableSubjects();
        if ($mixedCap !== null && $mixedCap > 0 && count($subjectIds) > $mixedCap) {
            $subjectIds = array_slice($subjectIds, 0, $mixedCap);
        }

        $subjects = AcademicSubject::query()
            ->whereIn('id', $subjectIds)
            ->orderBy('order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        if ($subjects->isEmpty()) {
            return redirect()
                ->route('public.package-booking.teachers', array_filter([
                    'servicePackage' => $servicePackage->id,
                    'year' => $yearId,
                    'curriculum' => $curriculum !== '' ? $curriculum : null,
                ]))
                ->with('error', app()->getLocale() === 'ar'
                    ? 'اختر مادة واحدة على الأقل ثم تابع لتحديد المواعيد.'
                    : 'Select at least one subject, then continue to scheduling.');
        }

        $instructorMap = collect($request->input('instructors', []))
            ->mapWithKeys(fn ($tid, $sid) => [(int) $sid => (int) $tid])
            ->filter(fn ($tid) => $tid > 0);

        $viewerTz = AppTimezone::forUser(auth()->user());
        $sessionMinutes = (int) ($servicePackage->session_minutes ?: 60);
        $subjectCards = $subjects->map(function (AcademicSubject $subject) use (
            $yearId,
            $curriculum,
            $instructorMap,
            $viewerTz,
            $sessionMinutes,
        ) {
            $sid = (int) $subject->id;
            $teachers = $this->teacherProfilesForBooking($yearId, $sid, $curriculum);
            if ($teachers->isEmpty() && $yearId) {
                $teachers = $this->teacherProfilesForBooking(null, $sid, $curriculum);
            }
            $instructorId = (int) ($instructorMap->get($sid) ?? 0);
            $instructor = $instructorId > 0
                ? User::query()->whereKey($instructorId)->whereIn('role', ['instructor', 'teacher'])->first()
                : null;
            $slotsPayload = $instructor
                ? $this->slotsPayloadForInstructor((int) $instructor->id, $viewerTz, $sessionMinutes)
                : ['slots' => collect(), 'slotsByDate' => []];

            return [
                'subject' => $subject,
                'teachers' => $teachers,
                'instructor' => $instructor,
                'slots' => $slotsPayload['slots'],
                'slotsByDate' => $slotsPayload['slotsByDate'],
            ];
        })->values();

        return view('public.package-booking-mixed-schedule', [
            'package' => $servicePackage,
            'subjectCards' => $subjectCards,
            'selectedSubjectIds' => $subjectIds,
            'yearId' => $yearId,
            'curriculum' => $curriculum,
            'sessions' => $sessions,
            'unitPrice' => $unit,
            'totalPrice' => $total,
            'viewerTz' => $viewerTz,
            'cartCount' => PackageCart::count(),
            'mcActive' => 'pricing',
            'bodyClass' => 'mc-body--dir',
            'pageTitle' => $servicePackage->name.' — '.(app()->getLocale() === 'ar' ? 'مواعيد الباقة' : 'Package schedule'),
        ]);
    }

    public function mixedScheduleSlots(Request $request, ServicePackage $servicePackage): JsonResponse
    {
        abort_unless($servicePackage->is_active && $servicePackage->isMixedPackage(), 404);

        $data = $request->validate([
            'subject_id' => ['required', 'integer', 'min:1'],
            'instructor_id' => ['required', 'integer', 'min:1'],
        ]);

        $instructor = User::query()
            ->whereKey((int) $data['instructor_id'])
            ->whereIn('role', ['instructor', 'teacher'])
            ->first();

        if (! $instructor) {
            return response()->json(['message' => 'معلم غير صالح.'], 422);
        }

        $viewerTz = AppTimezone::forUser(auth()->user());
        $sessionMinutes = (int) ($servicePackage->session_minutes ?: 60);
        $slotsPayload = $this->slotsPayloadForInstructor((int) $instructor->id, $viewerTz, $sessionMinutes);

        return response()->json([
            'instructor_name' => (string) $instructor->name,
            'slots' => $slotsPayload['slots']->map(fn (array $slot) => [
                'value' => $slot['starts_at'],
                'label' => $slot['label'],
            ])->values()->all(),
            'slotsByDate' => $slotsPayload['slotsByDate'],
        ]);
    }

    public function addMixedToCart(Request $request, ServicePackage $servicePackage): RedirectResponse
    {
        abort_unless($servicePackage->is_active && $servicePackage->isMixedPackage(), 404);

        $data = $request->validate([
            'year_id' => ['nullable', 'integer'],
            'curriculum_type' => ['nullable', 'string', 'max:32'],
            'sessions' => ['nullable', 'integer', 'min:1', 'max:200'],
            'subjects' => ['required', 'array', 'min:1'],
            'subjects.*.subject_id' => ['required', 'integer'],
            'subjects.*.instructor_id' => ['required', 'integer'],
            'subjects.*.schedule_notes' => ['nullable', 'string', 'max:1000'],
            'subjects.*.suggested_slots' => ['nullable', 'array'],
            'subjects.*.suggested_slots.*' => ['string', 'max:64'],
            'subjects.*.proposed' => ['nullable', 'array', 'max:'.PackageSlotProposalService::MAX_SLOTS],
            'subjects.*.proposed.*.date' => ['nullable', 'date'],
            'subjects.*.proposed.*.hour' => ['nullable', 'integer', 'min:1', 'max:12'],
            'subjects.*.proposed.*.minute' => ['nullable', 'in:00,15,30,45'],
            'subjects.*.proposed.*.period' => ['nullable', 'in:AM,PM'],
        ]);

        $viewerTz = AppTimezone::forUser(auth()->user());
        $lines = [];
        foreach ($data['subjects'] as $row) {
            $sid = (int) $row['subject_id'];
            $iid = (int) $row['instructor_id'];
            if ($sid < 1 || $iid < 1) {
                continue;
            }

            $notes = trim((string) ($row['schedule_notes'] ?? ''));
            $picked = collect($row['suggested_slots'] ?? [])->filter()->take(PackageSlotProposalService::MAX_SLOTS)
                ->map(fn ($iso) => $this->formatSlotForNotes((string) $iso, $viewerTz))
                ->filter()
                ->all();
            if ($picked !== []) {
                $notes = trim($notes."\nمواعيد مختارة: ".implode(' ، ', $picked));
            }
            $proposedLabels = PackageSlotProposalService::parseCustomSlots($row['proposed'] ?? [], $viewerTz)
                ->map(fn ($slot) => $this->formatSlotForNotes($slot->toIso8601String(), $viewerTz))
                ->filter()
                ->all();
            if ($proposedLabels !== []) {
                $notes = trim($notes."\nمواعيد مقترحة: ".implode(' ، ', $proposedLabels));
            }

            $lines[] = [
                'subject_id' => $sid,
                'instructor_id' => $iid,
                'schedule_notes' => $notes !== '' ? $notes : null,
            ];
        }

        if (count($lines) === 0) {
            return back()->withInput()->with('error', 'اختر معلماً لكل مادة.');
        }

        try {
            PackageCart::addMixedBundle([
                'package_id' => (int) $servicePackage->id,
                'year_id' => isset($data['year_id']) ? (int) $data['year_id'] : null,
                'curriculum_type' => $data['curriculum_type'] ?? null,
                'sessions' => (int) ($data['sessions'] ?? $servicePackage->units_count),
                'subject_lines' => $lines,
                'label' => $servicePackage->name,
            ]);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('public.package-cart.index')
            ->with('success', 'أُضيفت الباقة المتنوعة إلى السلة.');
    }

    public function slots(Request $request, ServicePackage $servicePackage, User $instructor): View|RedirectResponse
    {
        abort_unless($servicePackage->is_active, 404);
        abort_unless(in_array($instructor->role, ['instructor', 'teacher'], true), 404);

        if ($servicePackage->isMixedPackage()) {
            $subjectId = $request->integer('subject') ?: null;

            return redirect()->route('public.package-booking.mixed-schedule', array_filter([
                'servicePackage' => $servicePackage->id,
                'year' => $request->integer('year') ?: null,
                'curriculum' => trim((string) $request->query('curriculum', '')) ?: null,
                'subjects' => $subjectId ? [$subjectId] : $request->input('subjects', []),
                'instructors' => $subjectId ? [$subjectId => (int) $instructor->id] : null,
                'sessions' => $request->integer('sessions') ?: null,
            ]));
        }

        $yearId = $request->integer('year') ?: null;
        $subjectId = $request->integer('subject') ?: null;
        $curriculum = trim((string) $request->query('curriculum', ''));
        $isUrgent = $request->boolean('urgent') || $request->query('urgent') === '1';
        $weekly = max(1, min(6, $request->integer('weekly') ?: ($isUrgent ? 1 : 2)));
        $weeks = max(1, min(16, $request->integer('weeks') ?: ($isUrgent ? 1 : 4)));
        $sessions = $this->resolveSessionsCount($request, $weekly, $weeks, $isUrgent);
        ['unit' => $unit, 'total' => $total] = $this->selectionPricing($servicePackage, $sessions, $yearId, $subjectId, $curriculum, $isUrgent);

        $viewerTz = AppTimezone::forUser(auth()->user());
        $slotsPayload = $this->slotsPayloadForInstructor(
            (int) $instructor->id,
            $viewerTz,
            (int) ($servicePackage->session_minutes ?: 60)
        );
        $slots = $slotsPayload['slots'];
        $slotsByDate = $slotsPayload['slotsByDate'];

        $profile = $instructor->instructorProfile;

        return view('public.package-booking-slots', [
            'package' => $servicePackage,
            'instructor' => $instructor,
            'profile' => $profile,
            'slots' => $slots,
            'slotsByDate' => $slotsByDate,
            'yearId' => $yearId,
            'subjectId' => $subjectId,
            'curriculum' => $curriculum,
            'weekly' => $weekly,
            'weeks' => $weeks,
            'sessions' => $sessions,
            'isUrgent' => $isUrgent,
            'unitPrice' => $unit,
            'totalPrice' => $total,
            'viewerTz' => $viewerTz,
            'cartCount' => PackageCart::count(),
            'mcActive' => 'pricing',
            'bodyClass' => 'mc-body--dir',
            'pageTitle' => $instructor->name.' — '.$servicePackage->name,
        ]);
    }

    public function addToCart(Request $request, ServicePackage $servicePackage): RedirectResponse
    {
        $request->merge([
            'year_id' => $request->filled('year_id') ? $request->input('year_id') : null,
            'subject_id' => $request->filled('subject_id') ? $request->input('subject_id') : null,
            'instructor_id' => $request->filled('instructor_id') ? $request->input('instructor_id') : null,
            'weekly_sessions' => $request->filled('weekly_sessions') ? $request->input('weekly_sessions') : null,
            'weeks' => $request->filled('weeks') ? $request->input('weeks') : null,
            'sessions' => $request->filled('sessions') ? $request->input('sessions') : null,
            'curriculum_type' => $request->filled('curriculum_type') ? $request->input('curriculum_type') : null,
        ]);

        $data = $request->validate([
            'curriculum_type' => ['nullable', 'string', 'max:32'],
            'year_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'instructor_id' => ['nullable', 'integer'],
            'weekly_sessions' => ['nullable', 'integer', 'min:1', 'max:6'],
            'weeks' => ['nullable', 'integer', 'min:1', 'max:16'],
            'sessions' => ['nullable', 'integer', 'min:1', 'max:200'],
            'urgent' => ['nullable', 'boolean'],
            'schedule_notes' => ['nullable', 'string', 'max:1000'],
            'suggested_slots' => ['nullable', 'array'],
            'suggested_slots.*' => ['string', 'max:64'],
            'proposed' => ['nullable', 'array', 'max:'.PackageSlotProposalService::MAX_SLOTS],
            'proposed.*.date' => ['nullable', 'date'],
            'proposed.*.hour' => ['nullable', 'integer', 'min:1', 'max:12'],
            'proposed.*.minute' => ['nullable', 'in:00,15,30,45'],
            'proposed.*.period' => ['nullable', 'in:AM,PM'],
        ]);

        $isUrgent = $request->boolean('urgent') || $request->query('urgent') === '1';
        $weekly = (int) ($data['weekly_sessions'] ?? ($isUrgent ? 1 : 2));
        $weeks = (int) ($data['weeks'] ?? ($isUrgent ? 1 : 4));
        $sessions = $isUrgent ? 1 : (int) ($data['sessions'] ?? ($weekly * $weeks));

        $notes = trim((string) ($data['schedule_notes'] ?? ''));
        $viewerTz = AppTimezone::forUser(auth()->user());
        $picked = collect($data['suggested_slots'] ?? [])->filter()->take(PackageSlotProposalService::MAX_SLOTS)
            ->map(fn ($iso) => $this->formatSlotForNotes((string) $iso, $viewerTz))
            ->filter()
            ->all();
        if ($picked !== []) {
            $notes = trim($notes."\nمواعيد مختارة: ".implode(' ، ', $picked));
        }
        $proposedLabels = PackageSlotProposalService::parseCustomSlots($data['proposed'] ?? [], $viewerTz)
            ->map(fn ($slot) => $this->formatSlotForNotes($slot->toIso8601String(), $viewerTz))
            ->filter()
            ->all();
        if ($proposedLabels !== []) {
            $notes = trim($notes."\nمواعيد مقترحة: ".implode(' ، ', $proposedLabels));
        }

        $subjectId = isset($data['subject_id']) ? (int) $data['subject_id'] : null;
        $label = $servicePackage->name;
        if ($subjectId) {
            $subjectName = AcademicSubject::query()->whereKey($subjectId)->value('name');
            if ($subjectName) {
                $label = 'باقة '.$subjectName;
            }
        }

        try {
            PackageCart::add([
                'package_id' => (int) $servicePackage->id,
                'year_id' => isset($data['year_id']) ? (int) $data['year_id'] : null,
                'subject_id' => $subjectId,
                'curriculum_type' => $data['curriculum_type'] ?? null,
                'instructor_id' => isset($data['instructor_id']) ? (int) $data['instructor_id'] : null,
                'urgent' => $isUrgent,
                'weekly_sessions' => $weekly,
                'sessions' => $sessions,
                'schedule_notes' => $notes !== '' ? $notes : null,
                'label' => $label,
            ]);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('public.package-cart.index')
            ->with('success', 'أُضيفت الباقة إلى السلة.');
    }

    /**
     * عدد الحصص = حصص/أسبوع × الأسابيع عند تغيير أيٍّ منهما؛ وإلا العدد القادم من بطاقة الباقة (sessions).
     */
    private function resolveSessionsCount(Request $request, int $weekly, int $weeks, bool $isUrgent = false): int
    {
        if ($isUrgent) {
            return 1;
        }

        if ($request->filled('sessions') && ! $request->filled('weekly') && ! $request->filled('weeks')) {
            return max(1, min(200, $request->integer('sessions')));
        }

        return max(1, min(200, $weekly * $weeks));
    }

    /**
     * @return array{unit: float, total: float}
     */
    private function selectionPricing(
        ServicePackage $package,
        int $sessions,
        ?int $yearId = null,
        ?int $subjectId = null,
        ?string $curriculum = null,
        bool $isUrgent = false,
    ): array {
        return app(PricingStorefrontCatalog::class)->quoteForSelection($package, $sessions, $yearId, $subjectId, $curriculum, $isUrgent);
    }

    /**
     * مواد الاختيار: كتالوج المنهج والمرحلة المختارين بعد الفلترة، وإلا مواد الباقة المحددة من الإدارة.
     *
     * @return \Illuminate\Support\Collection<int, AcademicSubject>
     */
    private function subjectsForSelection(ServicePackage $package, ?int $yearId, string $curriculum, bool $userFiltered)
    {
        if ($package->isMixedPackage()) {
            $allPackage = $this->packageSubjectsFor($package, null, '');
            if (! $yearId && $curriculum === '') {
                return $allPackage;
            }

            $filtered = $this->packageSubjectsFor($package, $yearId, $curriculum);
            if ($filtered->isNotEmpty()) {
                return $filtered;
            }

            // مواد الباقة غير مربوطة بالمرحلة/المنهج: اعرض كتالوج المرحلة المختارة،
            // مع تفضيل التقاطع بالاسم مع مواد الباقة إن وُجدت.
            $catalog = $this->catalogSubjectsFor($yearId, $curriculum);
            if ($allPackage->isEmpty()) {
                return $catalog;
            }

            $packageIds = $allPackage->pluck('id')->all();
            $byId = $catalog->whereIn('id', $packageIds)->values();
            if ($byId->isNotEmpty()) {
                return $byId;
            }

            $packageNames = $allPackage
                ->map(fn ($s) => mb_strtolower(trim((string) $s->name)))
                ->filter()
                ->values();
            $byName = $catalog->filter(function ($subject) use ($packageNames) {
                return $packageNames->contains(mb_strtolower(trim((string) $subject->name)));
            })->values();

            return $byName->isNotEmpty() ? $byName : $catalog;
        }

        // باقة فردية: بعد اختيار المرحلة/المنهج اعرض مواد الكتالوج المطابقة فقط (لا قائمة «مواد الباقة» العريضة).
        if ($userFiltered) {
            return $this->catalogSubjectsFor($yearId, $curriculum);
        }

        $fromPackage = $this->packageSubjectsFor($package, $yearId, $curriculum);
        if ($fromPackage->isNotEmpty()) {
            return $fromPackage;
        }

        return $this->catalogSubjectsFor($yearId, $curriculum);
    }

    /**
     * @return \Illuminate\Support\Collection<int, AcademicSubject>
     */
    private function catalogSubjectsFor(?int $yearId, string $curriculum)
    {
        if (! Schema::hasTable('academic_subjects')) {
            return collect();
        }

        return AcademicSubject::query()
            ->active()
            ->when($yearId, fn ($q) => $q->forYear($yearId))
            ->when($curriculum !== '', fn ($q) => $q->forCurriculumType($curriculum))
            ->ordered()
            ->limit(500)
            ->get(['id', 'name', 'slug', 'academic_year_id', 'curriculum_type']);
    }

    /**
     * @return \Illuminate\Support\Collection<int, AcademicSubject>
     */
    private function packageSubjectsFor(ServicePackage $package, ?int $yearId, string $curriculum)
    {
        $subjects = $package->relationLoaded('subjects') && $package->subjects->isNotEmpty()
            ? $package->subjects->sortBy([['order', 'asc'], ['name', 'asc']])->values()
            : collect(array_filter([$package->academicSubject]));

        if ($yearId) {
            $subjects = $subjects->filter(function ($subject) use ($yearId) {
                if ((int) ($subject->academic_year_id ?? 0) === $yearId) {
                    return true;
                }

                return method_exists($subject, 'years')
                    && $subject->years()->where('academic_years.id', $yearId)->exists();
            });
        }
        if ($curriculum !== '') {
            $subjects = $subjects->filter(fn ($subject) => $subject->matchesCurriculumType($curriculum));
        }

        return $subjects->values();
    }

    private function formatSlotForNotes(string $iso, string $timezone): ?string
    {
        try {
            return Carbon::parse($iso)->timezone($timezone)->format('Y-m-d g:i A');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{slots: \Illuminate\Support\Collection, slotsByDate: array<string, array{label: string, slots: list<array{iso: string, time: string, period: string}>}>}
     */
    private function slotsPayloadForInstructor(int $instructorId, string $viewerTz, int $sessionMinutes): array
    {
        $slots = OneToOneAvailabilityService::availableSlots(
            $instructorId,
            now(),
            now()->addDays(21),
            $sessionMinutes
        )->map(function (array $slot) use ($viewerTz) {
            /** @var Carbon $starts */
            $starts = $slot['starts_at']->copy()->utc();
            $local = $starts->copy()->timezone($viewerTz);
            $hour = (int) $local->format('G');
            $period = $hour < 12 ? 'AM' : 'PM';
            $periodAr = $hour < 12 ? 'صباحاً (AM)' : 'مساءً (PM)';

            return [
                'starts_at' => $starts->toIso8601String(),
                'label' => $local->locale(app()->getLocale())->translatedFormat('D j M، g:i').' '.$periodAr,
                'period' => $period,
                'date' => $local->format('Y-m-d'),
                'date_label' => $local->locale(app()->getLocale())->translatedFormat('l j F'),
                'time_label' => $local->format('g:i A'),
            ];
        })->values();

        $slotsByDate = $slots->groupBy('date')->map(fn ($group) => [
            'label' => $group->first()['date_label'],
            'slots' => $group->map(fn (array $slot) => [
                'iso' => $slot['starts_at'],
                'time' => $slot['time_label'],
                'period' => $slot['period'],
            ])->values()->all(),
        ])->all();

        return ['slots' => $slots, 'slotsByDate' => $slotsByDate];
    }

    public function cart(): View
    {
        return view('public.package-cart', [
            'items' => PackageCart::items(),
            'packages' => PackageCart::packages(),
            'total' => PackageCart::total(),
            'mcActive' => 'pricing',
            'bodyClass' => 'mc-body--dir',
            'pageTitle' => (app()->getLocale() === 'ar' ? 'سلة الباقات' : 'Package cart').' — '.__('landing.nav.brand'),
        ]);
    }

    public function removeFromCart(Request $request): RedirectResponse
    {
        $key = (string) $request->input('key', '');
        if ($key !== '') {
            PackageCart::remove($key);
        }

        return redirect()->route('public.package-cart.index')->with('success', 'تم حذف العنصر من السلة.');
    }

    public function checkoutCart(): RedirectResponse
    {
        $items = PackageCart::items();
        if ($items === []) {
            return redirect()->route('public.pricing')->with('info', 'السلة فارغة.');
        }

        if (! auth()->check()) {
            return redirect()->guest(route('login'))->with('info', 'سجّل الدخول لإتمام دفع السلة.');
        }

        $first = $items[0];
        $package = ServicePackage::query()->find((int) $first['package_id']);
        if (! $package) {
            return redirect()->route('public.package-cart.index')->with('error', 'باقة غير صالحة في السلة.');
        }

        $mixedLine = collect($items)->first(fn ($i) => ! empty($i['mixed_bundle']) && ! empty($i['mixed_subjects']));
        if ($mixedLine) {
            $mixedSubjects = (array) ($mixedLine['mixed_subjects'] ?? []);
            session(['package_checkout_prefs.'.$package->id => [
                'subjects' => collect($mixedSubjects)->pluck('subject_id')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all(),
                'teachers' => collect($mixedSubjects)
                    ->mapWithKeys(fn ($row) => [(int) ($row['subject_id'] ?? 0) => (int) ($row['instructor_id'] ?? 0)])
                    ->filter(fn ($tid, $sid) => $sid > 0 && $tid > 0)
                    ->all(),
                'schedule_notes' => trim((string) ($mixedLine['schedule_notes'] ?? '')),
                'cart_items' => [$mixedLine],
                'cart_total' => (float) ($mixedLine['total'] ?? PackageCart::total()),
                'mixed_bundle' => true,
            ]]);
        } else {
            session(['package_checkout_prefs.'.$package->id => [
                'subjects' => array_values(array_filter(array_map(fn ($i) => (int) ($i['subject_id'] ?? 0), $items))),
                'teachers' => collect($items)
                    ->filter(fn ($i) => ! empty($i['instructor_id']) && ! empty($i['subject_id']))
                    ->mapWithKeys(fn ($i) => [(int) $i['subject_id'] => (int) $i['instructor_id']])
                    ->all(),
                'schedule_notes' => collect($items)->pluck('schedule_notes')->filter()->implode("\n---\n"),
                'cart_items' => $items,
                'cart_total' => PackageCart::total(),
            ]]);
        }

        return redirect()->route('public.service-packages.checkout', array_filter([
            'servicePackage' => $package->id,
            'year' => $first['year_id'] ?? null,
            'subject' => $first['subject_id'] ?? null,
            'sessions' => $first['sessions'] ?? null,
        ]));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, AcademicSubject>  $subjects
     * @return array<int, \Illuminate\Support\Collection>
     */
    protected function buildTeachersBySubject($subjects, ?int $yearId, string $curriculum): array
    {
        $map = [];
        if ($subjects->isEmpty() || ! Schema::hasTable('instructor_profiles')) {
            return $map;
        }

        foreach ($subjects as $subject) {
            $sid = (int) $subject->id;
            $map[$sid] = $this->teacherProfilesForBooking($yearId, $sid, $curriculum, true);
            if ($map[$sid]->isEmpty() && $yearId) {
                $map[$sid] = $this->teacherProfilesForBooking(null, $sid, $curriculum, true);
            }
            if ($map[$sid]->isEmpty() && $curriculum !== '') {
                $map[$sid] = $this->teacherProfilesForBooking($yearId, $sid, '', true);
            }
            if ($map[$sid]->isEmpty() && $yearId && $curriculum !== '') {
                $map[$sid] = $this->teacherProfilesForBooking(null, $sid, '', true);
            }
        }

        return $map;
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\InstructorProfile>
     */
    protected function teacherProfilesForBooking(
        ?int $yearId,
        ?int $subjectId,
        string $curriculum,
        bool $matchSkillsText = false,
    ) {
        $query = PublicInstructorDirectory::approvedActiveQuery()
            ->with(['user:'.implode(',', PublicInstructorDirectory::userSelect())]);

        $subject = null;
        $related = collect();
        if ($subjectId && Schema::hasColumn('instructor_profiles', 'teaching_subject_ids')) {
            $subject = AcademicSubject::query()->find($subjectId);
            $related = AcademicSubjectMatcher::idsForSkill(
                (string) ($subject?->slug ?: $subject?->name ?: (string) $subjectId),
                $yearId
            );
            if ($related->isEmpty()) {
                $related = collect([(int) $subjectId]);
            }
            // بدون سنة: وسّع المعرفات عبر كل السنوات لنفس اسم المادة.
            if ($yearId) {
                $crossYear = AcademicSubjectMatcher::idsForSkill(
                    (string) ($subject?->slug ?: $subject?->name ?: (string) $subjectId),
                    null
                );
                $related = $related->merge($crossYear)->unique()->values();
            }
            $query->where(function ($q) use ($related, $matchSkillsText, $subject) {
                foreach ($related as $sid) {
                    $q->orWhereJsonContains('instructor_profiles.teaching_subject_ids', (int) $sid)
                        ->orWhereJsonContains('instructor_profiles.teaching_subject_ids', (string) $sid);
                }
                if ($matchSkillsText && $subject) {
                    $name = trim((string) $subject->name);
                    if ($name !== '') {
                        $q->orWhere('instructor_profiles.skills', 'like', '%'.$name.'%')
                            ->orWhere('instructor_profiles.headline', 'like', '%'.$name.'%');
                    }
                }
            });
        }

        if ($yearId) {
            $query->whereHas('user', function ($u) use ($yearId) {
                $u->whereHas('teachingLearningPaths', fn ($y) => $y->where('academic_years.id', $yearId));
            });
        }

        $profiles = $query->limit(64)->get()
            ->filter(fn ($p) => PublicInstructorDirectory::isPublishableListing($p))
            ->values();

        if ($curriculum === '') {
            return $profiles->take(48)->values();
        }

        $matched = $profiles->filter(function ($p) use ($curriculum) {
            $skills = $p->skills;
            $skillsText = is_array($skills) ? implode(' ', $skills) : (string) $skills;
            $hay = implode(' ', [
                (string) ($p->headline ?? ''),
                $skillsText,
                (string) ($p->bio ?? ''),
            ]);

            return HesetakMatchCatalog::profileMatchesCurriculumType(
                method_exists($p, 'curriculumTypeKeys') ? $p->curriculumTypeKeys() : null,
                $curriculum,
                $hay
            );
        })->values();

        // منهج الفلتر تفضيلي: إن صفر النتائج أعد القائمة بعد مطابقة المادة فقط.
        return ($matched->isNotEmpty() ? $matched : $profiles)->take(48)->values();
    }
}
