<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions') || ! Schema::hasTable('role_permissions')) {
            return;
        }

        $adminAccessId = Permission::query()->where('name', 'admin.access')->value('id');
        if (! $adminAccessId) {
            return;
        }

        $portalOnly = ['instructor', 'student', 'teacher'];

        Role::query()
            ->whereNotIn('name', $portalOnly)
            ->whereHas('permissions')
            ->each(function (Role $role) use ($adminAccessId) {
                if ($role->permissions()->where('permissions.id', $adminAccessId)->exists()) {
                    return;
                }
                $role->permissions()->syncWithoutDetaching([(int) $adminAccessId]);
            });
    }

    public function down(): void
    {
        // لا نخلع admin.access تلقائياً — قد تكون مضافة يدوياً عن قصد.
    }
};
