<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Handle user login
     *
     * @return JsonResponse
     */
    public function login(Request $request)
    {
        $request->validate([
            'military_id' => ['bail', 'required', 'string', 'max:255'],
            'password' => ['bail', 'required', 'string'],
        ]);

        try {
            $user = User::where('military_id', $request->military_id)->first();

            if (! $user || ! Hash::check($request->password, $user->password) || ! $user->is_active) {
                throw ValidationException::withMessages([
                    'military_id' => ['As credenciais fornecidas estão incorretas.'],
                ]);
            }

            // Revoke existing tokens
            $user->tokens()->delete();

            // Create new token with abilities based on role
            // users table has no role column: Spatie roles are the source of truth
            $role = $user->getRoleNames()->first() ?? 'user';
            $abilities = $this->getAbilitiesForRole($role);
            $token = $user->createToken('auth-token', $abilities)->plainTextToken;
            $user->auditAccess('login');

            return response()->json([
                'message' => 'Login realizado com sucesso',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'rank' => $user->rank,
                    'military_id' => $user->military_id,
                    'sector_id' => $user->sector_id,
                    'email' => $user->email,
                    'user_role' => $role,
                    'commission_inventories' => $user->commission_inventories,
                ],
                'token' => $token,
                'abilities' => $abilities,
            ]);

        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Dados inválidos',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Erro interno do servidor',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Handle user logout
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();
        $request->user()->auditAccess('logout');

        return response()->json([
            'message' => 'Logout realizado com sucesso',
        ]);
    }

    /**
     * Get authenticated user info
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'rank' => $user->rank,
                'military_id' => $user->military_id,
                'sector_id' => $user->sector_id,
                'email' => $user->email,
                'user_role' => $user->user_role,
                'commission_inventories' => $user->commission_inventories,
            ],
            'abilities' => $this->getAbilitiesForRole($user->user_role),
        ]);
    }

    /**
     * Get abilities based on user role for Sanctum tokens
     */
    private function getAbilitiesForRole(string $role): array
    {
        return match ($role) {
            'admin' => [
                'view:all',
                'create:all',
                'edit:all',
                'delete:all',
            ],
            'commission' => [
                'view:custody',
                'view:inventory',
                'edit:inventory',
                'edit:profile',
            ],
            'user' => [
                'view:custody',
                'view:profile',
                'edit:profile',
            ],
            default => ['view:profile']
        };
    }
}
