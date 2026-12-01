<?php

namespace App\Support;

/**
 * Normalize and validate phones using config/phone_countries.php (E.164-style: dial_code + national).
 */
final class InternationalPhone
{
    public const MESSAGE = 'رقم الجوال غير صحيح لدولة الاتصال المختارة.';

    /**
     * @return array{code: string, dial_code: string, name_ar?: string, validation?: array{regex?: string}, example?: string}|null
     */
    public static function countryByDialCode(?string $dialCode): ?array
    {
        $dial = trim((string) $dialCode);
        if ($dial === '') {
            return null;
        }
        if (! str_starts_with($dial, '+')) {
            $dial = '+'.ltrim($dial, '+');
        }

        $countries = config('phone_countries.countries', []);
        foreach ($countries as $country) {
            if (! is_array($country)) {
                continue;
            }
            if (($country['dial_code'] ?? '') === $dial) {
                return $country;
            }
        }

        return null;
    }

    /**
     * @return array{code: string, dial_code: string, validation?: array{regex?: string}, example?: string}|null
     */
    public static function countryByCode(?string $code): ?array
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return null;
        }

        foreach (config('phone_countries.countries', []) as $country) {
            if (is_array($country) && strtoupper((string) ($country['code'] ?? '')) === $code) {
                return $country;
            }
        }

        return null;
    }

    /**
     * Normalize national digits for a country (strip non-digits, leading zeros; EG keeps 1xxxxxxxxx).
     */
    public static function normalizeNational(string $rawPhone, array $country): ?string
    {
        $rawDigits = preg_replace('/\D/', '', $rawPhone) ?? '';
        if ($rawDigits === '') {
            return null;
        }

        $dialDigits = preg_replace('/\D/', '', (string) ($country['dial_code'] ?? '')) ?? '';
        if ($dialDigits !== '' && str_starts_with($rawDigits, $dialDigits)) {
            $rawDigits = substr($rawDigits, strlen($dialDigits));
        }

        $national = ltrim($rawDigits, '0');

        // Egypt: keep 1xxxxxxxxx after stripping leading 0 from 01…
        if (($country['code'] ?? '') === 'EG' && ! str_starts_with($national, '1')) {
            if (str_starts_with($rawDigits, '01')) {
                $national = substr($rawDigits, 1);
            }
        }

        if (strlen($national) < 7) {
            return null;
        }

        if (($country['code'] ?? '') === 'EG') {
            if (strlen($rawDigits) < 10 && strlen($national) !== 10) {
                return null;
            }
            if (strlen($national) !== 10) {
                return null;
            }
        }

        $regex = $country['validation']['regex'] ?? null;
        if (is_string($regex) && $regex !== '' && ! preg_match($regex, $national)) {
            return null;
        }

        return $national;
    }

    /**
     * Full stored phone: +dial + national (e.g. +201012345678).
     *
     * @param  array{dial_code?: string, code?: string}|null  $country
     */
    public static function normalize(?string $phone, ?array $country = null, ?string $countryCode = null, ?string $dialCode = null): ?string
    {
        if (! is_string($phone) || trim($phone) === '') {
            return null;
        }

        $country = $country
            ?? self::countryByDialCode($dialCode)
            ?? self::countryByCode($countryCode)
            ?? self::detectCountryFromFullNumber($phone);

        if ($country === null) {
            // Fallback: accept already-normalized E.164-like or legacy Egypt 01…
            $egypt = EgyptMobilePhone::normalize($phone);
            if ($egypt !== null) {
                return '+20'.ltrim($egypt, '0');
            }

            $digits = preg_replace('/\D/', '', $phone) ?? '';
            if (strlen($digits) >= 10 && str_starts_with(trim($phone), '+')) {
                return '+'.$digits;
            }

            return null;
        }

        $national = self::normalizeNational($phone, $country);
        if ($national === null) {
            return null;
        }

        return ($country['dial_code'] ?? '').$national;
    }

    /**
     * Detect country by matching longest dial_code prefix on digits.
     *
     * @return array{code: string, dial_code: string, validation?: array{regex?: string}}|null
     */
    public static function detectCountryFromFullNumber(string $phone): ?array
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        $best = null;
        $bestLen = 0;
        foreach (config('phone_countries.countries', []) as $country) {
            if (! is_array($country)) {
                continue;
            }
            $dialDigits = preg_replace('/\D/', '', (string) ($country['dial_code'] ?? '')) ?? '';
            if ($dialDigits === '' || ! str_starts_with($digits, $dialDigits)) {
                continue;
            }
            $len = strlen($dialDigits);
            if ($len > $bestLen) {
                $best = $country;
                $bestLen = $len;
            }
        }

        return $best;
    }

    public static function failMessage(?array $country = null): string
    {
        $example = is_array($country) ? ($country['example'] ?? $country['placeholder'] ?? '') : '';
        if ($example !== '') {
            return self::MESSAGE.' مثال: '.$example;
        }

        return self::MESSAGE;
    }

    /**
     * Validation rules for a phone field (international; optional country from request).
     *
     * @return list<string|\Closure>
     */
    public static function rules(bool $required = true, ?string $countryCodeInput = null, ?string $dialCodeInput = null): array
    {
        $base = $required ? ['required'] : ['nullable'];

        return array_merge($base, [
            'string',
            'max:40',
            function (string $attribute, mixed $value, \Closure $fail) use ($countryCodeInput, $dialCodeInput): void {
                if ($value === null || $value === '') {
                    return;
                }
                $country = self::countryByDialCode($dialCodeInput)
                    ?? self::countryByCode($countryCodeInput)
                    ?? self::detectCountryFromFullNumber(is_string($value) ? $value : (string) $value);
                $normalized = self::normalize(
                    is_string($value) ? $value : (string) $value,
                    $country,
                    $countryCodeInput,
                    $dialCodeInput
                );
                if ($normalized === null) {
                    $fail(self::failMessage($country));
                }
            },
        ]);
    }
}
