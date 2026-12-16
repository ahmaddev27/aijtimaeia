<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_page_is_displayed_without_a_password_confirmation_and_without_two_factor_props()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('security.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/security')
                ->missing('canManageTwoFactor')
                ->missing('twoFactorEnabled')
                ->missing('requiresConfirmation'),
            );
    }

    public function test_security_page_is_for_signed_in_users_only()
    {
        $this->get(route('security.edit'))->assertRedirect(route('login'));
    }
}
