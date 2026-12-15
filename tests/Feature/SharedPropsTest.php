<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AuthorizationHelpers;
use Tests\TestCase;

class SharedPropsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_without_roles_has_no_permissions()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->where('auth.permissions', [])
        );
    }

    public function test_a_user_gets_the_names_of_the_role_and_direct_permissions()
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create()->assignRole(RoleName::ReportsViewer->value);
        $user->givePermissionTo(Permission::AuditView->value);
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->where('auth.permissions', fn ($names) => collect($names)->sort()->values()->all() === [
                Permission::AuditView->value, Permission::ReportsExport->value, Permission::ReportsView->value,
            ])
        );
    }

    public function test_the_shared_user_holds_only_what_the_front_end_reads()
    {
        $user = AuthorizationHelpers::superAdmin();
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', fn ($shared) => collect($shared)->all() === [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'account_type' => 'staff',
            ])
            ->missing('auth.user.roles')
            ->missing('auth.user.permissions')
            ->missing('auth.user.pivot')
            ->missing('auth.user.created_at')
            ->where('auth.permissions', Permission::values()));
    }

    public function test_the_shared_props_carry_no_role_or_permission_objects()
    {
        $this->actingAs(AuthorizationHelpers::superAdmin());

        $json = json_encode($this->get(route('dashboard'))->viewData('page')['props']['auth']);

        $this->assertStringNotContainsString('pivot', $json);
        $this->assertStringNotContainsString('created_at', $json);
        $this->assertStringNotContainsString('guard_name', $json);
        $this->assertStringNotContainsString('model_type', $json);
    }

    public function test_the_super_admin_gets_every_permission_name()
    {
        $this->actingAs(AuthorizationHelpers::superAdmin());

        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->where('auth.permissions', Permission::values())
        );
    }

    public function test_the_status_flash_is_shared_and_the_generated_password_never_is()
    {
        $this->actingAs(User::factory()->create());

        $this->withSession(['status' => 'تم الحفظ', 'generated_password' => 'Temp-Pass-123'])
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('flash.status', 'تم الحفظ')
                ->missing('generated_password')
                ->missing('flash.generated_password'));
    }

    public function test_the_error_flash_is_shared_apart_from_the_status()
    {
        $this->actingAs(User::factory()->create());

        $this->withSession(['error' => 'تعذر الإنجاز'])
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('flash.error', 'تعذر الإنجاز')->where('flash.status', null));
    }

    public function test_the_status_flash_is_null_when_nothing_was_flashed()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->where('flash.status', null)
        );
    }

    public function test_every_response_with_a_flash_gets_its_own_id_and_one_without_gets_none()
    {
        $this->actingAs(User::factory()->create());
        $flashId = fn (array $session): ?string => $this->flushSession()->withSession($session)
            ->get(route('dashboard'))
            ->viewData('page')['props']['flash']['id'];

        $first = $flashId(['status' => 'تم الحفظ']);
        $second = $flashId(['status' => 'تم الحفظ']);

        expect($first)->toBeString()->and($second)->toBeString()->and($second)->not->toBe($first)
            ->and($flashId(['error' => 'تعذر الإنجاز']))->toBeString()
            ->and($flashId([]))->toBeNull();
    }
}
