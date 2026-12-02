<?php

namespace App\Services;

use App\Models\AcademicSubject;
use App\Models\AcademicYear;
use App\Models\ServicePackage;
use App\Models\ServicePackagePricingRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * كتالوج واجهة الباقات العامة: مراحل + مواد + بطاقات بخيارات تسعير (2 / 8 / مستعجلة).
 */
class PricingStorefrontCatalog
{
    public const BULK_SESSIONS = 8;

    public const SMALL_SESSIONS = 2;

    public function __construct(
        protected PackageCatalogFilterService $catalogFilter,
        protected ServiceSessionRateService $rates,
    ) {}

    /**
     * @return array{
     *   catalog: array,
     *   stages: Collection,
     *   subjects: Collection,
     *   cards: list<array>,
     *   price_options_template: list<array>,
     *   custom_builder_url: string,
     *   private_rule: ?ServicePackagePricingRule,
     *   urgent_rule: ?ServicePackagePricingRule
     * }
     */
    public function storefrontPackageForSubject(int $subjectId, ?int $yearId): ?ServicePackage
    {
        return $this->packageForSubject($subjectId, $yearId);
    }

    /**
     * سعر الحصة والإجمالي لعدد حصص مختار (أسابيع × حصص/أسبوع) — مصدر واحد لصفحات الحجز والسلة والدفع:
     * سعر الإدارة لـ 2/8 → سعر الباقة الثابت (للعدد الأصلي/المتنوعة) → تسعير المرحلة والمنهج مع خصومات الإدارة.
     *
     * @return array{unit: float, total: float}
     */
    public function quoteForSelection(
        ServicePackage $package,
        int $sessions,
        ?int $yearId = null,
        ?int $subjectId = null,
        ?string $curriculumType = null,
        bool $isUrgent = false,
    ): array {
        $sessions = max(1, $sessions);

        // الباقة المتنوعة: السعر الثابت للباقة له الأولوية على شرائح 2/8 وعلى مصفوفة التسعير.
        $packageUnit = (float) $package->pricePerUnit();
        if (! $isUrgent && $package->isMixedPackage() && (float) $package->price > 0) {
            return ['unit' => $packageUnit, 'total' => round((float) $package->price, 2)];
        }

        $tierUnit = $package->selectionUnitPrice($sessions, $isUrgent);
        if ($tierUnit !== null) {
            $tierSessions = $isUrgent ? 1 : $sessions;

            return ['unit' => $tierUnit, 'total' => round($tierUnit * $tierSessions, 2)];
        }

        $isOriginalCount = ! $isUrgent && $sessions === (int) $package->units_count;
        if ($isOriginalCount && (float) $package->price > 0) {
            return ['unit' => $packageUnit, 'total' => round((float) $package->price, 2)];
        }

        $quote = $this->quoteForCheckout($package, $yearId, $subjectId, $isUrgent, $sessions, $curriculumType);
        if ($quote !== null && (float) $quote['total'] > 0) {
            return ['unit' => (float) $quote['unit'], 'total' => (float) $quote['total']];
        }

        return ['unit' => $packageUnit, 'total' => round($packageUnit * $sessions, 2)];
    }

