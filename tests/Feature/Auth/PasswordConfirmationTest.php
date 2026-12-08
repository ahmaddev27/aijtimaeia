<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirm_password_screen_can_be_rendered()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('password.confirm'));

        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('auth/confirm-password'),
        );
    }

    public function test_password_confirmation_requires_authentication()
    {
        $response = $this->get(route('password.confirm'));

        $response->assertRedirect(route('login'));
    }

    public function test_the_sixth_wrong_password_in_a_minute_is_throttled()
    {
        $this->actingAs(User::factory()->create());

        foreach (range(1, 5) as $attempt) {
            $this->post(route('password.confirm.store'), ['password' => 'wrong-password'])->assertSessionHasErrors('password');
        }

        $this->post(route('password.confirm.store'), ['password' => 'wrong-password'])->assertStatus(429);
        $this->postJson(route('password.confirm.store'), ['password' => 'wrong-password'])
            ->assertStatus(429)->assertJsonPath('message', __('auth.confirm_throttled'));
    }

    public function test_a_correct_password_still_confirms_within_the_limit()
    {
        $this->actingAs(User::factory()->create());

        foreach (range(1, 3) as $attempt) {
            $this->post(route('password.confirm.store'), ['password' => 'wrong-password']);
        }

        $this->post(route('password.confirm.store'), ['password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNotNull(session('auth.password_confirmed_at'));
    }

    public function test_each_user_has_their_own_confirm_limit()
    {
        $this->actingAs(User::factory()->create());
        foreach (range(1, 5) as $attempt) {
            $this->post(route('password.confirm.store'), ['password' => 'wrong-password']);
        }

        $this->actingAs(User::factory()->create());

        $this->post(route('password.confirm.store'), ['password' => 'password'])->assertSessionHasNoErrors();
    }
}
