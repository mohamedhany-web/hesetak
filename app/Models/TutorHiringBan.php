<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TutorHiringBan extends Model
{
    public const TYPE_TEMPORARY = 'temporary';

    public const TYPE_PERMANENT = 'permanent';

    protected $table = 'tutor_hiring_banlist';

    protected $fillable = [
        'email',
        'phone',
        'type',
        'reason',
        'blocked_until',
        'created_by',
        'unblocked_at',
        'unblocked_by',
        'unblock_admin_id',
        'unblock_hr_id',
    ];

    protected function casts(): array
    {
        return [
            'blocked_until' => 'datetime',
            'unblocked_at' => 'datetime',
        ];
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function unblockedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unblocked_by');
    }

    public function unblockAdminUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unblock_admin_id');
    }

    public function unblockHrUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unblock_hr_id');
    }

    public function scopeActive($query)
    {
        return $query
            ->whereNull('unblocked_at')
            ->where(function ($q) {
                $q->where('type', self::TYPE_PERMANENT)
                    ->orWhereNull('blocked_until')
                    ->orWhere('blocked_until', '>', now());
            });
    }

    public function isActive(): bool
    {
        if ($this->unblocked_at !== null) {
            return false;
        }

        if ($this->type === self::TYPE_PERMANENT) {
            return true;
        }

        return $this->blocked_until === null || $this->blocked_until->isFuture();
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            self::TYPE_PERMANENT => 'دائم',
            self::TYPE_TEMPORARY => 'مؤقت',
            default => $this->type,
        };
    }

    public function blockMessage(): string
    {
        if ($this->type === self::TYPE_PERMANENT) {
            return 'لا يمكن التقديم حالياً. تم حظر هذا البريد أو الجوال من التوظيف بشكل دائم.';
        }

        if ($this->blocked_until) {
            return 'لا يمكن التقديم حالياً. الحظر مؤقت حتى '.$this->blocked_until->format('Y-m-d H:i').'.';
        }

        return 'لا يمكن التقديم حالياً بسبب حظر مؤقت على البريد أو الجوال.';
    }
}