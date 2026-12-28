<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Token de usuário desativado deixa de valer e é apagado
        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $isValid): bool {
            if ($token->tokenable?->is_active === false) {
                $token->delete();

                return false;
            }

            return $isValid;
        });

        Event::listen(fn (Login $event) => $event->user->auditAccess('login'));
        Event::listen(fn (Logout $event) => $event->user?->auditAccess('logout'));

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Quem não tem nenhum papel nem permissão não entra nas telas comuns
        Gate::define('system.access', fn (User $user) => $user->getAllPermissions()->isNotEmpty());

        // Bridge $this->authorize('permission.name') to Spatie permissions.
        // Uses hasPermissionTo() (never $user->can(): that re-enters Gate
        // and recurses until memory exhaustion). Returns null (not false)
        // when the permission is missing/denied so policy-based checks
        // like authorize('update', $item) still resolve.
        Gate::before(function ($user, string $ability) {
            if (! method_exists($user, 'hasRole')) {
                return null;
            }

            if ($user->hasRole('admin')) {
                return true;
            }

            try {
                return $user->hasPermissionTo($ability) ? true : null;
            } catch (PermissionDoesNotExist) {
                return null;
            }
        });
    }
}