    /**
     * @return array{sessions: int, unit: float, total: float, currency: string}|null
     */
    public function quoteForCheckout(
        ServicePackage $package,
        ?int $yearId,
        ?int $subjectId,
        bool $isUrgent,
        ?int $sessionsOverride = null,
        ?string $curriculumOverride = null,
    ): ?array {
        $sessions = max(1, (int) ($sessionsOverride ?? $package->units_count));
        $track = trim((string) $curriculumOverride) !== ''
            ? trim((string) $curriculumOverride)
            : (string) ($package->curriculum_type ?? '');
        $standard = $this->standardRule();

        $packageUnit = (float) $package->pricePerUnit();
        // المتنوعة: ثبّت إجمالي الباقة قبل شرائح الحصص ومصفوفة السنة/المادة (يمنع 500→454→453).
        if (! $isUrgent && $package->isMixedPackage() && (float) $package->price > 0) {
            return [
                'sessions' => $sessions,
                'unit' => $packageUnit,
                'total' => $this->niceMoney((float) $package->price),
                'currency' => (string) ($package->currencyCode() ?: platform_currency()),
            ];
        }

        // سعر حصة محدد صراحةً لهذا الخيار (2 / 8 / مستعجلة) من إدارة الباقة — له الأولوية.
        $tierUnit = $package->selectionUnitPrice($isUrgent ? 1 : $sessions, $isUrgent);
        if ($tierUnit !== null) {
            $tierSessions = $isUrgent ? 1 : $sessions;

            return [
                'sessions' => $tierSessions,
                'unit' => $tierUnit,
                'total' => $this->niceMoney($tierUnit * $tierSessions),
                'currency' => (string) ($package->currencyCode() ?: platform_currency()),
            ];
        }

        $isOriginalCount = ! $isUrgent && $sessions === (int) $package->units_count;
        if ($isOriginalCount && (float) $package->price > 0) {
            return [
                'sessions' => $sessions,
                'unit' => $packageUnit,
                'total' => $this->niceMoney((float) $package->price),
                'currency' => (string) ($package->currencyCode() ?: platform_currency()),
            ];
        }

        // نفس مرجع سعر البطاقة: سعر باقة المادة أولاً ثم مصفوفة تسعير الحصة الموحّد.
        $baseUnit = $package->hasOwnStorefrontPrice()
            ? $this->niceMoney($package->pricePerUnit())
            : $this->unitPriceFor($yearId, $track ?: 'saudi', $standard);

        if ($baseUnit <= 0) {
            $fallback = $this->rates->quotePackage($package, $yearId, $track ?: null);
            if (($fallback['unit'] ?? 0) <= 0) {
                return null;
            }
            $unit = (float) $fallback['unit'];
            if ($isUrgent) {
                $sessions = 1;
            } elseif ($sessionsOverride) {
                $unit = round($unit, 2);
            }
            $total = round($unit * $sessions, 2);

            return [
                'sessions' => $sessions,
                'unit' => $unit,
                'total' => $total,
                'currency' => (string) ($fallback['currency'] ?? platform_currency()),
            ];
        }

        if ($isUrgent) {
            // نفس منطق بطاقة التسعير: قاعدة المستعجلة أو سعر الباقة — بلا أرضية 1.2× تلقائية.
            $urgent = $this->urgentRule();
            $unit = $package->tierUnitPrice('urgent')
                ?? ($urgent && (float) $urgent->price_per_session > 0
                    ? $this->niceMoney((float) $urgent->price_per_session)
                    : $this->niceMoney(max($baseUnit, 1) * 1.2));
            $sessions = 1;
        } else {
            $unit = $this->unitAfterDiscount($baseUnit, $sessions, $standard);
        }

        return [
            'sessions' => $sessions,
            'unit' => $unit,
            'total' => $this->niceMoney($unit * $sessions),
            'currency' => platform_currency(),
        ];
    }

