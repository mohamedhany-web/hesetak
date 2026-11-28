<?php

namespace App\Services;

use App\Models\Setting;

/**
 * نافذة الباقة المتنوعة عند تجاوز حد المواد (صفحة اختيار المعلمين).
 */
class PackageBookingUpsellSettings
{
    public const KEY_CTA_URL = 'pbt_subject_cap_upsell_cta_url';

    public const KEY_CTA_LABEL_AR = 'pbt_subject_cap_upsell_cta_label_ar';

    public const KEY_CTA_LABEL_EN = 'pbt_subject_cap_upsell_cta_label_en';

    public static function defaultCtaUrl(): string
    {
        return route('public.pricing').'#mc-pricing-storefront';
    }

    /** @return array<string, string> */
    public static function defaults(): array
    {
        return [
            self::KEY_CTA_URL => self::defaultCtaUrl(),
            self::KEY_CTA_LABEL_AR => 'احصل على الباقة الحين',
            self::KEY_CTA_LABEL_EN => 'Get the package now',
        ];
    }

    /** @return list<string> */
    public static function editableKeys(): array
    {
        return array_keys(self::defaults());
    }

    public static function resolveCtaUrl(): string
    {
        $raw = trim((string) (Setting::getValue(self::KEY_CTA_URL) ?? ''));

        return $raw !== '' ? $raw : self::defaultCtaUrl();
    }

    public static function resolveCtaLabel(bool $isRtl): string
    {
        $defaults = self::defaults();
        $key = $isRtl ? self::KEY_CTA_LABEL_AR : self::KEY_CTA_LABEL_EN;
        $raw = trim((string) (Setting::getValue($key) ?? ''));

        return $raw !== '' ? $raw : (string) $defaults[$key];
    }

    public static function isValidCtaUrl(string $raw): bool
    {
        $raw = trim($raw);
        if ($raw === '') {
            return true;
        }
        if (str_starts_with($raw, '/')) {
            return ! str_starts_with($raw, '//');
        }

        return filter_var($raw, FILTER_VALIDATE_URL) !== false;
    }
}