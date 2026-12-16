<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * #365: the governorate's decision on a humanitarian case is gone, so every case is approved from the moment it is
 * created. Rows still waiting for the governorate or declined become approved (one UPDATE; `updated_at` is left as
 * it was). The columns reviewed_at, reviewed_by and review_note stay for the rows that hold a decision: nothing is
 * dropped, the code only stops writing and showing them. The permission `external_cases.review` is deleted with its
 * role and user links.
 *
 * Deploy order: the new code goes live first and writes the status explicitly, so it works on the old default too.
 */
return new class extends Migration
{
    private const PERMISSION = 'external_cases.review';

    public function up(): void
    {
        Schema::table('external_cases', function (Blueprint $table): void {
            $table->string('status', 24)->default('governorate_approved')->change();
        });

        $this->approveLegacyRows();
        $this->deletePermission();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // Only the default and the permission row come back: the rows that were approved by this migration stay approved.
    public function down(): void
    {
        Schema::table('external_cases', function (Blueprint $table): void {
            $table->string('status', 24)->default('pending_governorate')->change();
        });

        DB::table('permissions')->insertOrIgnore([
            'name' => self::PERMISSION, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function approveLegacyRows(): void
    {
        DB::table('external_cases')
            ->whereIn('status', ['pending_governorate', 'governorate_declined'])
            ->update(['status' => 'governorate_approved', 'updated_at' => DB::raw('updated_at')]);
    }

    private function deletePermission(): void
    {
        DB::transaction(function (): void {
            $ids = DB::table('permissions')->where('name', self::PERMISSION)->pluck('id')->all();

            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        });
    }
};
