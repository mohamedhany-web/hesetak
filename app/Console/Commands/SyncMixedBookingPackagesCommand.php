<?php

namespace App\Console\Commands;

use App\Models\ServicePackage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * يجعل باقة الشهرين (وغيرها من الباقات الخاصة) تدعم اختيار مواد متعددة مثل باقة الشهر المتنوعة.
 */
class SyncMixedBookingPackagesCommand extends Command
{
    protected $signature = 'hesetak:sync-mixed-booking-packages
                            {--source=12 : باقة مصدر المواد والحد}
                            {--target=2 : باقة الهدف (باقة شهرين)}
                            {--max=3 : الحد الأقصى لعدد المواد}';

    protected $description = 'Enable multi-subject booking on target package using source package subjects/cap';

    public function handle(): int
    {
        $sourceId = (int) $this->option('source');
        $targetId = (int) $this->option('target');
        $max = max(2, (int) $this->option('max'));

        $source = ServicePackage::query()->find($sourceId);
        $target = ServicePackage::query()->find($targetId);
        if (! $source || ! $target) {
            $this->error('Source or target package missing.');

            return self::FAILURE;
        }

        $target->max_subjects = $max;
        if ($target->plan_type === ServicePackage::PLAN_PRIVATE || $target->plan_type === '' || $target->plan_type === null) {
            // max_subjects > 1 يكفي لـ isMixedPackage() حتى مع plan=private
        }
        $target->save();

        if (! Schema::hasTable('service_package_subjects')) {
            $this->warn('No service_package_subjects table — max_subjects saved only.');

            return self::SUCCESS;
        }

        $sourceIds = DB::table('service_package_subjects')
            ->where('service_package_id', $source->id)
            ->pluck('academic_subject_id')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($sourceIds === []) {
            $this->warn('Source package has no subjects to copy.');

            return self::SUCCESS;
        }

        $existing = DB::table('service_package_subjects')
            ->where('service_package_id', $target->id)
            ->pluck('academic_subject_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $toAttach = array_values(array_diff($sourceIds, $existing));
        $hasTimestamps = Schema::hasColumn('service_package_subjects', 'created_at');
        $now = now();
        foreach ($toAttach as $subjectId) {
            $row = [
                'service_package_id' => $target->id,
                'academic_subject_id' => $subjectId,
            ];
            if ($hasTimestamps) {
                $row['created_at'] = $now;
                $row['updated_at'] = $now;
            }
            DB::table('service_package_subjects')->insert($row);
        }

        $target->refresh();
        $this->info(sprintf(
            'Package #%d «%s»: max_subjects=%d, subjects=%d (added %d), isMixed=%s',
            $target->id,
            $target->name,
            (int) $target->max_subjects,
            $target->packageSubjectCount(),
            count($toAttach),
            $target->isMixedPackage() ? 'yes' : 'no'
        ));

        return self::SUCCESS;
    }
}
