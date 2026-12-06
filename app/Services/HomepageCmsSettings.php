<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * محتوى الصفحة الرئيسية القابل للتعديل من الأدمن (هيرو + طباعة).
 */
class HomepageCmsSettings
{
    public const CACHE_KEY = 'homepage_cms_settings_v1';

    public const KEY_HIDE_HERO_TEXT = 'home_hero_hide_text';

    public const KEY_EYEBROW_AR = 'home_hero_eyebrow_ar';

    public const KEY_EYEBROW_EN = 'home_hero_eyebrow_en';

    public const KEY_TITLE_AR = 'home_hero_title_ar';

    public const KEY_TITLE_EN = 'home_hero_title_en';

    public const KEY_LEAD_AR = 'home_hero_lead_ar';

    public const KEY_LEAD_EN = 'home_hero_lead_en';

    public const KEY_CTA_PRIMARY_AR = 'home_hero_cta_primary_ar';

    public const KEY_CTA_PRIMARY_EN = 'home_hero_cta_primary_en';

    public const KEY_CTA_SECONDARY_AR = 'home_hero_cta_secondary_ar';

    public const KEY_CTA_SECONDARY_EN = 'home_hero_cta_secondary_en';

    public const KEY_SHOW_SEARCH = 'home_hero_show_search';

    public const KEY_FONT_SCALE = 'home_font_scale';

    public const KEY_TITLE_SIZE = 'home_hero_title_size';

    public const KEY_LEAD_SIZE = 'home_hero_lead_size';

    /**
     * @return list<string>
     */
    public static function editableKeys(): array
    {
        return [
            self::KEY_HIDE_HERO_TEXT,
            self::KEY_EYEBROW_AR,
            self::KEY_EYEBROW_EN,
            self::KEY_TITLE_AR,
            self::KEY_TITLE_EN,
            self::KEY_LEAD_AR,
            self::KEY_LEAD_EN,
            self::KEY_CTA_PRIMARY_AR,
            self::KEY_CTA_PRIMARY_EN,
            self::KEY_CTA_SECONDARY_AR,
            self::KEY_CTA_SECONDARY_EN,
            self::KEY_SHOW_SEARCH,
            self::KEY_FONT_SCALE,
            self::KEY_TITLE_SIZE,
            self::KEY_LEAD_SIZE,
        ];
    }

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, string>
     */
    public static function raw(): array
    {
        return Cache::remember(self::CACHE_KEY, 600, function () {
            $keys = self::editableKeys();
            $stored = Setting::query()->whereIn('key', $keys)->pluck('value', 'key')->all();
            $out = [];
            foreach ($keys as $key) {
                $out[$key] = array_key_exists($key, $stored) && $stored[$key] !== null
                    ? (string) $stored[$key]
                    : '';
            }

            return $out;
        });
    }

    /**
     * نصوص الهيرو للواجهة العامة (مع fallback للترجمة).
     *
     * @return array{
     *   hide_text: bool,
     *   show_search: bool,
     *   eyebrow: string,
     *   title_html: string,
     *   lead: string,
     *   cta_primary: string,
     *   cta_secondary: string,
     *   font_scale: float,
     *   title_size: string,
     *   lead_size: string
     * }
     */
    public static function heroForLocale(?string $locale = null): array
    {
        $locale = $locale ?: app()->getLocale();
        $isAr = $locale === 'ar';
        $raw = self::raw();

        $pick = static function (string $arKey, string $enKey, string $fallback) use ($raw, $isAr): string {
            $val = trim($isAr ? ($raw[$arKey] ?? '') : ($raw[$enKey] ?? ''));

            return $val !== '' ? $val : $fallback;
        };

        $scale = (float) ($raw[self::KEY_FONT_SCALE] !== '' ? $raw[self::KEY_FONT_SCALE] : '1');
        if ($scale < 0.85) {
            $scale = 0.85;
        }
        if ($scale > 1.35) {
            $scale = 1.35;
        }

        $titleSize = trim($raw[self::KEY_TITLE_SIZE] ?? '');
        $leadSize = trim($raw[self::KEY_LEAD_SIZE] ?? '');
        if ($titleSize !== '' && ! preg_match('/^\d+(\.\d+)?(rem|px|em|%)$/', $titleSize)) {
            $titleSize = '';
        }
        if ($leadSize !== '' && ! preg_match('/^\d+(\.\d+)?(rem|px|em|%)$/', $leadSize)) {
            $leadSize = '';
        }

        return [
            'hide_text' => ($raw[self::KEY_HIDE_HERO_TEXT] ?? '') === '1',
            'show_search' => ($raw[self::KEY_SHOW_SEARCH] ?? '1') !== '0',
            'eyebrow' => $pick(self::KEY_EYEBROW_AR, self::KEY_EYEBROW_EN, (string) __('landing.mc.hero.eyebrow')),
            'title_html' => $pick(self::KEY_TITLE_AR, self::KEY_TITLE_EN, (string) __('landing.mc.hero.title_html')),
            'lead' => $pick(self::KEY_LEAD_AR, self::KEY_LEAD_EN, (string) __('landing.mc.hero.lead')),
            'cta_primary' => $pick(self::KEY_CTA_PRIMARY_AR, self::KEY_CTA_PRIMARY_EN, (string) __('landing.mc.hero.cta_request')),
            'cta_secondary' => $pick(
                self::KEY_CTA_SECONDARY_AR,
                self::KEY_CTA_SECONDARY_EN,
                $isAr ? 'تصفح الباقات' : 'Browse packages'
            ),
            'font_scale' => $scale,
            'title_size' => $titleSize,
            'lead_size' => $leadSize,
        ];
    }
}
