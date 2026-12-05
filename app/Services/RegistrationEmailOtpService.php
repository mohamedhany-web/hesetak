<?php

namespace App\Services;

use App\Mail\RegistrationEmailOtpMail;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class RegistrationEmailOtpService
{
    public const OTP_TTL_MINUTES = 30;

    public function send(string $email): ?string
    {
        $email = $this->normalizeEmail($email);
        if ($email === '') {
            throw ValidationException::withMessages([
                'email' => __('auth.register_validation.email_required'),
            ]);
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'email' => __('auth.register_validation.email_invalid'),
            ]);
        }

        if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages([
                'email' => __('auth.register_validation.email_unique'),
            ]);
        }

        $code = $this->generateCode();
        Cache::put($this->cacheKey($email), [
            'hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES)->timestamp,
            'verified' => false,
        ], now()->addMinutes(self::OTP_TTL_MINUTES));

        try {
            Mail::to($email)->send(new RegistrationEmailOtpMail($code));
        } catch (\Throwable $e) {
            Cache::forget($this->cacheKey($email));
            Log::warning('registration_email_otp_send_failed', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
            throw ValidationException::withMessages([
                'email_otp' => __('auth.register_email_otp.send_failed'),
            ]);
        }

        return config('app.debug') ? $code : null;
    }

    public function verify(string $email, string $otp): void
    {
        $email = $this->normalizeEmail($email);
        $this->assertValidOtp($email, $otp);
        $payload = Cache::get($this->cacheKey($email), []);
        $payload['verified'] = true;
        $payload['hash'] = null;
        Cache::put($this->cacheKey($email), $payload, now()->addMinutes(self::OTP_TTL_MINUTES));
    }

    public function assertVerifiedForRegistration(string $email, ?string $otp = null): void
    {
        $email = $this->normalizeEmail($email);
        $payload = Cache::get($this->cacheKey($email));

        if (is_array($payload) && ($payload['verified'] ?? false) === true) {
            Cache::forget($this->cacheKey($email));

            return;
        }

        if ($otp !== null && $otp !== '') {
            $this->verify($email, $otp);
            Cache::forget($this->cacheKey($email));

            return;
        }

        throw ValidationException::withMessages([
            'email_otp' => __('auth.register_email_otp.required'),
        ]);
    }

    private function assertValidOtp(string $email, string $otp): void
    {
        $payload = Cache::get($this->cacheKey($email));
        $otp = preg_replace('/\D/', '', $otp) ?? '';
        $hash = is_array($payload) ? ($payload['hash'] ?? null) : null;
        $expiresAt = is_array($payload) ? (int) ($payload['expires_at'] ?? 0) : 0;

        if (strlen($otp) !== 6 || $hash === null || $expiresAt <= 0) {
            throw ValidationException::withMessages([
                'email_otp' => __('auth.register_email_otp.invalid'),
            ]);
        }
        if (now()->timestamp > $expiresAt) {
            throw ValidationException::withMessages([
                'email_otp' => __('auth.register_email_otp.invalid'),
            ]);
        }
        if (! Hash::check($otp, (string) $hash)) {
            throw ValidationException::withMessages([
                'email_otp' => __('auth.register_email_otp.invalid'),
            ]);
        }
    }

    private function cacheKey(string $email): string
    {
        return 'registration_email_otp:'.hash('sha256', $email);
    }

    private function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    private function generateCode(): string
    {
        return (string) random_int(100000, 999999);
    }
}