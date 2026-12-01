<?php

namespace App\Services;

use App\Models\TutorHiringBan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class TutorHiringBanlistService
{
    public static function activeHit(?string $email, ?string $phone): ?TutorHiringBan
    {
        if (! Schema::hasTable('tutor_hiring_banlist')) {
            return null;
        }

        $email = self::normalizeEmail($email);
        $phone = self::normalizePhone($phone);

        if ($email === null && $phone === null) {
            return null;
        }

        return TutorHiringBan::query()
            ->active()
            ->where(function ($q) use ($email, $phone) {
                if ($email !== null) {
                    $q->orWhere('email', $email);
                }
                if ($phone !== null) {
                    $q->orWhere('phone', $phone);
                }
            })
            ->orderByDesc('id')
            ->first();
    }

    public static function block(
        ?string $email,
        ?string $phone,
        string $type,
        ?string $reason,
        User $actor,
        ?Carbon $until = null,
    ): TutorHiringBan {
        $email = self::normalizeEmail($email);
        $phone = self::normalizePhone($phone);

        if ($email === null && $phone === null) {
            throw new InvalidArgumentException('يجب تحديد بريد أو جوال على الأقل للحظر.');
        }

        if (! in_array($type, [TutorHiringBan::TYPE_TEMPORARY, TutorHiringBan::TYPE_PERMANENT], true)) {
            throw new InvalidArgumentException('نوع الحظر غير صالح.');
        }

        if ($type === TutorHiringBan::TYPE_TEMPORARY && $until === null) {
            throw new InvalidArgumentException('الحظر المؤقت يتطلب تاريخ انتهاء.');
        }

        return TutorHiringBan::create([
            'email' => $email,
            'phone' => $phone,
            'type' => $type,
            'reason' => filled($reason) ? trim($reason) : null,
            'blocked_until' => $type === TutorHiringBan::TYPE_TEMPORARY ? $until : null,
            'created_by' => $actor->id,
        ]);
    }

  /**
     * موافقة جزئية لفك الحظر: يُسجَّل موافق الأدمن وموافق التوظيف ثم يُفك الحظر عند اكتمال الاثنين.
     */
    public static function requestUnblock(TutorHiringBan $ban, User $actor): TutorHiringBan
    {
        if (! $ban->isActive()) {
            throw new InvalidArgumentException('هذا الحظر غير نشط.');
        }

        $changed = false;

        if (self::actorCanApproveAdminUnblock($actor) && $ban->unblock_admin_id === null) {
            $ban->unblock_admin_id = $actor->id;
            $changed = true;
        }

        if (self::actorCanApproveHrUnblock($actor) && $ban->unblock_hr_id === null) {
            $ban->unblock_hr_id = $actor->id;
            $changed = true;
        }

        if (! $changed) {
            throw new InvalidArgumentException('لا صلاحية لهذه الموافقة أو تم تسجيلها مسبقاً.');
        }

        if ($ban->unblock_admin_id !== null && $ban->unblock_hr_id !== null) {
            $ban->unblocked_at = now();
            $ban->unblocked_by = $actor->id;
        }

        $ban->save();

        return $ban->fresh();
    }

    public static function actorCanApproveAdminUnblock(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (in_array((string) $user->role, ['admin', 'super_admin'], true)) {
            return true;
        }

        return $user->hasPermission('manage.users');
    }

    public static function actorCanApproveHrUnblock(User $user): bool
    {
        if ($user->employeeCan('hr_recruitment')) {
            return true;
        }

        $allowlist = $user->employeePermissionAllowlist();
        if (is_array($allowlist) && ! empty(array_intersect(['hr', 'hr_recruitment', 'hr_desk'], $allowlist))) {
            return true;
        }

        return $user->hasPermission('manage.users') && $user->is_employee;
    }

    public static function normalizeEmail(?string $email): ?string
    {
        $email = $email !== null ? strtolower(trim($email)) : '';

        return $email !== '' ? $email : null;
    }

    public static function normalizePhone(?string $phone): ?string
    {
        $phone = $phone !== null ? trim($phone) : '';

        return $phone !== '' ? $phone : null;
    }
}