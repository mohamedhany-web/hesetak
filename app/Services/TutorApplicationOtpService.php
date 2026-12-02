<?php

namespace App\Services;

use App\Mail\TutorApplicationOtpMail;
use App\Models\TutorApplication;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class TutorApplicationOtpService
{
    public const OTP_TTL_MINUTES = 30;

    public function requiresVerification(TutorApplication $application): bool
    {
        if ($this->isFullyVerified($application)) {
            return false;
        }

        return in_array($application->status, [
            TutorApplication::STATUS_DRAFT,
            TutorApplication::STATUS_REJECTED,
        ], true);
    }

    public function isFullyVerified(TutorApplication $application): bool
    {
        return $application->email_otp_verified_at !== null
            && $application->phone_otp_verified_at !== null;
    }

    public function sendEmailOtp(TutorApplication $application): ?string
    {
        $email = strtolower(trim((string) $application->email));
        if ($email === '') {
            throw ValidationException::withMessages(['email' => 'البريد الإلكتروني مطلوب لإرسال رمز التحقق.']);
        }

        $code = $this->generateCode();
        $application->update([
            'email_otp_hash' => Hash::make($code),
            'email_otp_expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES),
        ]);

        try {
            Mail::to($email)->send(new TutorApplicationOtpMail($application->fresh(), $code, 'email'));
        } catch (\Throwable $e) {
            Log::warning('tutor_apply_email_otp_send_failed', [
                'application_id' => $application->id,
                'error' => $e->getMessage(),
            ]);
            throw ValidationException::withMessages([
                'email_otp' => 'تعذّر إرسال رمز البريد. حاول مرة أخرى بعد قليل.',
            ]);
        }

        return config('app.debug') ? $code : null;
    }

    /**
     * @return array{success: bool, debug_code: ?string, warning: ?string}
     */
    public function sendPhoneOtp(TutorApplication $application): array
    {
        $phone = trim((string) ($application->phone ?? $application->user?->phone ?? ''));
        if ($phone === '') {
            throw ValidationException::withMessages(['phone' => 'رقم الجوال مطلوب لإرسال رمز التحقق.']);
        }

        $code = $this->generateCode();
        $application->update([
            'phone_otp_hash' => Hash::make($code),
            'phone_otp_expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES),
        ]);

        $message = 'رمز تحقق تقديم معلم على '.config('app.name').': '.$code."\nصالح ".self::OTP_TTL_MINUTES.' دقيقة.';
        $warning = null;
        $success = false;

        try {
            $waType = strtolower((string) config('services.whatsapp.type', 'disabled'));
            if ($waType === '' || $waType === 'disabled') {
                $warning = 'إرسال واتساب غير مفعّل على الخادم (WHATSAPP_TYPE). رمز الجوال لن يصل حتى تفعيل واتساب.';
                Log::warning('tutor_apply_phone_otp_whatsapp_disabled', [
                    'application_id' => $application->id,
                    'phone' => $phone,
                ]);
            } else {
                $wa = app(WhatsAppService::class);
                $result = $wa->sendMessage($phone, $message);
                $success = (bool) ($result['success'] ?? false);
                if (! empty($result['test_mode'])) {
                    $success = false;
                    $warning = 'واتساب يعمل في وضع تجريبي — لم يُرسل رمز حقيقي للجوال.';
                } elseif (! $success) {
                    $warning = 'تعذّر إرسال واتساب. تحقق من رسائل واتساب أو أعد الإرسال.';
                }
            }
        } catch (\Throwable $e) {
            Log::warning('tutor_apply_phone_otp_send_failed', [
                'application_id' => $application->id,
                'error' => $e->getMessage(),
            ]);
            $warning = 'تعذّر إرسال واتساب. تحقق من رسائل واتساب أو أعد الإرسال.';
        }

        if (config('app.debug')) {
            Log::info('tutor_apply_phone_otp_debug', [
                'application_id' => $application->id,
                'phone' => $phone,
                'code' => $code,
            ]);
        }

        return [
            'success' => $success,
            'debug_code' => config('app.debug') ? $code : null,
            'warning' => $warning,
        ];
    }

    public function sendBoth(TutorApplication $application): array
    {
        $emailDebug = null;
        $emailErrors = null;

        try {
            $emailDebug = $this->sendEmailOtp($application);
        } catch (ValidationException $e) {
            $emailErrors = $e->errors();
        } catch (\Throwable $e) {
            Log::warning('tutor_apply_email_otp_send_failed', [
                'application_id' => $application->id,
                'error' => $e->getMessage(),
            ]);
            $emailErrors = [
                'email_otp' => 'تعذّر إرسال رمز البريد. حاول مرة أخرى بعد قليل.',
            ];
        }

        $phone = $this->sendPhoneOtp($application->fresh());

        return [
            'email_debug_code' => $emailDebug,
            'email_errors' => $emailErrors,
            'phone' => $phone,
        ];
    }

    public function verifyEmail(TutorApplication $application, string $otp): void
    {
        if ($application->email_otp_verified_at !== null) {
            return;
        }

        $this->assertValidOtp(
            $application->email_otp_hash,
            $application->email_otp_expires_at,
            $otp,
            'email_otp',
            'رمز البريد غير صحيح أو منتهي.'
        );

        $application->update([
            'email_otp_verified_at' => now(),
            'email_otp_hash' => null,
            'email_otp_expires_at' => null,
        ]);
    }

    public function verifyPhone(TutorApplication $application, string $otp): void
    {
        if ($application->phone_otp_verified_at !== null) {
            return;
        }

        $this->assertValidOtp(
            $application->phone_otp_hash,
            $application->phone_otp_expires_at,
            $otp,
            'phone_otp',
            'رمز الجوال غير صحيح أو منتهي.'
        );

        $application->update([
            'phone_otp_verified_at' => now(),
            'phone_otp_hash' => null,
            'phone_otp_expires_at' => null,
        ]);
    }

    private function assertValidOtp(
        ?string $hash,
        ?\DateTimeInterface $expiresAt,
        string $otp,
        string $field,
        string $message
    ): void {
        $otp = preg_replace('/\D/', '', $otp) ?? '';
        if (strlen($otp) !== 6 || $hash === null || $expiresAt === null) {
            throw ValidationException::withMessages([$field => $message]);
        }
        if (now()->gt($expiresAt)) {
            throw ValidationException::withMessages([$field => $message]);
        }
        if (! Hash::check($otp, $hash)) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    private function generateCode(): string
    {
        return (string) random_int(100000, 999999);
    }
}