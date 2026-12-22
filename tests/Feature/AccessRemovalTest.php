<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\Sector;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AccessRemovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_does_not_exist(): void
    {
        $this->assertFalse(Route::has('register'));

        $this->get('/register')->assertNotFound();

        $this->post('/register', [
            'name' => 'Intruso',
            'email' => 'intruso@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'intruso@example.com']);
    }

    public function test_unprotected_user_crud_does_not_exist(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        foreach (['users.index', 'users.create', 'users.show', 'users.edit'] as $name) {
            $this->assertFalse(Route::has($name), $name);
        }

        foreach (['/users', '/users/create', "/users/{$admin->id}", "/users/{$admin->id}/edit"] as $url) {
            $this->actingAs($admin)->get($url)->assertNotFound();
        }
    }

    public function test_sector_screens_link_to_profile_only_for_who_manages_users(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $sector = Sector::factory()->create();
        $military = User::factory()->active()->create(['sector_id' => $sector->id]);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $operator = User::factory()->create();
        $operator->assignRole('operator');
        // Vê o setor, mas não administra usuários
        $operator->givePermissionTo('sectors.manage');
        $profile = 'href="'.route('admin.users.show', $military).'"';

        foreach ([route('sectors.index'), route('sectors.show', $sector)] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertSee($profile, false);
            $this->actingAs($operator)->get($url)->assertOk()->assertSee($military->name)->assertDontSee($profile, false);
        }
    }

    public function test_sector_with_assets_and_custody_logs_opens(): void
    {
        $sector = Sector::factory()->create();
        $military = User::factory()->active()->create(['sector_id' => $sector->id]);
        $sectorAsset = Asset::factory()->create(['sector_id' => $sector->id, 'custodian_user_id' => $military->id]);
        $custodyAsset = Asset::factory()->create();
        CustodyLog::factory()->create(['user_id' => $military->id])->assets()->attach($custodyAsset);

        $this->actingAs($this->adminUser())
            ->get(route('sectors.show', $sector))
            ->assertOk()
            ->assertSee($sectorAsset->qr_code)
            ->assertSee($custodyAsset->qr_code)
            ->assertSee(route('assets.edit', $custodyAsset));
    }

    public function test_dead_user_management_files_were_removed(): void
    {
        $this->assertFileDoesNotExist(app_path('Livewire/Admin/UserManagement.php'));
        $this->assertFileDoesNotExist(resource_path('views/livewire/admin/user-management.blade.php'));
        $this->assertFileDoesNotExist(app_path('Http/Requests/Auth/LoginRequest.php.backup'));
    }

    public function test_user_cannot_delete_their_own_account(): void
    {
        $user = User::factory()->create();

        $this->assertFalse(Route::has('profile.destroy'));

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertMethodNotAllowed();
        $this->actingAs($user)->get('/profile')->assertOk()->assertDontSee('confirm-user-deletion');

        $this->assertNotNull($user->fresh());
    }

    public function test_api_token_expires(): void
    {
        $minutes = config('sanctum.expiration');
        $this->assertIsInt($minutes);
        $this->assertGreaterThan(0, $minutes);

        $token = User::factory()->active()->create()->createToken('auth-token')->plainTextToken;
        $this->withToken($token)->getJson('/api/me')->assertOk();

        $this->travel($minutes + 1)->minutes();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }
}
