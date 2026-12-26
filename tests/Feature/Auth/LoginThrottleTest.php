<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_logins_from_the_same_address_are_not_limited(): void
    {
        foreach (User::factory()->count(8)->create() as $user) {
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertSessionHasNoErrors()
                ->assertRedirect();

            $this->assertAuthenticatedAs($user);
            $this->post('/logout');
        }
    }

    public function test_wrong_passwords_across_accounts_lock_the_address(): void
    {
        $users = User::factory()->count(7)->create();

        foreach ($users->take(6) as $user) {
            $this->post('/login', ['email' => $user->email, 'password' => 'errada']);
            $this->assertSame(__('auth.failed'), session('errors')->first('email'));
        }

        // A sétima é recusada mesmo com a senha certa, até o minuto passar.
        $last = ['email' => $users->last()->email, 'password' => 'password'];
        $this->post('/login', $last);
        $this->assertStringStartsWith('Muitas tentativas de login.', session('errors')->first('email'));
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post('/login', $last)->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }
}
