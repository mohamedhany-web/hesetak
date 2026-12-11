<?php

namespace App\Support;

use App\Models\TutorApplication;
use App\Models\User;
use App\Services\TutorApplicationStorage;
use Illuminate\Support\Facades\Schema;

final class InstructorIntroVideo
{
    /**
     * رابط فيديو تعريفي للمعلم من البروفايل أو من طلب التوظيف.
     */
    public static function resolveForUser(User $user, bool $persist = true): ?string
    {
        $fromProfile = trim((string) ($user->portfolio_intro_video_url ?? ''));
        if ($fromProfile !== '') {
            return $fromProfile;
        }

        if (! Schema::hasTable('tutor_applications')) {
            return null;
        }

        $application = TutorApplication::query()
            ->where('user_id', $user->id)
            ->where(function ($q) {
                $q->whereNotNull('intro_video_url')->where('intro_video_url', '!=', '')
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('intro_video_path')->where('intro_video_path', '!=', '');
                    });
            })
            ->orderByDesc('id')
            ->first();

        if (! $application) {
            return null;
        }

        $url = trim((string) ($application->intro_video_url ?? ''));
        if ($url === '' && filled($application->intro_video_path)) {
            $url = (string) (TutorApplicationStorage::publicUrl((string) $application->intro_video_path) ?? '');
        }
        $url = trim($url);
        if ($url === '') {
            return null;
        }

        if ($persist && Schema::hasColumn('users', 'portfolio_intro_video_url')) {
            $user->forceFill(['portfolio_intro_video_url' => $url])->saveQuietly();
        }

        return $url;
    }
}
