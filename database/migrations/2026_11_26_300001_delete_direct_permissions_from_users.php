<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    // Product-owner decision (2026-11-26): access comes from roles only, so direct user permissions are dropped.
    public function up(): void
    {
        DB::table(config('permission.table_names.model_has_permissions'))
            ->where('model_type', User::class)
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // The deleted grants are not recorded anywhere, so they cannot be restored.
    public function down(): void {}
};
