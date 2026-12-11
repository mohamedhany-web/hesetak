<?php

namespace App\Http\Controllers\Public;

use App\Helpers\VideoHelper;
use App\Http\Controllers\Controller;
use App\Models\AcademicSubject;
use App\Models\AcademicYear;
use App\Models\AdvancedCourse;
use App\Models\ConsultationSetting;
use App\Models\InstructorProfile;
use App\Models\OneToOneWeeklyAvailability;
use App\Models\ServicePackage;
use App\Models\User;
use App\Services\OneToOneAvailabilityService;
use App\Services\PublicInstructorDirectory;
use App\Services\StudentEntitlementService;
use App\Support\AcademicSubjectMatcher;
use App\Support\HesetakMatchCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class InstructorController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $skill = trim((string) $request->query('skill', ''));
        $stage = trim((string) $request->query('stage', ''));
        $curriculum = trim((string) $request->query('curriculum', ''));
        $sort = (string) $request->query('sort', 'newest');
        if (! in_array($sort, ['newest', 'name', 'courses', 'price_asc', 'price_desc'], true)) {
            $sort = 'newest';
        }

        $allowedCurriculum = HesetakMatchCatalog::allowedCurriculumTypeKeys();
        if ($curriculum !== '' && ! in_array($curriculum, $allowedCurriculum, true)) {
            $curriculum = '';
        }

        // all=1 = فتح الدليل بدون فلاتر افتراضية. إن وُجد فلتر صريح في الرابط لا نمسحه.
        $wantsAllDirectory = $request->boolean('all') || $request->query('all') === '1';
        if ($wantsAllDirectory
            && ! $request->filled('stage')
            && ! $request->filled('curriculum')
            && ! $request->filled('skill')
            && ! $request->filled('q')) {
            $stage = '';
            $curriculum = '';
        }

        $stages = collect();
        if (Schema::hasTable('academic_years')) {
            $stages = AcademicYear::query()
                ->publicCatalog()
                ->ordered()
                ->get(['id', 'name', 'slug', 'tagline']);
        }

        $stageYear = null;
        if ($stage !== '' && $stages->isNotEmpty()) {
            $stageYear = $stages->first(fn (AcademicYear $y) => $y->slug === $stage || (string) $y->id === $stage);
            if (! $stageYear) {
                $stage = '';
            } else {
                $stage = (string) $stageYear->slug;
            }
        }

        $subjectOptions = collect();
        if (Schema::hasTable('academic_subjects')) {
            $subjectQuery = AcademicSubject::query()->active()->ordered();
            if ($stageYear) {
                $subjectQuery->forYear((int) $stageYear->id);
            } else {
                $subjectQuery->where(function ($q) {
                    $q->whereNull('academic_year_id')
                        ->orWhereHas('academicYear', fn ($y) => $y->publicCatalog());
                });
            }
            if ($curriculum !== '') {
                $subjectQuery->forCurriculumType($curriculum);
            }
            $subjectOptions = $subjectQuery
                ->get(['id', 'name', 'slug', 'academic_year_id'])
                ->unique(fn ($s) => mb_strtolower($s->name))
                ->values();
        }

        if ($skill !== '' && $subjectOptions->isNotEmpty()) {
            $skillLower = mb_strtolower($skill);
            $matchesCatalogSubject = $subjectOptions->contains(function (AcademicSubject $s) use ($skill, $skillLower) {
                return $s->slug === $skill
                    || (string) $s->id === $skill
                    || mb_strtolower(trim((string) $s->name)) === $skillLower;
            });
            if (! $matchesCatalogSubject) {
                $skill = '';
            }
        }

        $baseQuery = PublicInstructorDirectory::approvedActiveQuery()
            ->with([
                'user:'.implode(',', PublicInstructorDirectory::userSelect()),
                'user.teachingLearningPaths',
            ]);

        $allForFacets = (clone $baseQuery)->get()
            ->filter(fn (InstructorProfile $profile) => PublicInstructorDirectory::isPublishableListing($profile))
            ->values();
        $skillFacets = $this->buildSkillFacets($allForFacets);
        $totalTeachers = $allForFacets->count();

        $query = clone $baseQuery;

        if ($q !== '') {
            $like = '%'.$q.'%';
            $matchedSearchSubjectIds = AcademicSubjectMatcher::idsMatchingSearch(
                $q,
                $stageYear ? (int) $stageYear->id : null
            );
            $query->where(function ($inner) use ($like, $matchedSearchSubjectIds) {
                $inner->where('instructor_profiles.headline', 'like', $like)
                    ->orWhere('instructor_profiles.bio', 'like', $like)
                    ->orWhere('instructor_profiles.skills', 'like', $like)
                    ->orWhere('instructor_profiles.experience', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like));
                if ($matchedSearchSubjectIds->isNotEmpty() && Schema::hasColumn('instructor_profiles', 'teaching_subject_ids')) {
                    foreach ($matchedSearchSubjectIds as $sid) {
                        $inner->orWhereJsonContains('instructor_profiles.teaching_subject_ids', (int) $sid)
                            ->orWhereJsonContains('instructor_profiles.teaching_subject_ids', (string) $sid);
                    }
                }
            });
        }

        if ($skill !== '') {
            $matchedSubjectIds = AcademicSubjectMatcher::idsForSkill(
                $skill,
                $stageYear ? (int) $stageYear->id : null
            );
            // إن ضيّق فلتر المرحلة المعرّفات إلى صفر، أعد البحث بدون سنة حتى لا نخفي معلماً يدرّس المادة.
            if ($matchedSubjectIds->isEmpty() && $stageYear) {
                $matchedSubjectIds = AcademicSubjectMatcher::idsForSkill($skill, null);
            }

            $query->where(function ($inner) use ($matchedSubjectIds, $skill) {
                $skillLike = '%'.$skill.'%';
                $inner->where('instructor_profiles.skills', 'like', $skillLike)
                    ->orWhere('instructor_profiles.headline', 'like', $skillLike)
                    ->orWhere('instructor_profiles.bio', 'like', $skillLike);

                if ($matchedSubjectIds->isNotEmpty() && Schema::hasColumn('instructor_profiles', 'teaching_subject_ids')) {
                    foreach ($matchedSubjectIds as $sid) {
                        $inner->orWhereJsonContains('instructor_profiles.teaching_subject_ids', (int) $sid)
                            ->orWhereJsonContains('instructor_profiles.teaching_subject_ids', (string) $sid);
                    }

                    $courseInstructorIds = AdvancedCourse::query()
                        ->where('is_active', true)
                        ->whereIn('academic_subject_id', $matchedSubjectIds)
                        ->pluck('instructor_id')
                        ->filter()
                        ->unique()
                        ->values();
                    if ($courseInstructorIds->isNotEmpty()) {
                        $inner->orWhereIn('instructor_profiles.user_id', $courseInstructorIds);
                    }
                }
            });
        }

        if ($stageYear) {
            $yearId = (int) $stageYear->id;
            $yearSubjectIds = Schema::hasTable('academic_subjects')
                ? AcademicSubject::query()->active()->forYear($yearId)->pluck('id')->map(fn ($id) => (int) $id)->values()
                : collect();

            $query->where(function ($outer) use ($yearId, $yearSubjectIds) {
                $outer->whereHas('user', function ($u) use ($yearId) {
                    $u->whereHas('teachingLearningPaths', fn ($y) => $y->where('academic_years.id', $yearId));
                });

                if ($yearSubjectIds->isNotEmpty() && Schema::hasColumn('instructor_profiles', 'teaching_subject_ids')) {
                    $outer->orWhere(function ($structured) use ($yearSubjectIds) {
                        foreach ($yearSubjectIds as $sid) {
                            $structured->orWhereJsonContains('instructor_profiles.teaching_subject_ids', (int) $sid)
                                ->orWhereJsonContains('instructor_profiles.teaching_subject_ids', (string) $sid);
                        }
                    });
                }
            });
        }

        $profiles = $query
            ->orderByDesc('instructor_profiles.reviewed_at')
            ->orderByDesc('instructor_profiles.id')
            ->get()
            ->filter(fn (InstructorProfile $profile) => PublicInstructorDirectory::isPublishableListing($profile))
            ->values();

        if ($curriculum !== '') {
            $profiles = $profiles->filter(function (InstructorProfile $profile) use ($curriculum) {
                $keys = $profile->curriculumTypeKeys();
                // معلمون بلا نوع منهج معلن يبقون ظاهرين (لا نخفي القائمة كلها)
                if ($keys === []) {
                    return true;
                }

                return in_array($curriculum, $keys, true)
                    || HesetakMatchCatalog::profileMatchesCurriculumType($keys, $curriculum, '');
            })->values();
        }

        $courseCounts = AdvancedCourse::query()
            ->where('is_active', true)
            ->whereIn('instructor_id', $profiles->pluck('user_id')->filter()->unique()->values())
            ->selectRaw('instructor_id, COUNT(*) as aggregate')
            ->groupBy('instructor_id')
            ->pluck('aggregate', 'instructor_id');

        $profiles->each(function (InstructorProfile $profile) use ($courseCounts) {
            $profile->setAttribute('courses_count', (int) ($courseCounts[$profile->user_id] ?? 0));
        });

        if ($sort === 'name') {
            $profiles = $profiles->sortBy(fn (InstructorProfile $p) => mb_strtolower((string) ($p->user->name ?? '')), SORT_NATURAL)->values();
        } elseif ($sort === 'courses') {
            $profiles = $profiles->sortByDesc(fn (InstructorProfile $p) => (int) ($p->courses_count ?? 0))->values();
        } elseif ($sort === 'price_asc') {
            $profiles = $profiles->sortBy(fn (InstructorProfile $p) => (float) ($p->consultation_price_egp ?? PHP_INT_MAX))->values();
        } elseif ($sort === 'price_desc') {
            $profiles = $profiles->sortByDesc(fn (InstructorProfile $p) => (float) ($p->consultation_price_egp ?? 0))->values();
        }

        $consultationSetting = ConsultationSetting::current();

        $instructorIds = $profiles->pluck('user_id')->filter()->unique()->values();
        $featuredCourses = $instructorIds->isEmpty()
            ? collect()
            : AdvancedCourse::query()
                ->where('is_active', true)
                ->whereIn('instructor_id', $instructorIds)
                ->with(['instructor:id,name', 'courseCategory:id,name'])
                ->withCount('lessons')
                ->orderByDesc('is_featured')
                ->orderByDesc('created_at')
                ->limit(8)
                ->get();

        $filters = [
            'q' => $q,
            'skill' => $skill,
            'stage' => $stage,
            'curriculum' => $curriculum,
            'sort' => $sort,
        ];

        $curriculumTypes = HesetakMatchCatalog::curriculumTypes();

        return view('instructors.index', compact(
            'profiles',
            'consultationSetting',
            'featuredCourses',
            'filters',
            'skillFacets',
            'totalTeachers',
            'stages',
            'subjectOptions',
            'curriculumTypes'
        ));
    }

    /**
     * @param  Collection<int, InstructorProfile>  $profiles
     * @return list<array{label:string,count:int}>
     */
    private function buildSkillFacets(Collection $profiles): array
    {
        $counts = [];
        foreach ($profiles as $profile) {
            foreach ($profile->skills_list as $item) {
                $label = trim((string) $item);
                if ($label === '' || mb_strlen($label) > 28) {
                    continue;
                }
                $key = mb_strtolower($label);
                if (! isset($counts[$key])) {
                    $counts[$key] = ['label' => $label, 'count' => 0];
                }
                $counts[$key]['count']++;
            }
        }

        uasort($counts, fn ($a, $b) => $b['count'] <=> $a['count'] ?: strcmp($a['label'], $b['label']));

        return array_values(array_slice($counts, 0, 12));
    }

    public function show(string $instructor): View|RedirectResponse
    {
        $resolved = PublicInstructorDirectory::resolvePublicShow($instructor);
        if ($resolved instanceof RedirectResponse) {
            return $resolved;
        }
        $instructor = $resolved;
        $profile = InstructorProfile::where('user_id', $instructor->id)
            ->approved()
            ->with(['user:'.implode(',', array_merge(PublicInstructorDirectory::userSelect(), ['portfolio_intro_video_url']))])
            ->firstOrFail();
        $courses = Schema::hasTable('advanced_courses')
            ? AdvancedCourse::where('instructor_id', $instructor->id)
                ->where('is_active', true)
                ->when(Schema::hasTable('course_lessons'), fn ($q) => $q->withCount('lessons'))
                ->orderByDesc('is_featured')
                ->orderByDesc('created_at')
                ->get()
            : collect();

        $groupCourses = $courses->filter(fn ($c) => ! $c->isOneToOne())->values();
        $oneToOneCourses = $courses->filter(fn ($c) => $c->isOneToOne())->values();

        $privateGroups = collect();

        $consultationSetting = Schema::hasTable('consultation_settings')
            ? ConsultationSetting::current()
            : null;

        $weeklyRules = Schema::hasTable('one_to_one_weekly_availabilities')
            ? OneToOneWeeklyAvailability::query()
                ->where('instructor_id', $instructor->id)
                ->where('is_active', true)
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->get()
            : collect();

        $weeklyCalendar = $this->buildWeeklyCalendar($weeklyRules);

        $introVideoUrl = trim((string) (\App\Support\InstructorIntroVideo::resolveForUser($instructor) ?? ''));
        $introEmbedUrl = VideoHelper::getEmbedUrl($introVideoUrl);
        $introDirectVideo = VideoHelper::getDirectVideoUrl($introVideoUrl);

        $canBook = false;
        $unitsLeft = 0;
        $hasActivePackage = false;
        if (auth()->check() && auth()->user()->isStudent()) {
            $hasActivePackage = StudentEntitlementService::hasActivePrivatePackage((int) auth()->id());
            $entitlement = StudentEntitlementService::availableFor(
                (int) auth()->id(),
                ServicePackage::SCOPE_PRIVATE_LESSONS
            );
            if ($entitlement) {
                $unitsLeft = StudentEntitlementService::bookableUnitsLeft($entitlement);
                $canBook = $unitsLeft > 0;
            }
        }

        $bookableSlots = collect();
        if ($canBook || $hasActivePackage) {
            $bookableSlots = OneToOneAvailabilityService::availableSlots(
                (int) $instructor->id,
                now()->addHour(),
                now()->addWeeks(3),
                \App\Models\OneToOneSession::defaultDurationMinutes()
            )->take(24);
        }

        $packagesUrl = route('public.pricing');

        $teachingSubjects = collect();
        if (Schema::hasTable('academic_subjects') && Schema::hasColumn('instructor_profiles', 'teaching_subject_ids')) {
            $ids = collect($profile->teaching_subject_ids ?? [])
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values();
            if ($ids->isNotEmpty()) {
                $teachingSubjects = AcademicSubject::query()
                    ->active()
                    ->whereIn('id', $ids->all())
                    ->ordered()
                    ->get(['id', 'name', 'slug']);
            }
        }

        $teachingYears = collect();
        if (Schema::hasTable('academic_year_instructors')) {
            $teachingYears = AcademicYear::query()
                ->publicCatalog()
                ->whereHas('instructors', fn ($q) => $q->where('users.id', $instructor->id))
                ->ordered()
                ->get(['id', 'name', 'slug', 'tagline']);
        }

        $curriculumTypeKeys = $profile->curriculumTypeKeys();
        $curriculumTypeLabels = collect($curriculumTypeKeys)
            ->map(fn ($key) => HesetakMatchCatalog::curriculumTypeLabel($key))
            ->filter()
            ->values()
            ->all();

        if ($curriculumTypeLabels === []) {
            $hay = implode(' ', [(string) $profile->headline, (string) $profile->skills, (string) $profile->bio]);
            foreach (HesetakMatchCatalog::curriculumTypes() as $meta) {
                if (HesetakMatchCatalog::profileMatchesCurriculumType(null, $meta['key'], $hay)) {
                    $curriculumTypeLabels[] = $meta['label'];
                }
            }
        }

        return view('instructors.show', compact(
            'profile',
            'courses',
            'groupCourses',
            'oneToOneCourses',
            'privateGroups',
            'consultationSetting',
            'weeklyCalendar',
            'introVideoUrl',
            'introEmbedUrl',
            'introDirectVideo',
            'canBook',
            'hasActivePackage',
            'unitsLeft',
            'bookableSlots',
            'packagesUrl',
            'teachingSubjects',
            'teachingYears',
            'curriculumTypeLabels'
        ));
    }

    /**
     * @param  Collection<int, OneToOneWeeklyAvailability>  $rules
     * @return array<int, array{day:int,label:string,times:list<string>}>
     */
    private function buildWeeklyCalendar(Collection $rules): array
    {
        $duration = (int) config('private_lessons.lesson_duration_minutes', 50);
        $isRtl = app()->getLocale() === 'ar';
        $labels = $isRtl
            ? [1 => 'الإثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء', 4 => 'الخميس', 5 => 'الجمعة', 6 => 'السبت', 7 => 'الأحد']
            : [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

        $days = [];
        foreach ([1, 2, 3, 4, 5, 6, 7] as $day) {
            $dayRules = $rules->where('day_of_week', $day);
            $times = [];
            foreach ($dayRules as $rule) {
                $start = substr((string) $rule->start_time, 0, 5);
                $end = substr((string) $rule->end_time, 0, 5);
                $slotMins = (int) ($rule->slot_duration_minutes ?: $duration);
                if ($slotMins < 30) {
                    $slotMins = $duration;
                }
                $cursor = strtotime('1970-01-01 '.$start.':00');
                $limit = strtotime('1970-01-01 '.$end.':00');
                while ($cursor !== false && $limit !== false && ($cursor + ($slotMins * 60)) <= $limit) {
                    $times[] = date('g:i A', $cursor);
                    $cursor += max($slotMins, 60) * 60;
                    if (count($times) >= 6) {
                        break;
                    }
                }
                if (count($times) >= 6) {
                    break;
                }
            }
            if ($times !== []) {
                $days[] = [
                    'day' => $day,
                    'label' => $labels[$day] ?? (string) $day,
                    'times' => array_values(array_unique($times)),
                ];
            }
        }

        return $days;
    }
}