    /**
     * @param  list<int>  $subjectIds
     */
    public function build(?int $yearId, ?int $subjectId, ?string $curriculumType, array $subjectIds = []): array
    {
        $subjectIds = array_values(array_unique(array_filter(array_map('intval', $subjectIds))));
        if ($subjectId && ! in_array($subjectId, $subjectIds, true)) {
            $subjectIds[] = $subjectId;
        }
        $subjectId = $subjectIds[0] ?? $subjectId;

        $catalog = $this->catalogFilter->catalog(
            yearId: $yearId,
            subjectId: $subjectId,
            curriculumType: $curriculumType,
            applyViewerDefaults: true,
        );

        $stages = $catalog['years'];
        if ($stages->isNotEmpty() && empty($catalog['selected_year_id'])) {
            $preferred = $stages->first(fn ($y) => in_array((string) ($y->slug ?? ''), ['primary', 'almrhl-alabtdaeyh', 'elementary'], true))
                ?: $stages->first();
            $catalog = $this->catalogFilter->catalog(
                yearId: (int) $preferred->id,
                subjectId: $subjectId,
                curriculumType: $curriculumType,
                applyViewerDefaults: false,
            );
            $stages = $catalog['years'];
        }

        // مواد المرحلة فقط (لا تخلط مواد عامة/تطوير معلمين غير مربوطة)
        $catalog['subjects'] = $this->subjectsForStage(
            $catalog['selected_year_id'] ? (int) $catalog['selected_year_id'] : null,
            $catalog['selected_curriculum_type'] ?? null,
        );
        $validSubjectIds = $catalog['subjects']->pluck('id')->map(fn ($id) => (int) $id)->all();
        $subjectIds = array_values(array_intersect($subjectIds, $validSubjectIds));
        $catalog['selected_subject_ids'] = $subjectIds;
        $catalog['selected_subject_id'] = $subjectIds[0] ?? null;

        $standardRule = $this->standardRule();
        $urgentRule = $this->urgentRule();
        $privateRule = ServicePackagePricingRule::query()
            ->active()
            ->where('kind', 'standard')
            ->whereIn('scope', [ServicePackage::SCOPE_PRIVATE_LESSONS, ServicePackage::SCOPE_TUTORING_INDIVIDUAL])
            ->ordered()
            ->first();

        $unit = $this->unitPriceFor(
            $catalog['selected_year_id'] ? (int) $catalog['selected_year_id'] : null,
            $catalog['selected_curriculum_type'] ?? null,
            $standardRule,
        );

        $priceOptionsTemplate = $this->buildPriceOptions($unit, $standardRule, $urgentRule, null);

        $cards = $this->buildCards($catalog, $priceOptionsTemplate, $standardRule, $urgentRule);

        return [
            'catalog' => $catalog,
            'stages' => $stages,
            'subjects' => $catalog['subjects'],
            'cards' => $cards,
            'price_options_template' => $priceOptionsTemplate,
            'custom_builder_url' => route('public.service-packages.index', array_filter([
                'catalog' => 1,
                'year' => $catalog['selected_year_id'],
                'subject' => $catalog['selected_subject_id'],
            ])).'#private-builder',
            'private_rule' => $privateRule,
            'urgent_rule' => $urgentRule,
        ];
    }

    protected function subjectsForStage(?int $yearId, ?string $curriculumType = null): Collection
    {
        if (! $yearId || ! Schema::hasTable('academic_subjects')) {
            return collect();
        }

        $query = AcademicSubject::query()
            ->active()
            ->forYear($yearId)
            ->ordered();

        $track = strtolower(trim((string) $curriculumType));
        if ($track !== '') {
            $query->forCurriculumType($track);
        }

        return $query->get(['id', 'name', 'slug', 'academic_year_id', 'icon', 'curriculum_type']);
    }

    protected function standardRule(): ?ServicePackagePricingRule
    {
        // قواعد الحصص الفردية + النطاق العام (global) أو بدون scope — لتظهر في واجهة الباقات.
        return ServicePackagePricingRule::query()
            ->active()
            ->where(function ($q) {
                $q->where('kind', 'standard')->orWhereNull('kind');
            })
            ->where(function ($q) {
                $q->whereIn('scope', [
                    ServicePackage::SCOPE_TUTORING_INDIVIDUAL,
                    ServicePackage::SCOPE_PRIVATE_LESSONS,
                    ServicePackage::SCOPE_GLOBAL,
                ])->orWhereNull('scope');
            })
            ->ordered()
            ->first();
    }

    protected function urgentRule(): ?ServicePackagePricingRule
    {
        return ServicePackagePricingRule::query()
            ->active()
            ->where('kind', 'urgent')
            ->ordered()
            ->first();
    }

    protected function unitPriceFor(?int $yearId, ?string $track, ?ServicePackagePricingRule $rule): float
    {
        $rate = $this->rates->rateFor($yearId, $track ?: 'saudi', platform_currency());
        if ($rate !== null) {
            return $this->niceMoney((float) $rate['price_per_session']);
        }

        return $this->niceMoney((float) ($rule?->price_per_session ?? 0));
    }

