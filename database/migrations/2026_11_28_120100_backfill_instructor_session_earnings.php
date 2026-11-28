<?php

use App\Models\OneToOneSession;
use App\Services\OneToOneSessionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('one_to_one_sessions') || ! Schema::hasTable('agreement_payments')) {
            return;
        }

        OneToOneSession::query()
            ->where('status', OneToOneSession::STATUS_COMPLETED)
            ->orderBy('id')
            ->each(function (OneToOneSession $session) {
                try {
                    OneToOneSessionService::accrueInstructorEarningWhenReported($session);
                } catch (\Throwable) {
                    // تجاهل الحصص التي ما زالت بلا تقرير أو بلا اتفاقية نشطة.
                }
            });
    }

    public function down(): void
    {
        // لا نحذف المدفوعات المُنشأة — سجل مالي.
    }
};
