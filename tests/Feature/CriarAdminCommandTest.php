<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CriarAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_an_active_user_with_the_admin_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $senha = Str::random(16);

        $this->artisan('app:criar-admin')
            ->expectsQuestion('Nome', 'Maria Silva')
            ->expectsQuestion('E-mail', 'maria@exemplo.test')
            ->expectsQuestion('Senha', $senha)
            ->assertSuccessful();

        $user = User::sole();
        $this->assertSame('Maria Silva', $user->name);
        $this->assertSame('maria@exemplo.test', $user->email);
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->hasRole('admin'));
        $this->assertTrue(Hash::check($senha, $user->password));
    }

    public function test_rejects_a_weak_password(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->artisan('app:criar-admin')
            ->expectsQuestion('Nome', 'Maria Silva')
            ->expectsQuestion('E-mail', 'maria@exemplo.test')
            ->expectsQuestion('Senha', '123')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_rejects_an_email_already_in_use(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        User::factory()->create(['email' => 'maria@exemplo.test']);

        $this->artisan('app:criar-admin')
            ->expectsQuestion('Nome', 'Maria Silva')
            ->expectsQuestion('E-mail', 'maria@exemplo.test')
            ->expectsQuestion('Senha', Str::random(16))
            ->assertFailed();

        $this->assertSame(1, User::count());
    }

    public function test_requires_the_roles_to_be_seeded(): void
    {
        $this->artisan('app:criar-admin')
            ->expectsOutputToContain('db:seed')
            ->assertFailed();

        $this->assertSame(0, User::count());
    }
}