    /** Storefront amounts as entered (max 2 decimal places). */
    protected function niceMoney(float $amount): float
    {
        if ($amount <= 0) {
            return 0.0;
        }

        return round($amount, 2);
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function buildPriceOptions(
        float $unit,
        ?ServicePackagePricingRule $standard,
        ?ServicePackagePricingRule $urgent,
        ?ServicePackage $package,
        ?int $yearId = null,
        ?int $subjectId = null,
    ): array {
        $currency = platform_currency();
        $options = [];

        $bulkSessions = self::BULK_SESSIONS;
        $smallSessions = self::SMALL_SESSIONS;

        if ($standard) {
            $bulkSessions = $this->nearestAllowedSessions($standard, self::BULK_SESSIONS);
            $smallSessions = $this->nearestAllowedSessions($standard, self::SMALL_SESSIONS);
        }

        $options[] = $this->optionRow(
            kind: 'bulk',
            sessions: $bulkSessions,
            unit: $package?->tierUnitPrice('bulk') ?? $this->unitAfterDiscount($unit, $bulkSessions, $standard),
            currency: $currency,
            package: $package,
            yearId: $yearId,
            subjectId: $subjectId,
        );

        $options[] = $this->optionRow(
            kind: 'small',
            sessions: $smallSessions,
            unit: $package?->tierUnitPrice('small') ?? $this->unitAfterDiscount($unit, $smallSessions, $standard),
            currency: $currency,
            package: $package,
            yearId: $yearId,
            subjectId: $subjectId,
        );

        // سعر المستعجلة: سعر الباقة الخاص إن وُجد، وإلا قاعدة التسعير العامة — بدون أرضية تلقائية.
        $urgentUnit = $package?->tierUnitPrice('urgent')
            ?? ($urgent ? $this->niceMoney((float) $urgent->price_per_session) : null);
        if ($urgentUnit !== null) {
            $options[] = $this->optionRow(
                kind: 'urgent',
                sessions: 1,
                unit: $urgentUnit,
                currency: $currency,
                package: $package,
                yearId: $yearId,
                subjectId: $subjectId,
            );
        }

        // من الأصغر للأكبر حسب الإجمالي ثم عدد الحصص (أسهل مقارنة للولي)
        usort($options, static function (array $a, array $b) {
            $total = ((float) ($a['total'] ?? 0)) <=> ((float) ($b['total'] ?? 0));
            if ($total !== 0) {
                return $total;
            }

            return ((int) ($a['sessions'] ?? 0)) <=> ((int) ($b['sessions'] ?? 0));
        });

        return $options;
    }

    protected function nearestAllowedSessions(ServicePackagePricingRule $rule, int $desired): int
    {
        $min = max(1, (int) $rule->min_sessions);
        $max = max($min, (int) $rule->max_sessions);
        $step = max(1, (int) $rule->session_step);
        $desired = max($min, min($max, $desired));
        $offset = $desired - $min;
        $snapped = $min + (int) (round($offset / $step) * $step);

        return max($min, min($max, $snapped));
    }

    protected function unitAfterDiscount(float $unit, int $sessions, ?ServicePackagePricingRule $rule): float
    {
        if (! $rule || $unit <= 0) {
            return $unit;
        }

        $percent = 0.0;
        foreach ($rule->discount_tiers ?? [] as $tier) {
            $minimum = (int) ($tier['min_sessions'] ?? 0);
            $p = min(100, max(0, (float) ($tier['discount_percent'] ?? 0)));
            if ($sessions >= $minimum && $minimum > 0) {
                $percent = max($percent, $p);
            }
        }

        return $this->niceMoney($unit * (1 - ($percent / 100)));
    }

    /**
     * @return array<string, mixed>
     */
    protected function optionRow(
        string $kind,
        int $sessions,
        float $unit,
        string $currency,
        ?ServicePackage $package,
        ?int $yearId = null,
        ?int $subjectId = null,
    ): array {
        $isRtl = app()->getLocale() === 'ar';
        $label = match ($kind) {
            'urgent' => $isRtl ? 'حصة مستعجلة اليوم' : 'Urgent lesson today',
            'bulk' => $isRtl ? $sessions.' حصص' : $sessions.' lessons',
            default => $isRtl ? $sessions.' حصص' : $sessions.' lessons',
        };

        $href = $this->optionHref($kind, $sessions, $package, $yearId, $subjectId);

        return [
            'kind' => $kind,
            'sessions' => $sessions,
            'label' => $label,
            'unit_price' => $unit,
            'unit_label' => $isRtl
                ? 'سعر الحصة '.number_format($unit, 0).' '.currency_symbol()
                : number_format($unit, 0).' '.currency_symbol().' / lesson',
            'total' => $this->niceMoney($unit * $sessions),
            'currency' => $currency,
            'href' => $href,
            'is_urgent' => $kind === 'urgent',
        ];
    }

    protected function optionHref(
        string $kind,
        int $sessions,
        ?ServicePackage $package,
        ?int $yearId = null,
        ?int $subjectId = null,
    ): string {
        // 8 حصص / 2 حصص / مستعجلة → نفس صفحة المعلمين مع العدد المختار، ثم السلة والدفع
        $match = $package ?? ServicePackage::query()->storefront()->ordered()->first();

        if ($match) {
            if ($kind === 'urgent' || $sessions <= 1) {
                $weekly = 1;
                $weeks = 1;
                $urgent = 1;
            } elseif ($sessions <= 2) {
                $weekly = 2;
                $weeks = 1;
                $urgent = null;
            } else {
                $weekly = 2;
                $weeks = max(1, (int) ceil($sessions / $weekly));
                $urgent = null;
            }

            $query = array_filter([
                'year' => $yearId,
                'subject' => $subjectId,
                'weekly' => $weekly,
                'weeks' => $weeks,
                'sessions' => $sessions,
                'urgent' => $urgent,
            ]);

            return route('public.package-booking.teachers', $match).'?'.http_build_query($query);
        }

        return route('public.service-packages.index', array_filter([
            'catalog' => 1,
            'year' => $yearId,
            'subject' => $subjectId,
        ])).'#private-builder';
    }

    protected function checkoutPackageForSessions(
        int $sessions,
        ?ServicePackage $preferred,
        ?int $yearId,
        ?int $subjectId,
    ): ?ServicePackage {
        if ($preferred && (int) $preferred->units_count === $sessions) {
            return $preferred;
        }

        $query = ServicePackage::query()
            ->storefront()
            ->where('units_count', $sessions);

        if ($subjectId) {
            $query->where(function ($q) use ($subjectId) {
                $q->where('academic_subject_id', $subjectId)->orWhereNull('academic_subject_id');
            });
        }
        if ($yearId) {
            $query->where(function ($q) use ($yearId) {
                $q->where('academic_year_id', $yearId)->orWhereNull('academic_year_id');
            });
        }

        $exact = $query
            ->orderByRaw('CASE WHEN academic_subject_id IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('CASE WHEN academic_year_id IS NULL THEN 1 ELSE 0 END')
            ->ordered()
            ->first();

        if ($exact) {
            return $exact;
        }

        // أقرب باقة لنفس المادة/المرحلة (حتى لو units_count مختلف) لتوحيد صفحة التفاصيل
        if ($preferred) {
            return $preferred;
        }

        $fallback = ServicePackage::query()->storefront();
        if ($subjectId) {
            $fallback->where(function ($q) use ($subjectId) {
                $q->where('academic_subject_id', $subjectId)->orWhereNull('academic_subject_id');
            });
        }
        if ($yearId) {
            $fallback->where(function ($q) use ($yearId) {
                $q->where('academic_year_id', $yearId)->orWhereNull('academic_year_id');
            });
        }

        return $fallback
            ->orderByRaw('CASE WHEN academic_subject_id IS NULL THEN 1 ELSE 0 END')
            ->orderByRaw('ABS(units_count - ?)', [$sessions])
            ->ordered()
            ->first();
    }

    /**
     * @param  array<string, mixed>  $catalog
     * @param  list<array<string, mixed>>  $priceOptionsTemplate
     * @return list<array<string, mixed>>
     */
    protected function buildCards(
        array $catalog,
        array $priceOptionsTemplate,
        ?ServicePackagePricingRule $standard,
        ?ServicePackagePricingRule $urgent,
    ): array {
        $isRtl = app()->getLocale() === 'ar';
        $packages = $catalog['packages'] ?? collect();
        $subjects = $catalog['subjects'] ?? collect();
        $yearId = $catalog['selected_year_id'] ? (int) $catalog['selected_year_id'] : null;
        $track = $catalog['selected_curriculum_type'] ?? null;
        $selSubject = $catalog['selected_subject_id'] ? (int) $catalog['selected_subject_id'] : null;
        $selSubjects = collect($catalog['selected_subject_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();
        if ($selSubject && $selSubjects->isEmpty()) {
            $selSubjects = collect([$selSubject]);
        }

        $cards = [];

        // طريقة معلمي: بطاقة لكل مادة تحت المرحلة المختارة (مع دعم اختيار متعدد)
        if ($subjects->isNotEmpty()) {
            // الترتيب كما ضبطه الأدمن في «ترتيب العرض» للمادة ($subjects مرتّبة بـ order ثم الاسم).
            $subjectList = $selSubjects->isNotEmpty()
                ? $subjects->whereIn('id', $selSubjects->all())->values()
                : $subjects->values();

            foreach ($subjectList as $subject) {
                $cards[] = $this->cardFromSubject($subject, $yearId, $track, $standard, $urgent, $isRtl);
            }

            return $cards;
        }

        // سقوط: باقات عامة إن لم توجد مواد للمرحلة
        foreach ($packages as $row) {
            $model = $row['model'] ?? null;
            if (! $model instanceof ServicePackage) {
                continue;
            }
            $unit = (float) ($row['display_unit'] ?? 0);
            if ($unit <= 0) {
                $unit = $this->unitPriceFor($yearId, $track, $standard);
            }
            $cards[] = $this->cardFromPackage($row, $model, $this->buildPriceOptions($unit, $standard, $urgent, $model));
        }

        return $cards;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $options
     * @return array<string, mixed>
     */
    protected function cardFromPackage(array $row, ServicePackage $model, array $options): array
    {
        $isRtl = app()->getLocale() === 'ar';
        $features = array_values(array_filter($row['features'] ?? []));
        if ($features === []) {
            $features = $this->defaultFeatures((int) ($row['session_minutes'] ?? 60), $isRtl);
        }

        $desc = trim((string) ($row['tagline'] ?? $row['description'] ?? ''));
        $desc = Str::limit(strip_tags($desc), 120);

        return [
            'key' => 'pkg-'.$model->id,
            'title' => (string) $row['name'],
            'description' => $desc,
            'features' => array_slice($features, 0, 5),
            'devices' => $this->deviceTags($isRtl),
            'tone' => abs(crc32((string) $row['name'])) % 5,
            'icon' => $this->iconForName((string) $row['name']),
            'price_options' => $options,
            'checkout_url' => $row['checkout_url'] ?? route('public.service-packages.checkout', $model),
            'badge' => $row['badge'] ?? null,
            'package_id' => $model->id,
            'cover_image_url' => $model->coverImageUrl(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function cardFromSubject(
        AcademicSubject $subject,
        ?int $yearId,
        ?string $track,
        ?ServicePackagePricingRule $standard,
        ?ServicePackagePricingRule $urgent,
        bool $isRtl,
    ): array {
        $yearName = $yearId && Schema::hasTable('academic_years')
            ? (AcademicYear::query()->find($yearId)?->name ?? '')
            : '';

        $linkedPackage = $this->packageForSubject($subject->id, $yearId);
        // سعر البطاقة من باقة المادة إن وُجدت — لا نشارك سعر قاعدة واحدة لكل المواد
        if ($linkedPackage && (float) $linkedPackage->price > 0 && (int) $linkedPackage->units_count > 0) {
            $unit = $this->niceMoney($linkedPackage->pricePerUnit());
        } else {
            $unit = $this->unitPriceFor($yearId, $track, $standard);
        }
        $options = $this->buildPriceOptions($unit, $standard, $urgent, $linkedPackage, $yearId, (int) $subject->id);

        if ($linkedPackage) {
            $pkgName = trim((string) ($linkedPackage->name ?? ''));
            $title = $pkgName !== ''
                ? $pkgName
                : ($isRtl ? 'باقة '.$subject->name : $subject->name.' package');
            $desc = trim((string) ($linkedPackage->tagline ?: $linkedPackage->description ?: ''));
            if ($desc === '') {
                $desc = $isRtl
                    ? trim('معلم لمادة '.$subject->name.($yearName !== '' ? ' في '.$yearName : ''))
                    : trim('A tutor for '.$subject->name.($yearName !== '' ? ' · '.$yearName : ''));
            }
            $features = $linkedPackage->featureList();
            if ($features === []) {
                $features = $this->defaultFeatures((int) ($linkedPackage->session_minutes ?: 60), $isRtl);
            }

            return [
                'key' => 'sub-'.$subject->id,
                'title' => $title,
                'description' => Str::limit(strip_tags($desc), 120),
                'features' => array_slice($features, 0, 5),
                'devices' => $this->deviceTags($isRtl),
                'tone' => abs(crc32($subject->name)) % 5,
                'icon' => $subject->faIcon() ?: $this->iconForName($subject->name),
                'price_options' => $options,
                'checkout_url' => route('public.package-booking.teachers', $linkedPackage).'?'.http_build_query(array_filter([
                    'year' => $yearId,
                    'subject' => (int) $subject->id,
                ])),
                'badge' => $linkedPackage->badge,
                'package_id' => $linkedPackage->id,
                'cover_image_url' => $linkedPackage->coverImageUrl(),
            ];
        }

        $title = $isRtl ? 'باقة '.$subject->name : $subject->name.' package';
        $description = $isRtl
            ? trim('معلم أو معلمة لمادة '.$subject->name.($yearName !== '' ? ' لجميع صفوف '.$yearName : ''))
            : trim('A tutor for '.$subject->name.($yearName !== '' ? ' · '.$yearName : ''));

        // بدون باقة مربوطة بالمادة: استخدم باقة الاستورفرونت الافتراضية لمسار المعلمين ثم الدفع
        $fallbackPackage = ServicePackage::query()->storefront()->ordered()->first();
        $teachersQuery = array_filter([
            'year' => $yearId,
            'subject' => $subject->id,
        ]);
        $teachersUrl = $fallbackPackage
            ? route('public.package-booking.teachers', $fallbackPackage).(
                $teachersQuery !== [] ? '?'.http_build_query($teachersQuery) : ''
            )
            : route('public.service-packages.index', array_filter([
                'catalog' => 1,
                'year' => $yearId,
                'subject' => $subject->id,
            ])).'#private-builder';

        return [
            'key' => 'sub-'.$subject->id,
            'title' => $title,
            'description' => Str::limit($description, 120),
            'features' => $this->defaultFeatures(60, $isRtl),
            'devices' => $this->deviceTags($isRtl),
            'tone' => abs(crc32($subject->name)) % 5,
            'icon' => $subject->faIcon() ?: $this->iconForName($subject->name),
            'price_options' => $options,
            'checkout_url' => $teachersUrl,
            'badge' => null,
            'package_id' => $fallbackPackage?->id,
            'cover_image_url' => null,
        ];
    }

    protected function packageForSubject(int $subjectId, ?int $yearId): ?ServicePackage
    {
        $query = ServicePackage::query()
            ->storefront()
            ->where(function ($q) use ($subjectId) {
                $q->where('academic_subject_id', $subjectId);
                if (Schema::hasTable('service_package_subjects')) {
                    $q->orWhereHas('subjects', fn ($s) => $s->where('academic_subjects.id', $subjectId));
                }
            });

        if ($yearId) {
            $query->where(function ($inner) use ($yearId) {
                $inner->whereNull('academic_year_id')->orWhere('academic_year_id', $yearId);
            });
            // مرحلة مطابقة أولاً، ثم باقة عامة للمادة
            $query->orderByRaw('CASE WHEN academic_year_id = ? THEN 0 ELSE 1 END', [$yearId]);
        }

        return $query->ordered()->first();
    }

    /** @return list<string> */
    protected function defaultFeatures(int $minutes, bool $isRtl): array
    {
        if ($isRtl) {
            return [
                'مدة الحصة '.$minutes.' دقيقة',
                'متابعة الدروس',
                'معلمون معتمدون',
                'حصص تفاعلية أونلاين',
                'تقرير بعد الحصة',
            ];
        }

        return [
            $minutes.'-minute sessions',
            'Lesson follow-up',
            'Verified tutors',
            'Interactive live sessions',
            'Report after each session',
        ];
    }

    /** @return list<string> */
    protected function deviceTags(bool $isRtl): array
    {
        return $isRtl
            ? ['كمبيوتر', 'آيباد', 'أجهزة ذكية']
            : ['Computer', 'iPad', 'Smart devices'];
    }

    protected function iconForName(string $name): string
    {
        $n = mb_strtolower($name);

        return match (true) {
            str_contains($n, 'قرآن') || str_contains($n, 'quran') => 'fa-book-quran',
            str_contains($n, 'رياض') || str_contains($n, 'math') => 'fa-square-root-variable',
            str_contains($n, 'علوم') || str_contains($n, 'science') || str_contains($n, 'كيم') || str_contains($n, 'فيز') => 'fa-flask',
            str_contains($n, 'إنجل') || str_contains($n, 'english') => 'fa-language',
            str_contains($n, 'عرب') || str_contains($n, 'arabic') => 'fa-book-open',
            str_contains($n, 'اجتماع') => 'fa-earth-americas',
            default => 'fa-graduation-cap',
        };
    }
}
