<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_raiz_lleva_al_login_sin_sesion()
    {
        $this->get(route('home'))->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }
}
