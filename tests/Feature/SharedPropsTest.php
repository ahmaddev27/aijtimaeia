<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SharedPropsTest extends TestCase
{
    use RefreshDatabase;

    public function test_permissions_are_shared_as_an_empty_list_until_roles_exist()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertInertia(
            fn (Assert $page) => $page->where('auth.permissions', [])
        );
    }
}
