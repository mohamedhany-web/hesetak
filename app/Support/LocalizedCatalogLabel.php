<?php

namespace App\Support;

/**
 * عرض أسماء الكتالوج المخزّنة بالعربية داخل النسخة الإنجليزية.
 * يستبدل عبارات كاملة فقط (أطول أولاً) ويتجنب الخلط الجزئي مثل «المScienceات».
 */
final class LocalizedCatalogLabel
{
    /** @var array<string, string> */
    private const PHRASES = [
        'رياض الأطفال' => 'Kindergarten',
        'المرحلة الابتدائية' => 'Primary school',
        'الابتدائية' => 'Primary',
        'الابتدائي' => 'Primary',
        'ابتدائي' => 'Primary',
        'المرحلة المتوسطة' => 'Middle school',
        'المتوسط(الاعدادي)' => 'Middle school',
        'المتوسط(الإعدادي)' => 'Middle school',
        'المتوسطة' => 'Middle school',
        'المتوسط' => 'Middle school',
        'متوسط' => 'Middle school',
        'المرحلة الثانوية' => 'Secondary school',
        'الثانوية' => 'Secondary',
        'الثانوي' => 'Secondary',
        'ثانوي' => 'Secondary',
        'المنهج الدولي' => 'International curriculum',
        'مناهج دولية' => 'International curricula',
        'دولي' => 'International',
        'الجامعة' => 'University',
        'جامعي' => 'University',
        'اختبار القياس' => 'Qiyas test',
        'تحصيلي' => 'Achievement',
        'القياس' => 'Qiyas',
        'قدرات' => 'Aptitude',
        'المهارات' => 'Skills',
        'مهارات' => 'Skills',
        'لغة عربية' => 'Arabic',
        'اللغة العربية' => 'Arabic language',
        'الرياضيات' => 'Mathematics',
        'رياضيات' => 'Mathematics',
        'الاحصاء' => 'Statistics',
        'الإحصاء' => 'Statistics',
        'العلوم' => 'Science',
        'علوم' => 'Science',
        'لغة إنجليزية' => 'English',
        'اللغة الإنجليزية' => 'English language',
        'اللغة الانجليزية' => 'English language',
        'اجتماعيات' => 'Social studies',
        'الفيزياء' => 'Physics',
        'فيزياء' => 'Physics',
        'الكيمياء' => 'Chemistry',
        'كيمياء' => 'Chemistry',
        'الأحياء' => 'Biology',
        'احياء' => 'Biology',
        'أحياء' => 'Biology',
        'باقة الرياضيات' => 'Mathematics package',
        'باقة حصص' => 'Lesson package',
        'باقة' => 'Package',
        'حصة' => 'lesson',
        'حصص' => 'lessons',
        'المحاسبة والمالية' => 'Accounting & finance',
        'رسم هندسي' => 'Technical drawing',
        'ميكانيكا' => 'Mechanics',
        'تقنية المعلومات' => 'Information technology',
    ];

    public static function text(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '' || app()->getLocale() !== 'en') {
            return $value;
        }
        if (! preg_match('/\p{Arabic}/u', $value)) {
            return $value;
        }

        // تطابق كامل أولاً
        if (isset(self::PHRASES[$value])) {
            return self::PHRASES[$value];
        }

        $phrases = self::PHRASES;
        uksort($phrases, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        $out = $value;
        foreach ($phrases as $arabic => $english) {
            $out = self::replaceWholePhrase($out, $arabic, $english);
        }

        $out = trim(preg_replace('/\s+/u', ' ', $out) ?? $out);

        // إن بقي خليط عربي+لاتيني بعد الاستبدال الجزئي، أعد النص الأصلي أوضح من الخلط.
        if (preg_match('/\p{Arabic}/u', $out) && preg_match('/[A-Za-z]{2,}/', $out)) {
            return $value;
        }

        return $out;
    }

    private static function replaceWholePhrase(string $haystack, string $arabic, string $english): string
    {
        $pattern = '/(?<![\p{Arabic}])'.preg_quote($arabic, '/').'(?![\p{Arabic}])/u';
        $replaced = preg_replace($pattern, $english, $haystack);

        return is_string($replaced) ? $replaced : $haystack;
    }
}
