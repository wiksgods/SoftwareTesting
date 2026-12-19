<?php

namespace Tests\Feature;

use Database\Seeders\CgvDatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_root_redirects_to_login_and_authenticated_home_returns_200(): void
    {
        $this->seed(CgvDatabaseSeeder::class);

        $guestResp = $this->get('/');
        $guestResp->assertRedirect(route('auth.login'));

        $this->post('/auth/login', [
            'identifier' => 'minhanh@gmail.com',
            'password' => 'cgv2026demo',
        ])->assertRedirect(route('home'));

        $this->get('/')->assertStatus(200);
    }
}
