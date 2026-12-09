<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * نصوص صفحة دفع الباقات (قبل الدفع + ملاحظة أسفل زر الدفع) قابلة للتعديل من الأدمن.
 */
class PackageCheckoutCopySettings
{
    public const CACHE_KEY = 'package_checkout_copy_v1';

    public const KEY_NOTE_AR = 'pkg_checkout_note_ar';

    public const KEY_NOTE_EN = 'pkg_checkout_note_en';

    public const KEY_PREPAY_TITLE_AR = 'pkg_checkout_prepay_title_ar';

    public const KEY_PREPAY_TITLE_EN = 'pkg_checkout_prepay_title_en';

    public const KEY_PREPAY_BODY_AR = 'pkg_checkout_prepay_body_ar';

    public const KEY_PREPAY_BODY_EN = 'pkg_checkout_prepay_body_en';

    /** @return array<string, string> */
    public static function defaults(): array
    {
        return [
            self::KEY_NOTE_AR => 'تُخصم حصة واحدة عند اكتمال الدرس، وليس عند الحجز. يمكنك متابعة الرصيد من لوحة الطالب.',
            self::KEY_NOTE_EN => 'One credit is deducted when the lesson completes, not at booking. Track balance from your student dashboard.',
            self::KEY_PREPAY_TITLE_AR => 'قبل الدفع',
            self::KEY_PREPAY_TITLE_EN => 'Before you pay',
            self::KEY_PREPAY_BODY_AR => '',
            self::KEY_PREPAY_BODY_EN => '',
        ];
    }

    /** @return list<string> */
    public static function editableKeys(): array
    {
        return array_keys(self::defaults());
    }

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, string> */
    public static function raw(): array
    {
        return Cache::remember(self::CACHE_KEY, 600, function () {
            $defaults = self::defaults();
            $stored = Setting::query()
                ->whereIn('key', array_keys($defaults))
                ->pluck('value', 'key')
                ->all();

            $merged = [];
            foreach ($defaults as $key => $default) {
                if (array_key_exists($key, $stored) && $stored[$key] !== null) {
                    // قيمة مخزّنة (حتى لو فارغة) تتقدّم على الافتراضي
                    $merged[$key] = (string) $stored[$key];
                } else {
                    $merged[$key] = $default;
                }
            }

            return $merged;
        });
    }

    /**
     * @return array{note: string, prepay_title: string, prepay_body: string}
     */
    public static function forLocale(?string $locale = null): array
    {
        $locale = strtolower(trim((string) ($locale ?: app()->getLocale())));
        $isAr = ! str_starts_with($locale, 'en');
        $raw = self::raw();

        return [
            'note' => trim($isAr ? $raw[self::KEY_NOTE_AR] : $raw[self::KEY_NOTE_EN]),
            'prepay_title' => trim($isAr ? $raw[self::KEY_PREPAY_TITLE_AR] : $raw[self::KEY_PREPAY_TITLE_EN])
                ?: ($isAr ? 'قبل الدفع' : 'Before you pay'),
            'prepay_body' => trim($isAr ? $raw[self::KEY_PREPAY_BODY_AR] : $raw[self::KEY_PREPAY_BODY_EN]),
        ];
    }
}
