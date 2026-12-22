<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InactiveUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_user_cannot_log_in_on_the_web(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_user_does_not_receive_an_api_token(): void
    {
        $user = User::factory()->inactive()->create(['military_id' => '1234567-8']);

        $this->postJson('/api/login', ['military_id' => '1234567-8', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonMissingPath('token');

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_deactivated_user_loses_the_open_web_session(): void
    {
        $user = User::factory()->active()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/dashboard')->assertOk();

        $user->update(['is_active' => false]);
        // Fora do teste cada requisição resolve o usuário de novo
        $this->app['auth']->forgetGuards();

        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deactivated_user_loses_the_api_token(): void
    {
        $user = User::factory()->active()->create();
        $token = $user->createToken('auth-token')->plainTextToken;

        $this->withToken($token)->getJson('/api/me')->assertOk();

        $user->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
        $this->assertSame(0, $user->tokens()->count());
    }
}
