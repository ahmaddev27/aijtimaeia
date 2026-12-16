<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_old_security_address_redirects_to_the_profile_page()
    {
        $this->actingAs(User::factory()->create())
            ->get('/settings/security')
            ->assertRedirect('/settings/profile');
    }

    public function test_a_guest_is_sent_to_login_from_the_old_security_address()
    {
        $this->get('/settings/security')->assertRedirect(route('login'));
    }
}
