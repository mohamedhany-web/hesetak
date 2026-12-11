<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class PublicLegalPageSettings
{
    public const CACHE_KEY = 'public_legal_pages_payload_v1';

    /** @return list<string> */
    public static function pageKeys(): array
    {
        return ['terms', 'privacy', 'refund'];
    }

    public static function settingKey(string $page): string
    {
        return 'legal_page_'.$page.'_json';
    }

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array{hero_sub: string, intro: string, sections: list<array{title: string, body: string}>}
     */
    public static function defaults(string $page): array
    {
        $brand = __('landing.nav.brand');
        $isRtl = app()->getLocale() === 'ar';

        return match ($page) {
            'terms' => [
                'hero_sub' => (string) __('public.legal_terms_hero_sub'),
                'intro' => (string) __('public.legal_terms_intro', ['brand' => $brand]),
                'sections' => collect(range(1, 8))->map(fn ($i) => [
                    'title' => (string) __('public.legal_terms_s'.$i.'_title'),
                    'body' => (string) __('public.legal_terms_s'.$i.'_body', ['brand' => $brand]),
                ])->all(),
            ],
            'privacy' => [
                'hero_sub' => (string) __('public.legal_privacy_hero_sub'),
                'intro' => (string) __('public.legal_privacy_intro', ['brand' => $brand]),
                'sections' => collect(range(1, 7))->map(fn ($i) => [
                    'title' => (string) __('public.legal_privacy_s'.$i.'_title'),
                    'body' => (string) __('public.legal_privacy_s'.$i.'_body', ['brand' => $brand]),
                ])->all(),
            ],
            'refund' => [
                'hero_sub' => $isRtl
                    ? 'سياسة الاسترداد للحصص الفردية قائمة على حجز ساعات المعلمين مسبقاً. السجل التجاري: 705518778.'
                    : 'Refunds for one-to-one lessons follow teachers’ hours booked in advance. Commercial registration: 705518778.',
                'intro' => $isRtl
                    ? 'تُقدَّم طلبات الاسترداد لخدمة العملاء عبر الواتساب الرسمي أو البريد الإلكتروني المعتمد، ولا يُعتد بطلب شفهي مع المعلم. يُنفَّذ الاسترداد المعتمد خلال 14 يوم عمل.'
                    : 'Refund requests go to customer service on the official WhatsApp or approved email. A verbal request to the teacher is not valid. Approved refunds are completed within 14 business days.',
                'sections' => [
                    [
                        'title' => $isRtl ? 'قبل بدء الدراسة' : 'Before study starts',
                        'body' => $isRtl
                            ? "إذا طُلب الاسترداد قبل موعد الحصة الأولى بـ 24 ساعة على الأقل، يُرد المبلغ كاملاً.\nيسري ذلك مع وجود حصة أولى أساسية أو تجريبية، أو قبل بدء الدراسة بدونها."
                            : "A request at least 24 hours before the first lesson is refunded in full.\nThis covers a first standard lesson, a demo, or the period before study starts.",
                    ],
                    [
                        'title' => $isRtl ? 'بعد الحصة الأولى وقبل الثانية' : 'After the first lesson, before the second',
                        'body' => $isRtl
                            ? "يُخصم سعر الحصة الأولى الفردي المنفصل (خارج خصم الباقة).\nتُخصم 15٪ رسوم إدارية وتشغيلية من إجمالي المبلغ، وأي مصاريف تحويل بنكي أو إلكتروني فعلية.\nيمكن تحويل الرصيد المتبقي إلى دورة أخرى. لا يتم تغيير المعلم بعد الحصة الأولى."
                            : "The first lesson is deducted at its separate individual price, outside the package discount.\nA 15% administrative and operating fee on the total, plus any actual bank or electronic transfer charges, is deducted.\nRemaining balance may be moved to another course. The teacher is not changed after the first lesson.",
                    ],
                    [
                        'title' => $isRtl ? 'من الحصة الثانية وحالات الأكاديمية' : 'From the second lesson, and academy-side cases',
                        'body' => $isRtl
                            ? 'بدءاً من الحصة الثانية لا يوجد استرداد نقدي، ويمكن تحويل الرصيد المتبقي إلى دورة أخرى. الدعم الإضافي برسوم يتم الاتفاق عليها. إذا تعذّر توفير مدرس مؤهل، أو تكرر الإلغاء، أو ثبت إخلال من طرف المدرس، يُرد الرصيد المتبقي بعد توفير بديل مناسب، والموافقة على أي استرداد إضافي للأكاديمية. التنفيذ خلال 14 يوم عمل.'
                            : 'From the second lesson there is no cash refund; remaining balance may be moved to another course. Extra support is charged by agreement. If a qualified teacher cannot be provided, cancellations repeat, or a teacher breach is established, the remaining balance is refunded after a suitable alternative is offered. Extra refunds need academy approval and are completed within 14 business days.',
                    ],
                ],
            ],
            default => ['hero_sub' => '', 'intro' => '', 'sections' => []],
        };
    }

    /**
     * @return array{hero_sub: string, intro: string, sections: list<array{title: string, body: string}>, from_cms: bool}
     */
    public static function payload(string $page): array
    {
        $page = in_array($page, self::pageKeys(), true) ? $page : 'terms';
        $all = Cache::remember(self::CACHE_KEY, 600, function () {
            $out = [];
            foreach (self::pageKeys() as $key) {
                $raw = Setting::getValue(self::settingKey($key));
                $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
                $out[$key] = is_array($decoded) ? $decoded : null;
            }

            return $out;
        });

        $stored = $all[$page] ?? null;
        $defaults = self::defaults($page);
        if (! is_array($stored)) {
            return $defaults + ['from_cms' => false];
        }

        $sections = [];
        foreach (($stored['sections'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            $body = trim((string) ($row['body'] ?? ''));
            if ($title === '' && $body === '') {
                continue;
            }
            $sections[] = ['title' => $title, 'body' => $body];
        }

        return [
            'hero_sub' => trim((string) ($stored['hero_sub'] ?? '')) !== ''
                ? (string) $stored['hero_sub']
                : $defaults['hero_sub'],
            'intro' => trim((string) ($stored['intro'] ?? '')) !== ''
                ? (string) $stored['intro']
                : $defaults['intro'],
            'sections' => $sections !== [] ? $sections : $defaults['sections'],
            'from_cms' => true,
        ];
    }

    /**
     * @param  array{hero_sub?: string, intro?: string, sections?: list<array{title?: string, body?: string}>}  $data
     */
    public static function save(string $page, array $data): void
    {
        if (! in_array($page, self::pageKeys(), true)) {
            return;
        }

        $sections = [];
        foreach (($data['sections'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            $body = trim((string) ($row['body'] ?? ''));
            if ($title === '' && $body === '') {
                continue;
            }
            $sections[] = ['title' => $title, 'body' => $body];
        }

        Setting::setValue(self::settingKey($page), json_encode([
            'hero_sub' => trim((string) ($data['hero_sub'] ?? '')),
            'intro' => trim((string) ($data['intro'] ?? '')),
            'sections' => $sections,
        ], JSON_UNESCAPED_UNICODE));

        self::forgetCache();
    }
}
