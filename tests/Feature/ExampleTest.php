<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_route_redirects_instead_of_rendering_a_page()
    {
        $this->get(route('home'))->assertRedirect(route('login'));
    }
}
