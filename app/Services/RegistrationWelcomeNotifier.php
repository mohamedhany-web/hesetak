<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\Lang;

/**
 * ترحيب بعد التسجيل (طالب / معلم متقدّم) — إشعار داخل التطبيق ثنائي اللغة، دون تكرار.
 */
class RegistrationWelcomeNotifier
{
    public const SOURCE_STUDENT = 'student_registration';

    public const SOURCE_TUTOR = 'tutor_application_registration';

    public function notifyStudent(User $user): ?Notification
    {
        return $this->notify($user, self::SOURCE_STUDENT, '/dashboard');
    }

    public function notifyTutorApplicant(User $user): ?Notification
    {
        $profileUrl = \Illuminate\Support\Facades\Route::has('public.tutor.apply.profile')
            ? route('public.tutor.apply.profile')
            : '/tutor/apply/profile';

        return $this->notify($user, self::SOURCE_TUTOR, $profileUrl);
    }

    private function notify(User $user, string $source, string $actionUrl): ?Notification
    {
        if ($this->alreadySent($user, $source)) {
            return null;
        }

        $prefix = $source === self::SOURCE_STUDENT ? 'welcome_student' : 'welcome_tutor';
        $i18n = [
            'ar' => [
                'title' => Lang::get("auth.{$prefix}_title", [], 'ar'),
                'message' => Lang::get("auth.{$prefix}_message", [], 'ar'),
                'action_text' => Lang::get("auth.{$prefix}_action", [], 'ar'),
            ],
            'en' => [
                'title' => Lang::get("auth.{$prefix}_title", [], 'en'),
                'message' => Lang::get("auth.{$prefix}_message", [], 'en'),
                'action_text' => Lang::get("auth.{$prefix}_action", [], 'en'),
            ],
        ];

        $locale = app()->getLocale() === 'en' ? 'en' : 'ar';
        $active = $i18n[$locale];

        return app(PlatformNotifier::class)->notify($user, [
            'title' => $active['title'],
            'message' => $active['message'],
            'type' => 'system',
            'priority' => 'normal',
            'action_url' => $actionUrl,
            'action_text' => $active['action_text'],
            'sender_id' => null,
            'data' => [
                'source' => $source,
                'i18n' => $i18n,
            ],
        ]);
    }

    private function alreadySent(User $user, string $source): bool
    {
        return Notification::query()
            ->where('user_id', $user->id)
            ->where('data->source', $source)
            ->exists();
    }
}