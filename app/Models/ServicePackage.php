<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ServicePackage extends Model
{
    public const SCOPE_GLOBAL = 'global';

    public const SCOPE_TUTORING_INDIVIDUAL = 'tutoring_individual';

    public const SCOPE_TUTORING_COLLECTIVE = 'tutoring_collective';

    public const SCOPE_PRIVATE_LESSONS = 'private_lessons';

    public const PLAN_SCHOOL = 'school';

    public const PLAN_PRIVATE = 'private';

    public const PLAN_PREMIER = 'premier';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'tagline',
        'badge',
        'cover_image_path',
        'scope',
        'plan_type',
        'term_months',
        'weekly_group_sessions',
        'weekly_private_sessions',
        'includes_community',
        'includes_libraries',
        'features',
        'gifts',
        'tutoring_group_id',
        'academic_year_id',
        'academic_subject_id',
        'max_subjects',
        'curriculum_type',
        'units_count',
        'session_minutes',
        'duration_days',
        'price',
        'unit_price_small',
        'unit_price_bulk',
        'unit_price_urgent',
        'original_price',
        'currency',
        'is_active',
        'show_in_storefront',
        'is_featured',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'units_count' => 'integer',
            'session_minutes' => 'integer',
            'duration_days' => 'integer',
            'term_months' => 'integer',
            'weekly_group_sessions' => 'integer',
            'weekly_private_sessions' => 'integer',
            'price' => 'decimal:2',
            'original_price' => 'decimal:2',
            'unit_price_small' => 'decimal:2',
            'unit_price_bulk' => 'decimal:2',
            'unit_price_urgent' => 'decimal:2',
            'is_active' => 'boolean',
            'show_in_storefront' => 'boolean',
            'is_featured' => 'boolean',
            'includes_community' => 'boolean',
            'includes_libraries' => 'boolean',
            'sort_order' => 'integer',
            'max_subjects' => 'integer',
            'features' => 'array',
            'gifts' => 'array',
        ];
    }

    public function tutoringGroup(): BelongsTo
    {
        return $this->belongsTo(TutoringGroup::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function academicSubject(): BelongsTo
    {
        return $this->belongsTo(AcademicSubject::class);
    }

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(AcademicSubject::class, 'service_package_subjects');
    }

    public function syncSubjectLinks(array $subjectIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $subjectIds))));
        if (Schema::hasTable('service_package_subjects')) {
            $this->subjects()->sync($ids);
        }
        if ($ids !== []) {
            $this->academic_subject_id = $ids[0];
            $this->saveQuietly();
        }
    }

    public function entitlements(): HasMany
    {
        return $this->hasMany(StudentServiceEntitlement::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'service_package_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopePublicCatalog(Builder $query): Builder
    {
        return $query->active()->whereNull('tutoring_group_id');
    }

    /**
     * كتالوج الواجهة الموحّد: باقات نشطة من الإدارة للحجز الفردي/العام.
     * يستبعد باقات نظام المدرسة (plan school / tutoring_collective).
     * يُستخدم في الصفحة الرئيسية وصفحة الطالب وصفحة التسعير.
     */
    public function scopeStorefront(Builder $query): Builder
    {
        return $query->publicCatalog()
            ->when(
                Schema::hasColumn('service_packages', 'show_in_storefront'),
                fn (Builder $q) => $q->where('show_in_storefront', true)
            )
            ->where(function (Builder $q) {
                $q->whereNull('plan_type')
                    ->orWhere('plan_type', '!=', self::PLAN_SCHOOL);
            })
            ->where('scope', '!=', self::SCOPE_TUTORING_COLLECTIVE)
            ->orderByDesc('is_featured')
            ->ordered();
    }

    /**
     * @return \Illuminate\Support\Collection<int, static>
     */
    public static function storefrontCatalog(?int $limit = null): \Illuminate\Support\Collection
    {
        $query = static::query()->storefront();

        if ($limit !== null && $limit > 0) {
            $query->limit($limit);
        }

        return $query->get();
    }

    public function scopeCommercial(Builder $query): Builder
    {
        return $query->publicCatalog()
            ->whereNotNull('plan_type')
            ->whereNotNull('term_months')
            ->where('plan_type', '!=', self::PLAN_SCHOOL)
            ->where('scope', '!=', self::SCOPE_TUTORING_COLLECTIVE);
    }

    public function scopePlanType(Builder $query, string $planType): Builder
    {
        return $query->where('plan_type', $planType);
    }

    /**
     * فلتر الكتالوج بنفس حقول الإدارة:
     * عامة (بدون مرحلة/مادة) تظهر في كل اختيار.
     * المربوطة بمرحلة تظهر مع هذه المرحلة، ومع مادتها إن حُددت.
     */
    public function scopeForSchoolProgram(Builder $query, ?int $yearId = null, ?int $subjectId = null): Builder
    {
        if (! $yearId && ! $subjectId) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($yearId, $subjectId) {
            $q->where(function (Builder $general) {
                $general->whereNull('academic_year_id')->whereNull('academic_subject_id');
            });

            if ($yearId && $subjectId) {
                $q->orWhere(function (Builder $yearAndSubject) use ($yearId, $subjectId) {
                    $yearAndSubject->where('academic_year_id', $yearId)
                        ->where(function (Builder $subjectMatch) use ($subjectId) {
                            $subjectMatch->whereNull('academic_subject_id')
                                ->orWhere('academic_subject_id', $subjectId);
                        });
                });
                $q->orWhere(function (Builder $subjectOnly) use ($subjectId) {
                    $subjectOnly->whereNull('academic_year_id')
                        ->where('academic_subject_id', $subjectId);
                });

                return;
            }

            if ($yearId) {
                $q->orWhere('academic_year_id', $yearId);

                return;
            }

            $q->orWhere('academic_subject_id', $subjectId);
        });
    }

    public function scopeSchoolRelevant(Builder $query): Builder
    {
        return $query->whereIn('scope', [
            self::SCOPE_GLOBAL,
            self::SCOPE_TUTORING_COLLECTIVE,
        ]);
    }

    public function schoolProgramLabel(): ?string
    {
        $parts = [];
        if ($this->academicYear) {
            $parts[] = $this->academicYear->name;
        }
        if ($this->academicSubject) {
            $parts[] = $this->academicSubject->name;
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    public function matchesTutoringGroup(TutoringGroup $group): bool
    {
        if ($this->tutoring_group_id && (int) $this->tutoring_group_id !== (int) $group->id) {
            return false;
        }
        if ($this->academic_year_id && (int) $this->academic_year_id !== (int) ($group->academic_year_id ?: 0)) {
            return false;
        }
        if ($this->academic_subject_id && (int) $this->academic_subject_id !== (int) ($group->academic_subject_id ?: 0)) {
            return false;
        }

        return true;
    }

    public function coverImageUrl(): ?string
    {
        $path = trim((string) ($this->cover_image_path ?? ''));
        if ($path === '') {
            return null;
        }

        return \App\Services\PublicMediaStorage::publicUrl($path);
    }

    public function label(): string
    {
        return match ($this->scope) {
            self::SCOPE_TUTORING_INDIVIDUAL => 'حصص فردية',
            self::SCOPE_TUTORING_COLLECTIVE => 'حصص جماعية / مدرسة',
            self::SCOPE_PRIVATE_LESSONS => 'حصص خاصة 1:1',
            default => 'عام (كل التدريس)',
        };
    }

    public function currencyCode(): string
    {
        return strtoupper((string) ($this->currency ?: platform_currency()));
    }

    public function formattedPrice(): string
    {
        if ((float) $this->price <= 0) {
            return app()->getLocale() === 'ar' ? 'مجاناً' : 'Free';
        }

        return format_money((float) $this->price);
    }

    public function formattedOriginalPrice(): ?string
    {
        if (! $this->original_price || (float) $this->original_price <= (float) $this->price) {
            return null;
        }

        return format_money((float) $this->original_price);
    }

    public function savingsAmount(): float
    {
        if (! $this->original_price) {
            return 0.0;
        }

        return max(0, (float) $this->original_price - (float) $this->price);
    }

    public function savingsPercent(): int
    {
        if (! $this->original_price || (float) $this->original_price <= 0) {
            return 0;
        }

        return (int) round($this->savingsAmount() / (float) $this->original_price * 100);
    }

    public function sessionMinutes(): int
    {
        return max(15, (int) ($this->session_minutes ?: 60));
    }

    public function totalMinutes(): int
    {
        return $this->sessionMinutes() * max(1, (int) $this->units_count);
    }

    /**
     * Total teaching hours in the pack, e.g. 8 sessions × 60min = 8 hours.
     */
    public function totalHoursLabel(): string
    {
        $hours = $this->totalMinutes() / 60;
        $value = fmod($hours, 1.0) === 0.0 ? (string) (int) $hours : number_format($hours, 1);

        return app()->getLocale() === 'ar' ? $value.' ساعة' : $value.' hours';
    }

    public function pricePerUnit(): float
    {
        $units = max(1, (int) $this->units_count);

        return round((float) $this->price / $units, 2);
    }

    /**
     * باقة مادة أنشأتها/عدّلتها الإدارة من «أسعار الواجهة» — سعرها الخاص هو المرجع
     * (وليس مصفوفة تسعير الحصة الموحّد) حتى لا يتضارب المعروض مع المحصَّل.
     */
    public function hasOwnStorefrontPrice(): bool
    {
        return (int) $this->academic_subject_id > 0
            && (float) $this->price > 0
            && (int) $this->units_count > 0;
    }

    /**
     * سعر الحصة المحدد صراحةً من الإدارة لخيار شراء: small (2 حصص) / bulk (8 حصص) / urgent (مستعجلة).
     * null = لا يوجد سعر خاص → يُستخدم سعر الحصة العادي للباقة.
     */
    public function tierUnitPrice(string $kind): ?float
    {
        $column = match ($kind) {
            'small' => 'unit_price_small',
            'bulk' => 'unit_price_bulk',
            'urgent' => 'unit_price_urgent',
            default => null,
        };
        if ($column === null || ! array_key_exists($column, $this->getAttributes())) {
            return null;
        }

        $value = $this->getAttribute($column);
        if ($value === null || (float) $value <= 0) {
            return null;
        }

        return round((float) $value, 2);
    }

    /** نفس tierUnitPrice لكن من عدد الحصص المختار (2 أو 8) أو الحصة المستعجلة. */
    public function selectionUnitPrice(int $sessions, bool $urgent = false): ?float
    {
        return match (true) {
            $urgent => $this->tierUnitPrice('urgent'),
            $sessions === \App\Services\PricingStorefrontCatalog::SMALL_SESSIONS => $this->tierUnitPrice('small'),
            $sessions === \App\Services\PricingStorefrontCatalog::BULK_SESSIONS => $this->tierUnitPrice('bulk'),
            default => null,
        };
    }

    public function packageSubjectCount(): int
    {
        if ($this->relationLoaded('subjects') && $this->subjects->isNotEmpty()) {
            return $this->subjects->count();
        }

        if (Schema::hasTable('service_package_subjects')) {
            $pivotCount = (int) $this->subjects()->count();
            if ($pivotCount > 0) {
                return $pivotCount;
            }
        }

        return $this->academic_subject_id ? 1 : 0;
    }

    public function isMixedPackage(): bool
    {
        // المتنوعة فقط عند max_subjects > 1 أو مواد متعددة صراحةً —
        // لا تُخلط باقات الحصص الفردية بسبب pivot مواد بالخطأ.
        if ((int) ($this->max_subjects ?? 0) > 1) {
            return true;
        }

        if ($this->plan_type === self::PLAN_PRIVATE
            || in_array($this->scope, [self::SCOPE_PRIVATE_LESSONS, self::SCOPE_TUTORING_INDIVIDUAL], true)) {
            return false;
        }

        return $this->packageSubjectCount() > 1;
    }

    public function maxSelectableSubjects(): ?int
    {
        $count = $this->packageSubjectCount();
        $cap = $this->max_subjects !== null ? (int) $this->max_subjects : null;
        if ($cap !== null && $cap > 0) {
            // باقة بمواد متعددة وmax_subjects=1 غالباً إعداد قديم لباقة فردية — اسمح بكل مواد الباقة.
            if ($cap < 2 && $count > 1) {
                return $count;
            }

            return $cap;
        }

        if ($count > 1) {
            return $count;
        }

        return null;
    }

    public function formattedPricePerUnit(): string
    {
        if ((float) $this->price <= 0) {
            return app()->getLocale() === 'ar' ? 'مجاناً' : 'Free';
        }

        return format_money($this->pricePerUnit());
    }

    /**
     * Human validity window, e.g. "60 يوم (شهران)".
     */
    public function validityLabel(): string
    {
        $isRtl = app()->getLocale() === 'ar';

        if (! $this->duration_days) {
            return $isRtl ? 'بدون تاريخ انتهاء' : 'No expiry';
        }

        $days = (int) $this->duration_days;
        $months = (int) round($days / 30);

        if ($days < 30 || $months < 1) {
            return $isRtl ? $days.' يوم' : $days.' days';
        }

        $monthsLabel = $isRtl
            ? match (true) {
                $months === 1 => 'شهر',
                $months === 2 => 'شهران',
                $months <= 10 => $months.' أشهر',
                default => $months.' شهراً',
            }
        : $months.' months';

        return $isRtl
            ? $days.' يوم ('.$monthsLabel.')'
            : $days.' days ('.$monthsLabel.')';
    }

    /**
     * Suggested pace so the pack finishes before expiry, e.g. 4 sessions / month.
     */
    public function sessionsPerMonth(): ?float
    {
        if (! $this->duration_days || (int) $this->duration_days < 7) {
            return null;
        }

        $months = max(1, (int) round((int) $this->duration_days / 30));

        return round(max(1, (int) $this->units_count) / $months, 1);
    }

    public function scopeUsageHint(): string
    {
        $isRtl = app()->getLocale() === 'ar';

        return match ($this->scope) {
            self::SCOPE_TUTORING_INDIVIDUAL => $isRtl
                ? 'تُستخدم في حجز الحصص الفردية مع المعلم'
                : 'Used for one-on-one tutoring bookings',
            self::SCOPE_TUTORING_COLLECTIVE => $isRtl
                ? 'تُستخدم في حصص المجموعات ومواد المدرسة'
                : 'Used for group classes and school subjects',
            self::SCOPE_PRIVATE_LESSONS => $isRtl
                ? 'تُستخدم في الحصص الخاصة 1:1 داخل الكورسات'
                : 'Used for private 1:1 course sessions',
            default => $isRtl
                ? 'تُستخدم في أي خدمة تدريس: فردي، جماعي، أو خاص'
                : 'Works with any tutoring service: individual, group or private',
        };
    }

    public function isCommercialPlan(): bool
    {
        return filled($this->plan_type) && filled($this->term_months);
    }

    public function isPremier(): bool
    {
        return $this->plan_type === self::PLAN_PREMIER;
    }

    public function planLabel(): string
    {
        return self::planTypes()[$this->plan_type] ?? ($this->name ?: 'Plan');
    }

    public function planIcon(): string
    {
        return match ($this->plan_type) {
            self::PLAN_SCHOOL => 'fa-school',
            self::PLAN_PRIVATE => 'fa-user',
            self::PLAN_PREMIER => 'fa-star',
            default => 'fa-box-open',
        };
    }

    public function weeklySessionsTotal(): int
    {
        return max(0, (int) $this->weekly_group_sessions) + max(0, (int) $this->weekly_private_sessions);
    }

    public function computedUnitsForTerm(): int
    {
        $months = max(1, (int) ($this->term_months ?: 1));

        return max(1, $this->weeklySessionsTotal() * 4 * $months);
    }

    public function termLabel(): string
    {
        $isRtl = app()->getLocale() === 'ar';
        $months = (int) ($this->term_months ?: 0);

        return match ($months) {
            1 => $isRtl ? 'شهر' : '1 month',
            3 => $isRtl ? '3 أشهر' : '3 months',
            6 => $isRtl ? '6 أشهر' : '6 months',
            default => $this->validityLabel(),
        };
    }

    public function savingsVsMonthlyLabel(): ?string
    {
        $amount = $this->savingsAmount();
        if ($amount <= 0 || (int) $this->term_months <= 1) {
            return null;
        }

        $isRtl = app()->getLocale() === 'ar';
        $money = number_format($amount, 0).' '.currency_symbol();

        return $isRtl
            ? 'وفر '.$money.' مقارنة بالدفع الشهري لمدة '.$this->term_months.' أشهر'
            : 'Save '.$money.' vs paying monthly for '.$this->term_months.' months';
    }

    public function featureList(): array
    {
        return array_values(array_filter($this->features ?? []));
    }

    public function giftList(): array
    {
        return array_values(array_filter($this->gifts ?? []));
    }

    public static function uniqueSlug(string $base, ?int $ignoreId = null): string
    {
        $slug = Str::slug($base) ?: 'package';
        $original = $slug;
        $i = 2;
        while (static::query()
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $original.'-'.$i;
            $i++;
        }

        return $slug;
    }

    public static function scopes(): array
    {
        return [
            self::SCOPE_GLOBAL => 'عام (كل التدريس)',
            self::SCOPE_TUTORING_INDIVIDUAL => 'حصص فردية',
            self::SCOPE_TUTORING_COLLECTIVE => 'حصص جماعية / مدرسة',
            self::SCOPE_PRIVATE_LESSONS => 'حصص خاصة 1:1',
        ];
    }

    public static function planTypes(): array
    {
        return [
            self::PLAN_SCHOOL => 'School Plan',
            self::PLAN_PRIVATE => 'Private Plan',
            self::PLAN_PREMIER => 'Premier Plan',
        ];
    }

    public static function termMonthsOptions(): array
    {
        return [1, 3, 6];
    }

    /**
     * @return array<string, array{label: string, tagline: ?string, icon: string, featured: bool, terms: \Illuminate\Support\Collection<int, self>}>
     */
    public static function commercialCatalogMatrix($packages = null): array
    {
        $packages = $packages ?: static::query()->commercial()->ordered()->get();
        $matrix = [];

        foreach (self::planTypes() as $type => $label) {
            $terms = $packages->where('plan_type', $type)->sortBy('term_months')->values();
            if ($terms->isEmpty()) {
                continue;
            }
            $sample = $terms->first();
            $matrix[$type] = [
                'label' => $label,
                'tagline' => $sample->tagline ?: $sample->description,
                'icon' => $sample->planIcon(),
                'featured' => $type === self::PLAN_PREMIER,
                'features' => $sample->featureList(),
                'gifts' => $sample->giftList(),
                'community' => (bool) $sample->includes_community,
                'libraries' => (bool) $sample->includes_libraries,
                'weekly_group' => (int) $sample->weekly_group_sessions,
                'weekly_private' => (int) $sample->weekly_private_sessions,
                'terms' => $terms->keyBy(fn (self $p) => (int) $p->term_months),
            ];
        }

        return $matrix;
    }
}
