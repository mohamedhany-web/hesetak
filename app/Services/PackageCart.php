<?php

namespace App\Services;

use App\Models\ServicePackage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Session;

/**
 * سلة جلسة لشراء أكثر من باقة ثم الدفع.
 */
class PackageCart
{
    public const SESSION_KEY = 'hesetak_package_cart';

    /**
     * @return list<array{package_id:int,year_id:?int,subject_id:?int,instructor_id:?int,term_months:?int,weekly_sessions:?int,sessions:?int,schedule_notes:?string,label:string,unit_price:float,total:float}>
     */
    public static function items(): array
    {
        $raw = Session::get(self::SESSION_KEY, []);

        return is_array($raw) ? array_values($raw) : [];
    }

    public static function count(): int
    {
        return count(self::items());
    }

    public static function clear(): void
    {
        Session::forget(self::SESSION_KEY);
    }

    /**
     * @param  array{package_id:int,year_id?:?int,subject_id?:?int,instructor_id?:?int,term_months?:?int,weekly_sessions?:?int,sessions?:?int,schedule_notes?:?string}  $item
     */
    public static function add(array $item): void
    {
        $packageId = (int) ($item['package_id'] ?? 0);
        $package = ServicePackage::query()->find($packageId);
        if (! $package || ! $package->is_active) {
            throw new \InvalidArgumentException('الباقة غير متاحة.');
        }

        if ($package->isMixedPackage()) {
            throw new \InvalidArgumentException(
                app()->getLocale() === 'ar'
                    ? 'للباقة المتنوعة استخدم صفحة تحديد المواعيد لجميع المواد ثم أضفها مرة واحدة للسلة.'
                    : 'For mixed packages, use the multi-subject schedule page and add once to cart.'
            );
        }

        $isUrgent = ! empty($item['urgent']);
        $sessions = max(1, (int) ($item['sessions'] ?? $package->units_count ?: 1));
        if ($isUrgent) {
            $sessions = 1;
        }
        $quote = app(PricingStorefrontCatalog::class)->quoteForSelection(
            $package,
            $sessions,
            isset($item['year_id']) ? (int) $item['year_id'] ?: null : null,
            isset($item['subject_id']) ? (int) $item['subject_id'] ?: null : null,
            isset($item['curriculum_type']) ? trim((string) $item['curriculum_type']) ?: null : null,
            $isUrgent,
        );
        $unit = $quote['unit'];
        $total = $quote['total'];

        $entry = [
            'key' => uniqid('pkg_', true),
            'package_id' => $packageId,
            'year_id' => isset($item['year_id']) ? (int) $item['year_id'] ?: null : null,
            'subject_id' => isset($item['subject_id']) ? (int) $item['subject_id'] ?: null : null,
            'instructor_id' => isset($item['instructor_id']) ? (int) $item['instructor_id'] ?: null : null,
            'term_months' => isset($item['term_months']) ? (int) $item['term_months'] ?: null : null,
            'weekly_sessions' => isset($item['weekly_sessions']) ? (int) $item['weekly_sessions'] ?: null : null,
            'sessions' => $sessions,
            'schedule_notes' => isset($item['schedule_notes']) ? trim((string) $item['schedule_notes']) ?: null : null,
            'label' => (string) ($item['label'] ?? $package->name),
            'unit_price' => round((float) $unit, 2),
            'total' => $total,
        ];

        $items = self::items();
        $items[] = $entry;
        Session::put(self::SESSION_KEY, $items);
    }

    /**
     * باقة متنوعة: سطر واحد في السلة بسعر الباقة الكامل ومواعيد كل مادة.
     *
     * @param  array{
     *   package_id:int,
     *   year_id?:?int,
     *   curriculum_type?:?string,
     *   sessions?:?int,
     *   subject_lines:list<array{subject_id:int,instructor_id:int,schedule_notes?:?string}>,
     *   label?:string
     * }  $item
     */
    public static function addMixedBundle(array $item): void
    {
        $packageId = (int) ($item['package_id'] ?? 0);
        $package = ServicePackage::query()->find($packageId);
        if (! $package || ! $package->is_active || ! $package->isMixedPackage()) {
            throw new \InvalidArgumentException('باقة متنوعة غير متاحة.');
        }

        $lines = array_values(array_filter($item['subject_lines'] ?? [], static function ($row) {
            return is_array($row)
                && (int) ($row['subject_id'] ?? 0) > 0
                && (int) ($row['instructor_id'] ?? 0) > 0;
        }));
        if ($lines === []) {
            throw new \InvalidArgumentException('اختر معلماً ومواعيد لكل مادة.');
        }

        $sessions = max(1, (int) ($item['sessions'] ?? $package->units_count ?: 1));
        $quote = app(PricingStorefrontCatalog::class)->quoteForSelection(
            $package,
            $sessions,
            isset($item['year_id']) ? (int) $item['year_id'] ?: null : null,
            null,
            isset($item['curriculum_type']) ? trim((string) $item['curriculum_type']) ?: null : null,
        );

        $notes = collect($lines)
            ->map(function (array $row) {
                $sid = (int) $row['subject_id'];
                $note = trim((string) ($row['schedule_notes'] ?? ''));
                if ($note === '') {
                    return null;
                }

                return '#'.$sid.': '.$note;
            })
            ->filter()
            ->implode("\n");

        $entry = [
            'key' => uniqid('pkg_mixed_', true),
            'package_id' => $packageId,
            'year_id' => isset($item['year_id']) ? (int) $item['year_id'] ?: null : null,
            'subject_id' => (int) $lines[0]['subject_id'],
            'curriculum_type' => isset($item['curriculum_type']) ? trim((string) $item['curriculum_type']) ?: null : null,
            'mixed_bundle' => true,
            'mixed_subjects' => collect($lines)->map(fn (array $row) => [
                'subject_id' => (int) $row['subject_id'],
                'instructor_id' => (int) $row['instructor_id'],
                'schedule_notes' => trim((string) ($row['schedule_notes'] ?? '')) ?: null,
            ])->all(),
            'instructor_id' => null,
            'weekly_sessions' => null,
            'sessions' => $sessions,
            'schedule_notes' => $notes !== '' ? $notes : null,
            'label' => (string) ($item['label'] ?? $package->name),
            'unit_price' => round((float) $quote['unit'], 2),
            'total' => round((float) $quote['total'], 2),
        ];

        $items = array_values(array_filter(self::items(), fn ($row) => (int) ($row['package_id'] ?? 0) !== $packageId));
        $items[] = $entry;
        Session::put(self::SESSION_KEY, $items);
    }

    public static function remove(string $key): void
    {
        $items = array_values(array_filter(self::items(), fn ($row) => ($row['key'] ?? '') !== $key));
        Session::put(self::SESSION_KEY, $items);
    }

    public static function total(): float
    {
        return round(collect(self::items())->sum(fn ($row) => (float) ($row['total'] ?? 0)), 2);
    }

    /**
     * @return Collection<int, ServicePackage>
     */
    public static function packages(): Collection
    {
        $ids = collect(self::items())->pluck('package_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return ServicePackage::query()->whereIn('id', $ids)->get()->keyBy('id');
    }
}
